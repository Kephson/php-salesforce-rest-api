<?php
/** @noinspection PhpUnused */

/** @noinspection PhpUndefinedClassInspection */

namespace EHAERER\Salesforce;

use EHAERER\Salesforce\Exception\SalesforceException;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Exception\GuzzleException;
use Psr\Http\Message\ResponseInterface;

class SalesforceFunctions
{

    /**
     * Default Salesforce API version (Winter '27)
     */
    public const string DEFAULT_API_VERSION = 'v68.0';

    /**
     * @var string
     */
    protected string $instanceUrl;

    /**
     * @var string
     */
    protected string $accessToken;

    /**
     * @var string
     */
    protected string $apiVersion = self::DEFAULT_API_VERSION;

    /**
     * SalesforceFunctions constructor.
     *
     * @param string|null $instanceUrl
     * @param string|null $accessToken
     * @param string $apiVersion API version in the form v68.0, see DEFAULT_API_VERSION for the default
     */
    public function __construct(?string $instanceUrl = null, ?string $accessToken = null, string $apiVersion = self::DEFAULT_API_VERSION)
    {
        $this->apiVersion = $apiVersion;

        if ($instanceUrl) {
            $this->setInstanceUrl($instanceUrl);
        }

        if ($accessToken) {
            $this->setAccessToken($accessToken);
        }
    }

    /**
     * @return string
     * @throws SalesforceException If no instance URL has been set
     */
    public function getInstanceUrl(): string
    {
        if (!isset($this->instanceUrl)) {
            throw new SalesforceException('No instance URL set. Pass it to the constructor or call setInstanceUrl() first.');
        }

        return $this->instanceUrl;
    }

    /**
     * @param string $instanceUrl
     */
    public function setInstanceUrl(string $instanceUrl): void
    {
        $this->instanceUrl = rtrim($instanceUrl, '/');
    }

    /**
     * @return string
     * @throws SalesforceException If no access token has been set
     */
    public function getAccessToken(): string
    {
        if (!isset($this->accessToken)) {
            throw new SalesforceException('No access token set. Pass it to the constructor or call setAccessToken() first.');
        }

        return $this->accessToken;
    }

    /**
     * @param string $accessToken
     */
    public function setAccessToken(string $accessToken): void
    {
        $this->accessToken = $accessToken;
    }

    /**
     * @return string
     */
    public function getApiVersion(): string
    {
        return $this->apiVersion;
    }

    /**
     * @param string $apiVersion
     */
    public function setApiVersion(string $apiVersion): void
    {
        $this->apiVersion = $apiVersion;
    }

    /**
     * Run a SOQL query, returning it's output.
     *
     * @see https://developer.salesforce.com/docs/atlas.en-us.api_rest.meta/api_rest/dome_query.htm
     *
     * @param string $query A SOQL query
     * @param array<string, string> $additionalHeaders
     * @return array<string, mixed>|bool|null Returns the decoded value as an associative array,
     *                                        or null if the JSON cannot be decoded.
     * @throws GuzzleException in case of an error response ({@see \GuzzleHttp\Exception\BadResponseException} or {@see \GuzzleHttp\Exception\RequestException}
     * @throws SalesforceException On client error (auth, malformed query, rate limit, etc.)
     */
    public function query(string $query, array $additionalHeaders = []): mixed
    {
        $url = "{$this->getInstanceUrl()}/services/data/{$this->apiVersion}/query";

        $headers = $this->getHeaders(
            ['Authorization' => "OAuth {$this->getAccessToken()}"],
            $additionalHeaders
        );

        $client = new Client();

        try {
            $request = $client->request(
                'GET',
                $url,
                [
                    'headers' => $headers,
                    'query' => [
                        'q' => $query
                    ]
                ]
            );
        } catch (ClientException $e) {
            throw SalesforceException::fromClientException($e);
        }

        return json_decode($request->getBody(), true);
    }

    /**
     * Retrieve a field from a specified object.
     *
     * @param string $object
     * @param string $field
     * @param string $id
     * @param array<string, mixed> $additionalHeaders
     * @return array<string, mixed>|bool|null Returns the decoded value as an associative array,
     *                                        or null if the JSON cannot be decoded.
     * @throws GuzzleException in case of an error response ({@see \GuzzleHttp\Exception\BadResponseException} or {@see \GuzzleHttp\Exception\RequestException}
     * @throws SalesforceException On client error (auth, rate limit, etc.)
     */
    public function retrieve(string $object, string $field, string $id, array $additionalHeaders = []): mixed
    {
        $url = "{$this->getInstanceUrl()}/services/data/{$this->apiVersion}/sobjects/{$this->encodePathSegment($object)}/{$this->encodePathSegment($field)}/{$this->encodePathSegment($id)}";

        $headers = $this->getHeaders(
            [
                'Authorization' => "OAuth {$this->getAccessToken()}",
                'Content-type' => 'application/json'
            ],
            $additionalHeaders
        );

        $client = new Client();

        try {
            $request = $client->request(
                'GET',
                $url,
                [
                    'headers' => $headers,
                ]
            );
        } catch (ClientException $e) {
            throw SalesforceException::fromClientException($e);
        }

        $status = $request->getStatusCode();

        if ($status !== 200) {
            throw new SalesforceException(
                "Error: call to URL {$url} failed with status {$status}, response: {$request->getReasonPhrase()}"
            );
        }

        return json_decode($request->getBody(), true);
    }

    /**
     * Create (insert) an object.
     *
     * @param string $object
     * @param mixed $data A JSON-encodable object
     * @param array<string, mixed> $additionalHeaders
     * @param bool $fullResponse If true, return the full response object. If false, the ID.
     * @return string|mixed The object ID by default. If `$fullResponse` is true, a decoded associative array (or null on failure.)
     * @throws GuzzleException in case of an error response ({@see \GuzzleHttp\Exception\BadResponseException} or {@see \GuzzleHttp\Exception\RequestException}
     * @throws SalesforceException On client error (auth, rate limit, etc.)
     */
    public function create(string $object, mixed $data, array $additionalHeaders = [], bool $fullResponse = false): mixed
    {
        $url = "{$this->getInstanceUrl()}/services/data/{$this->apiVersion}/sobjects/{$this->encodePathSegment($object)}/";

        $headers = $this->getHeaders(
            [
                'Authorization' => "OAuth {$this->getAccessToken()}",
                'Content-type' => 'application/json'
            ],
            $additionalHeaders
        );

        $client = new Client();

        try {
            $request = $client->request(
                'POST',
                $url,
                [
                    'headers' => $headers,
                    'json' => $data
                ]
            );

            $status = $request->getStatusCode();
        } catch (ClientException $e) {
            throw SalesforceException::fromClientException($e);
        }

        if ($status !== 201) {
            throw new SalesforceException(
                "Error: call to URL {$url} failed with status {$status}, response: {$request->getReasonPhrase()}"
            );
        }

        $response = json_decode($request->getBody(), true);
        if ($fullResponse) {
            return $response;
        }
        return $response["id"];
    }

    /**
     * Update an existing object by ID.
     *
     * @param string $object
     * @param string $id
     * @param mixed $data
     * @param array<string, mixed> $additionalHeaders
     * @return int The request's status code (200, 201, or 204)
     * @throws GuzzleException in case of an error response ({@see \GuzzleHttp\Exception\BadResponseException} or {@see \GuzzleHttp\Exception\RequestException})
     * @throws SalesforceException On client error (auth, rate limit, etc.)
     */
    public function update(string $object, string $id, mixed $data, array $additionalHeaders = []): mixed
    {
        $url = "{$this->getInstanceUrl()}/services/data/{$this->apiVersion}/sobjects/{$this->encodePathSegment($object)}/{$this->encodePathSegment($id)}";

        $headers = $this->getHeaders(
            [
                'Authorization' => "OAuth {$this->getAccessToken()}",
                'Content-type' => 'application/json'
            ],
            $additionalHeaders
        );

        $client = new Client();

        try {
            $request = $client->request(
                'PATCH',
                $url,
                [
                    'headers' => $headers,
                    'json' => $data
                ]
            );
        } catch (ClientException $e) {
            throw SalesforceException::fromClientException($e);
        }

        $status = $request->getStatusCode();

        /* @see https://developer.salesforce.com/docs/atlas.en-us.api_rest.meta/api_rest/errorcodes.htm */
        if ($status !== 204 && $status !== 201 && $status !== 200) {
            throw new SalesforceException(
                "Error: call to URL {$url} failed with status {$status}, response: {$request->getReasonPhrase()}"
            );
        }

        return $status;
    }

    /**
     * Upsert an object. If an ID exists, the object is updated. If not, the object is created. If multiple objects match the ID, a SalesforceException is thrown.
     * @param string $object
     * @param string $field
     * @param string $id
     * @param mixed $data
     * @param array<string, mixed> $additionalHeaders
     * @return int The status code of the request
     * @throws GuzzleException in case of an error response ({@see \GuzzleHttp\Exception\BadResponseException} or {@see \GuzzleHttp\Exception\RequestException})
     * @throws SalesforceException On client error (auth, rate limit, etc.) or multiple objects matching the ID.
     */
    public function upsert(string $object, string $field, string $id, mixed $data, array $additionalHeaders = []): int
    {
        $url = "{$this->getInstanceUrl()}/services/data/{$this->apiVersion}/sobjects/{$this->encodePathSegment($object)}/{$this->encodePathSegment($field)}/{$this->encodePathSegment($id)}";

        $headers = $this->getHeaders(
            [
                'Authorization' => "OAuth {$this->getAccessToken()}",
                'Content-type' => 'application/json'
            ],
            $additionalHeaders
        );

        $client = new Client();

        try {
            $request = $client->request(
                'PATCH',
                $url,
                [
                    'headers' => $headers,
                    'json' => $data
                ]
            );
        } catch (ClientException $e) {
            throw SalesforceException::fromClientException($e);
        }

        $status = $request->getStatusCode();

        /** @see https://developer.salesforce.com/docs/atlas.en-us.api_rest.meta/api_rest/errorcodes.htm */
        if ($status !== 204 && $status !== 201 && $status !== 200) {
            throw new SalesforceException(
                "Error: call to URL {$url} failed with status {$status}, response: {$request->getReasonPhrase()}"
            );
        }

        return $status;
    }

    /**
     * @param string $object
     * @param string $id
     * @param array<string, mixed> $additionalHeaders
     * @return bool
     * @throws GuzzleException in case of an error response ({@see \GuzzleHttp\Exception\BadResponseException} or {@see \GuzzleHttp\Exception\RequestException}
     * @throws SalesforceException On client error (auth, rate limit, etc.)
     */
    public function delete(string $object, string $id, array $additionalHeaders = []): bool
    {
        $url = "{$this->getInstanceUrl()}/services/data/{$this->apiVersion}/sobjects/{$this->encodePathSegment($object)}/{$this->encodePathSegment($id)}";

        $headers = $this->getHeaders(
            [
                'Authorization' => "OAuth {$this->getAccessToken()}"
            ],
            $additionalHeaders
        );

        try {
            $client = new Client();
            $request = $client->request(
                'DELETE',
                $url,
                [
                    'headers' => $headers
                ]
            );
        } catch (ClientException $e) {
            throw SalesforceException::fromClientException($e);
        }

        $status = $request->getStatusCode();

        if ($status !== 204) {
            throw new SalesforceException(
                "Error: call to URL {$url} failed with status {$status}, response: {$request->getReasonPhrase()}"
            );
        }

        return true;
    }

    /**
     * @param string $object
     * @param array<string, mixed> $additionalHeaders
     * @return mixed
     * @throws GuzzleException in case of an error response ({@see \GuzzleHttp\Exception\BadResponseException} or {@see \GuzzleHttp\Exception\RequestException}
     * @throws SalesforceException On client error (auth, rate limit, etc.)
     */
    public function describe(string $object, array $additionalHeaders = []): mixed
    {
        $url = "{$this->getInstanceUrl()}/services/data/{$this->apiVersion}/sobjects/{$this->encodePathSegment($object)}/describe/";

        $headers = $this->getHeaders(
            [
                'Authorization' => "OAuth {$this->getAccessToken()}",
                'Content-type' => 'application/json',
            ],
            $additionalHeaders
        );

        $client = new Client();

        try {
            $request = $client->request(
                'GET',
                $url,
                [
                    'headers' => $headers,
                ]
            );
        } catch (ClientException $e) {
            throw SalesforceException::fromClientException($e);
        }

        $status = $request->getStatusCode();

        if ($status !== 200) {
            throw new SalesforceException(
                "Error: call to URL {$url} failed with status {$status}, response: {$request->getReasonPhrase()}"
            );
        }

        return json_decode($request->getBody(), true);
    }

    /**
     * @param string $customEndpoint all behind /services/
     * @param mixed $data Strings are sent unchanged as request body, null sends no body,
     *                    everything else is JSON-encoded
     * @param int $successStatusCode
     * @param array<string, mixed> $additionalHeaders
     * @param string $method
     * @return ResponseInterface
     * @throws GuzzleException in case of an error response (<a href="psi_element://\GuzzleHttp\Exception\BadResponseException">\GuzzleHttp\Exception\BadResponseException</a> or <a href="psi_element://\GuzzleHttp\Exception\RequestException">\GuzzleHttp\Exception\RequestException</a>
     * @throws SalesforceException On client error (auth, rate limit, etc.)
     */
    public function customEndpoint(string $customEndpoint, mixed $data, int $successStatusCode = 200, array $additionalHeaders = [], string $method = 'POST'): ResponseInterface
    {
        /* customEndpoint could be all behind /services/ */
        $url = "{$this->getInstanceUrl()}/services/{$customEndpoint}";

        $headers = $this->getHeaders(
            [
                'Authorization' => "OAuth {$this->getAccessToken()}",
                'Content-type' => 'application/json',
            ],
            $additionalHeaders
        );

        $options = ['headers' => $headers];
        if (is_string($data)) {
            $options['body'] = $data;
        } elseif ($data !== null) {
            $options['json'] = $data;
        }

        $client = new Client();

        try {
            $request = $client->request(
                $method,
                $url,
                $options
            );

            $status = $request->getStatusCode();
        } catch (ClientException $e) {
            throw SalesforceException::fromClientException($e);
        }

        if ($status !== $successStatusCode) {
            throw new SalesforceException(
                "Error: call to URL {$url} failed with status {$status}, response: {$request->getReasonPhrase()}"
            );
        }

        return $request;
    }

    /**
     * Merge default headers with additional headers. Additional headers replace
     * default headers of the same name (case-insensitive).
     *
     * @param array<string, string> $defaultHeaders
     * @param array<string, mixed> $additionalHeaders
     * @return array<string, mixed>
     */
    protected function getHeaders(array $defaultHeaders, array $additionalHeaders): array
    {
        $additionalNames = array_change_key_case($additionalHeaders);

        foreach (array_keys($defaultHeaders) as $name) {
            if (array_key_exists(strtolower($name), $additionalNames)) {
                unset($defaultHeaders[$name]);
            }
        }

        return array_merge($defaultHeaders, $additionalHeaders);
    }

    /**
     * Encode a single URL path segment, so that values like external IDs cannot change the requested path.
     *
     * @param string $segment
     * @return string
     * @throws SalesforceException If the segment is a relative path reference
     */
    protected function encodePathSegment(string $segment): string
    {
        /* dots are not percent-encoded and would be resolved as relative path by the HTTP client */
        if ($segment === '.' || $segment === '..') {
            throw new SalesforceException("Invalid URL path segment \"{$segment}\"");
        }

        return rawurlencode($segment);
    }
}
