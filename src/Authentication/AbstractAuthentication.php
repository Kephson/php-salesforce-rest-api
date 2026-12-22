<?php /** @noinspection PhpUnused */

/** @noinspection PhpUndefinedClassInspection */

namespace EHAERER\Salesforce\Authentication;

use EHAERER\Salesforce\Exception\SalesforceAuthenticationException;
use EHAERER\Salesforce\Exception\SalesforceException;
use EHAERER\Salesforce\HttpClientTrait;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Exception\GuzzleException;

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
     * @throws SalesforceAuthenticationException
     * @throws SalesforceException
     * @throws GuzzleException
     */
    public function authenticate(): void
    {
        try {
            $request = $this->sendHttpRequest(
                "POST",
                "{$this->endPoint}services/oauth2/token",
                ['form_params' => $this->getTokenRequestParameters()]
            );
        } catch (ClientException $e) {
            throw SalesforceAuthenticationException::fromClientException($e);
        }

        $response = json_decode($request->getBody(), true);

        if (empty($response['access_token']) || empty($response['instance_url'])) {
            throw new SalesforceAuthenticationException(
                'Salesforce authentication response does not contain an access token and instance URL',
                $request->getStatusCode()
            );
        }

        $this->handleTokenResponse($response);
    }

    /**
     * @param array<string, mixed> $response Decoded token response with access token and instance URL
     */
    protected function handleTokenResponse(array $response): void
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
