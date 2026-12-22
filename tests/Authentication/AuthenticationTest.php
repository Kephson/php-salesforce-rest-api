<?php

declare(strict_types=1);

namespace EHAERER\Salesforce\Tests\Authentication;

use Closure;
use EHAERER\Salesforce\Authentication\AbstractAuthentication;
use EHAERER\Salesforce\Authentication\ClientCredentialsAuthentication;
use EHAERER\Salesforce\Authentication\PasswordAuthentication;
use EHAERER\Salesforce\Authentication\RefreshTokenAuthentication;
use EHAERER\Salesforce\Exception\SalesforceAuthenticationException;
use EHAERER\Salesforce\Tests\MockHttpClientTrait;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Throwable;

final class AuthenticationTest extends TestCase
{

    use MockHttpClientTrait;

    /**
     * @param Closure(): AbstractAuthentication $create
     * @param array<string, string> $parameters
     */
    #[DataProvider('provideFlows')]
    public function testTokenRequest(Closure $create, string $url, array $parameters): void
    {
        $authentication = $create();
        $authentication->setHttpClient($this->createHttpClient([$this->tokenResponse()]));
        $authentication->authenticate();

        $this->assertRequest('POST', $url . '/services/oauth2/token', http_build_query($parameters));
        self::assertSame('application/x-www-form-urlencoded', $this->getRequest()->getHeaderLine('Content-Type'));
        self::assertSame('new-token', $authentication->getAccessToken());
        self::assertSame('https://new.example.com', $authentication->getInstanceUrl());
    }

    /**
     * @return iterable<string, array{Closure(): AbstractAuthentication, string, array<string, string>}>
     */
    public static function provideFlows(): iterable
    {
        yield 'client credentials' => [
            static fn() => new ClientCredentialsAuthentication('id', 'a&b', 'https://example.my.salesforce.com'),
            'https://example.my.salesforce.com',
            ['grant_type' => 'client_credentials', 'client_id' => 'id', 'client_secret' => 'a&b'],
        ];
        yield 'refresh token' => [
            static fn() => new RefreshTokenAuthentication('id', 'refresh'),
            'https://login.salesforce.com',
            ['grant_type' => 'refresh_token', 'client_id' => 'id', 'refresh_token' => 'refresh'],
        ];
        yield 'refresh token with secret' => [
            static fn() => new RefreshTokenAuthentication('id', 'refresh', 'secret'),
            'https://login.salesforce.com',
            ['grant_type' => 'refresh_token', 'client_id' => 'id', 'refresh_token' => 'refresh', 'client_secret' => 'secret'],
        ];
        yield 'password' => [
            static fn() => new PasswordAuthentication(['grant_type' => 'password', 'username' => 'user']),
            'https://login.salesforce.com',
            ['grant_type' => 'password', 'username' => 'user'],
        ];
    }

    #[DataProvider('provideEndpoints')]
    public function testEndpointTrailingSlashIsOptional(string $endPoint): void
    {
        $authentication = $this->createAuthentication($this->tokenResponse());
        $authentication->setEndpoint($endPoint);
        $authentication->authenticate();

        $this->assertRequest('POST', 'https://test.salesforce.com/services/oauth2/token');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideEndpoints(): iterable
    {
        yield 'without slash' => ['https://test.salesforce.com'];
        yield 'with slash' => ['https://test.salesforce.com/'];
    }

    public function testRefreshTokenRotation(): void
    {
        $authentication = new RefreshTokenAuthentication('id', 'first');
        $authentication->setHttpClient($this->createHttpClient([
            $this->tokenResponse(),
            $this->jsonResponse(['access_token' => 'a', 'instance_url' => 'https://example.com', 'refresh_token' => 'second']),
            $this->tokenResponse(),
        ]));

        $authentication->authenticate();
        self::assertSame('first', $authentication->getRefreshToken());

        $authentication->authenticate();
        self::assertSame('second', $authentication->getRefreshToken());

        $authentication->authenticate();
        self::assertStringContainsString('refresh_token=second', (string)$this->getRequest(2)->getBody());
    }

    public function testGettersRequireLogin(): void
    {
        $authentication = $this->createAuthentication();

        foreach ([$authentication->getAccessToken(...), $authentication->getInstanceUrl(...)] as $getter) {
            self::assertStringContainsString('Not authenticated', $this->catchException($getter)->getMessage());
        }
    }

    #[DataProvider('provideIncompleteResponses')]
    public function testIncompleteTokenResponse(string $body): void
    {
        $authentication = $this->createAuthentication(new Response(200, [], $body));
        $exception = $this->catchException($authentication->authenticate(...));

        self::assertSame(200, $exception->getCode());
        self::assertStringContainsString('does not contain an access token', $exception->getMessage());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideIncompleteResponses(): iterable
    {
        yield 'empty' => [''];
        yield 'HTML' => ['<html></html>'];
        yield 'JSON string' => ['"text"'];
        yield 'no access token' => ['{"instance_url":"https://example.com"}'];
        yield 'no instance URL' => ['{"access_token":"token"}'];
    }

    #[DataProvider('provideFailedRequests')]
    public function testFailedRequest(Response|Throwable $result, int $code, ?string $errorCode): void
    {
        $exception = $this->catchException($this->createAuthentication($result)->authenticate(...));

        self::assertSame($code, $exception->getCode());
        self::assertSame($errorCode, $exception->getErrorCode());
        self::assertNotNull($exception->getPrevious());
    }

    /**
     * @return iterable<string, array{Response|Throwable, int, string|null}>
     */
    public static function provideFailedRequests(): iterable
    {
        yield 'client error' => [new Response(400, [], '{"error":"invalid_grant"}'), 400, 'invalid_grant'];
        yield 'client error without JSON' => [new Response(400, [], '<html></html>'), 400, null];
        yield 'server error' => [new Response(503), 503, null];
        yield 'connection error' => [new ConnectException('Timeout', new Request('POST', '/')), 0, null];
    }

    public function testSecretsAreHiddenInStackTrace(): void
    {
        $authentication = new ClientCredentialsAuthentication('id', 'SECRET', 'https://example.com');
        $authentication->setHttpClient($this->createHttpClient([new Response(400)]));

        $this->assertTraceDoesNotContain('SECRET', $this->catchException($authentication->authenticate(...)));
    }

    private function createAuthentication(Response|Throwable ...$queue): ClientCredentialsAuthentication
    {
        $authentication = new ClientCredentialsAuthentication('id', 'secret', 'https://example.my.salesforce.com');
        $authentication->setHttpClient($this->createHttpClient($queue));

        return $authentication;
    }

    /**
     * @param Closure(): mixed $call
     */
    private function catchException(Closure $call): SalesforceAuthenticationException
    {
        try {
            $call();
        } catch (SalesforceAuthenticationException $e) {
            return $e;
        }

        self::fail('No SalesforceAuthenticationException was thrown');
    }
}
