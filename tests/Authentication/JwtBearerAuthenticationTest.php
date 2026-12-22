<?php

declare(strict_types=1);

namespace EHAERER\Salesforce\Tests\Authentication;

use EHAERER\Salesforce\Authentication\JwtBearerAuthentication;
use EHAERER\Salesforce\Exception\SalesforceAuthenticationException;
use EHAERER\Salesforce\Tests\MockHttpClientTrait;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

#[RequiresPhpExtension('openssl')]
final class JwtBearerAuthenticationTest extends TestCase
{

    use MockHttpClientTrait;

    public function testAssertion(): void
    {
        [$privateKey, $publicKey] = $this->createKeyPair();
        $before = time();
        [$input, $header, $claims, $signature] = $this->sendAssertion(new JwtBearerAuthentication('id', 'user', $privateKey));

        self::assertSame(1, openssl_verify($input, $signature, $publicKey, OPENSSL_ALGO_SHA256));
        self::assertSame(['alg' => 'RS256', 'typ' => 'JWT'], $header);
        self::assertSame('id', $claims['iss']);
        self::assertSame('user', $claims['sub']);
        self::assertSame('https://login.salesforce.com', $claims['aud']);
        self::assertGreaterThanOrEqual($before + 180, $claims['exp']);
        self::assertLessThanOrEqual(time() + 180, $claims['exp']);
    }

    public function testAudience(): void
    {
        [$privateKey] = $this->createKeyPair();

        $sandbox = new JwtBearerAuthentication('id', 'user', $privateKey);
        $sandbox->setEndpoint('https://test.salesforce.com/');
        self::assertSame('https://test.salesforce.com', $this->sendAssertion($sandbox)[2]['aud']);

        $myDomain = new JwtBearerAuthentication('id', 'user', $privateKey, audience: 'https://login.salesforce.com');
        $myDomain->setEndpoint('https://example.my.salesforce.com');
        self::assertSame('https://login.salesforce.com', $this->sendAssertion($myDomain)[2]['aud']);
    }

    public function testEncryptedKey(): void
    {
        [$privateKey, $publicKey] = $this->createKeyPair('passphrase');
        [$input, , , $signature] = $this->sendAssertion(
            new JwtBearerAuthentication('id', 'user', $privateKey, 'passphrase')
        );
        self::assertSame(1, openssl_verify($input, $signature, $publicKey, OPENSSL_ALGO_SHA256));

        $this->expectException(SalesforceAuthenticationException::class);
        $this->expectExceptionMessage('The private key cannot be read');
        (new JwtBearerAuthentication('id', 'user', $privateKey, 'wrong'))->authenticate();
    }

    public function testInvalidKey(): void
    {
        $this->expectException(SalesforceAuthenticationException::class);
        $this->expectExceptionMessage('The private key cannot be read');

        (new JwtBearerAuthentication('id', 'user', 'no key'))->authenticate();
    }

    public function testOnlyRsaKeysAreSupported(): void
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        self::assertNotFalse($key);
        openssl_pkey_export($key, $privateKey);

        $this->expectException(SalesforceAuthenticationException::class);
        $this->expectExceptionMessage('requires an RSA private key');

        (new JwtBearerAuthentication('id', 'user', $privateKey))->authenticate();
    }

    public function testInvalidClaim(): void
    {
        [$privateKey] = $this->createKeyPair();

        $this->expectException(SalesforceAuthenticationException::class);
        $this->expectExceptionMessage('The JWT claims cannot be encoded');

        (new JwtBearerAuthentication('id', "\xff", $privateKey))->authenticate();
    }

    /**
     * Keys are created at runtime, so the repository does not contain private keys.
     *
     * @return array{string, string} Private and public key as PEM string
     */
    private function createKeyPair(?string $passphrase = null): array
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
        self::assertNotFalse($key);
        openssl_pkey_export($key, $privateKey, $passphrase);

        return [$privateKey, openssl_pkey_get_details($key)['key']];
    }

    /**
     * @return array{string, array<string, mixed>, array<string, mixed>, string} Signed input, header, claims and signature
     */
    private function sendAssertion(JwtBearerAuthentication $authentication): array
    {
        $this->history = [];
        $authentication->setHttpClient($this->createHttpClient([$this->tokenResponse()]));
        $authentication->authenticate();
        self::assertSame('new-token', $authentication->getAccessToken());

        parse_str((string)$this->getRequest()->getBody(), $parameters);
        self::assertSame('urn:ietf:params:oauth:grant-type:jwt-bearer', $parameters['grant_type']);
        self::assertMatchesRegularExpression('/^[\w-]+\.[\w-]+\.[\w-]+$/', $parameters['assertion']);

        [$header, $claims, $signature] = explode('.', $parameters['assertion']);
        $decode = static fn(string $part): string => base64_decode(strtr($part, '-_', '+/'), true);

        return [
            "$header.$claims",
            json_decode($decode($header), true, flags: JSON_THROW_ON_ERROR),
            json_decode($decode($claims), true, flags: JSON_THROW_ON_ERROR),
            $decode($signature),
        ];
    }
}
