<?php /** @noinspection PhpUnused */

declare(strict_types=1);

namespace EHAERER\Salesforce\Authentication;

use EHAERER\Salesforce\Exception\SalesforceAuthenticationException;
use JsonException;
use SensitiveParameter;

/**
 * OAuth 2.0 JWT bearer flow for server-to-server integrations. Requires ext-openssl.
 *
 * The certificate matching the private key has to be uploaded to the app in Salesforce,
 * and the user has to be authorized for the app.
 */
class JwtBearerAuthentication extends AbstractAuthentication
{

    /**
     * Lifetime of the assertion in seconds. Salesforce only accepts short-lived assertions.
     */
    private const int ASSERTION_LIFETIME = 180;

    /**
     * @param string $clientId Consumer key
     * @param string $username Salesforce username to log in
     * @param string $privateKey RSA private key as PEM string or file path in the form file:///path/to/key.pem
     * @param string|null $passphrase Passphrase of the private key
     * @param string|null $audience Audience claim. Defaults to the endpoint, which is correct for
     *                              https://login.salesforce.com and https://test.salesforce.com.
     *                              Set it to one of these if the endpoint is a My Domain URL.
     */
    public function __construct(
        protected string $clientId,
        protected string $username,
        #[SensitiveParameter] protected string $privateKey,
        #[SensitiveParameter] protected ?string $passphrase = null,
        protected ?string $audience = null
    ) {
    }

    /**
     * @inheritDoc
     */
    protected function getTokenRequestParameters(): array
    {
        return [
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => $this->createAssertion(),
        ];
    }

    /**
     * Create the signed JWT.
     *
     * @return string
     * @throws SalesforceAuthenticationException If the private key or a claim is invalid, or signing fails
     */
    protected function createAssertion(): string
    {
        if (!extension_loaded('openssl')) {
            throw new SalesforceAuthenticationException('The PHP extension openssl is required for the JWT bearer flow.');
        }

        $key = openssl_pkey_get_private($this->privateKey, $this->passphrase);

        if ($key === false) {
            throw new SalesforceAuthenticationException('The private key cannot be read. Check the key and passphrase.');
        }

        if (openssl_pkey_get_details($key)['type'] !== OPENSSL_KEYTYPE_RSA) {
            throw new SalesforceAuthenticationException('The JWT bearer flow requires an RSA private key.');
        }

        $header = ['alg' => 'RS256', 'typ' => 'JWT'];
        $claims = [
            'iss' => $this->clientId,
            'sub' => $this->username,
            'aud' => $this->audience ?? rtrim($this->endPoint, '/'),
            'exp' => time() + self::ASSERTION_LIFETIME,
        ];

        try {
            $payload = $this->base64UrlEncode(json_encode($header, JSON_THROW_ON_ERROR))
                . '.' . $this->base64UrlEncode(json_encode($claims, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
        } catch (JsonException $e) {
            throw new SalesforceAuthenticationException('The JWT claims cannot be encoded: ' . $e->getMessage(), 0, $e);
        }

        if (!openssl_sign($payload, $signature, $key, OPENSSL_ALGO_SHA256)) {
            throw new SalesforceAuthenticationException('The JWT assertion cannot be signed.');
        }

        return $payload . '.' . $this->base64UrlEncode($signature);
    }

    /**
     * @param string $data
     * @return string
     */
    private function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
