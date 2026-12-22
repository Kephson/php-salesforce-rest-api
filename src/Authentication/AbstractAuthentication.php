<?php /** @noinspection PhpUnused */

/** @noinspection PhpUndefinedClassInspection */

declare(strict_types=1);

namespace EHAERER\Salesforce\Authentication;

use EHAERER\Salesforce\Exception\SalesforceAuthenticationException;
use EHAERER\Salesforce\HttpClientTrait;
use GuzzleHttp\Exception\GuzzleException;
use SensitiveParameter;

/**
 * Shared token request handling for all OAuth 2.0 flows.
 */
abstract class AbstractAuthentication implements AuthenticationInterface
{

    use HttpClientTrait;

    /**
     * @var string
     */
    protected string $endPoint = 'https://login.salesforce.com/';

    /**
     * @var string
     */
    protected string $accessToken;

    /**
     * @var string
     */
    protected string $instanceUrl;

    /**
     * Form parameters of the token request, including the grant type.
     *
     * @return array<string, string>
     * @throws SalesforceAuthenticationException If the parameters cannot be created
     */
    abstract protected function getTokenRequestParameters(): array;

    /**
     * Request an access token. Can be called again to get a new token.
     *
     * @throws SalesforceAuthenticationException If the login fails or the response is incomplete
     */
    public function authenticate(): void
    {
        try {
            $response = $this->sendHttpRequest(
                "POST",
                "{$this->endPoint}services/oauth2/token",
                ['form_params' => $this->getTokenRequestParameters()]
            );
        } catch (GuzzleException $e) {
            throw SalesforceAuthenticationException::fromGuzzleException($e);
        }

        $data = json_decode((string)$response->getBody(), true);

        if (empty($data['access_token']) || empty($data['instance_url'])) {
            throw new SalesforceAuthenticationException(
                'Salesforce authentication response does not contain an access token and instance URL',
                $response->getStatusCode()
            );
        }

        $this->handleTokenResponse($data);
    }

    /**
     * @param array<string, mixed> $response Decoded token response with access token and instance URL
     */
    protected function handleTokenResponse(#[SensitiveParameter] array $response): void
    {
        $this->accessToken = $response['access_token'];
        $this->instanceUrl = $response['instance_url'];
    }

    /**
     * @param string $endPoint Login host or My Domain URL, e.g. https://test.salesforce.com/ for sandboxes
     */
    public function setEndpoint(string $endPoint): void
    {
        $this->endPoint = rtrim($endPoint, '/') . '/';
    }

    /**
     * @return string
     * @throws SalesforceAuthenticationException If not authenticated yet
     */
    public function getAccessToken(): string
    {
        if (!isset($this->accessToken)) {
            throw new SalesforceAuthenticationException('Not authenticated. Call authenticate() first.');
        }

        return $this->accessToken;
    }

    /**
     * @return string
     * @throws SalesforceAuthenticationException If not authenticated yet
     */
    public function getInstanceUrl(): string
    {
        if (!isset($this->instanceUrl)) {
            throw new SalesforceAuthenticationException('Not authenticated. Call authenticate() first.');
        }

        return $this->instanceUrl;
    }
}
