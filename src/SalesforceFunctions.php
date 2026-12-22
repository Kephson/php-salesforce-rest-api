<?php
/** @noinspection PhpUnused */

/** @noinspection PhpUndefinedClassInspection */

namespace EHAERER\Salesforce;

use EHAERER\Salesforce\Authentication\AbstractAuthentication;
use EHAERER\Salesforce\Exception\SalesforceException;
use Generator;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Exception\GuzzleException;
use Psr\Http\Message\ResponseInterface;

class SalesforceFunctions
{

    use HttpClientTrait;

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
     * @var AbstractAuthentication|null
     */
    private ?AbstractAuthentication $authentication = null;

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
     * Log in again and repeat the request once if Salesforce rejects the access token as expired or invalid.
     *
     * Access token and instance URL of this object are updated afterwards. If the login fails,
     * the API methods throw the exceptions of {@see AbstractAuthentication::authenticate()}.
     *
     * @param AbstractAuthentication $authentication Does not have to be authenticated yet
     */
    public function enableReauthentication(AbstractAuthentication $authentication): void
    {
        $this->authentication = $authentication;
    }

    /**
     * Run a SOQL query, returning its output.
     *
     * Large results are split into pages and only the first one is returned. Pass its `nextRecordsUrl`
     * to {@see queryMore()} or use {@see queryRecords()} to get all records.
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
        return $this->requestJson(
            'GET',
            "{$this->getDataUrl()}/query",
            $additionalHeaders,
            ['query' => ['q' => $query]]
        );
    }

    /**
     * Get the next page of a query result.
     *
     * @param string $nextRecordsUrl Value of `nextRecordsUrl` from the previous page
     * @param array<string, string> $additionalHeaders
     * @return array<string, mixed>|bool|null Returns the decoded value as an associative array,
     *                                        or null if the JSON cannot be decoded.
     * @throws GuzzleException in case of an error response ({@see \GuzzleHttp\Exception\BadResponseException} or {@see \GuzzleHttp\Exception\RequestException}
     * @throws SalesforceException On client error (auth, expired query locator, rate limit, etc.) or an invalid URL
     */
    public function queryMore(string $nextRecordsUrl, array $additionalHeaders = []): mixed
    {
        /* the value is appended to the instance URL, so it must not be able to change the host */
        if (!str_starts_with($nextRecordsUrl, '/services/data/')) {
            throw new SalesforceException("Invalid nextRecordsUrl \"{$nextRecordsUrl}\"");
        }

        return $this->requestJson('GET', $this->getInstanceUrl() . $nextRecordsUrl, $additionalHeaders);
    }

    /**
     * Run a SOQL query and iterate over the records of all pages.
     *
     * Pages are requested while iterating, so only one page is kept in memory. The first request is sent
     * when the iteration starts, exceptions are therefore thrown inside the loop and not by this call.
     * Deleted records are not included, unlike in the `queryAll` resource of Salesforce.
     *
     * @param string $query A SOQL query
     * @param array<string, string> $additionalHeaders Sent with the request of every page
     * @return Generator<int, array<string, mixed>>
     * @throws GuzzleException in case of an error response ({@see \GuzzleHttp\Exception\BadResponseException} or {@see \GuzzleHttp\Exception\RequestException}
     * @throws SalesforceException On client error (auth, malformed query, rate limit, etc.) or an invalid response
     */
    public function queryRecords(string $query, array $additionalHeaders = []): Generator
    {
        $page = $this->query($query, $additionalHeaders);

        while (true) {
            /* do not end silently with incomplete data */
            if (!is_array($page) || !isset($page['records'])) {
                throw new SalesforceException('Salesforce query response does not contain records');
            }

            /* no "yield from", it would restart the keys on every page */
            foreach ($page['records'] as $record) {
                yield $record;
            }

            if (empty($page['nextRecordsUrl'])) {
                return;
            }

            $page = $this->queryMore($page['nextRecordsUrl'], $additionalHeaders);
        }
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
                'Authorization' => $this->getAuthorization(),
                'Content-type' => 'application/json'
            ],
            $additionalHeaders
        );

        try {
            $request = $this->sendApiRequest(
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
                'Authorization' => $this->getAuthorization(),
                'Content-type' => 'application/json'
            ],
            $additionalHeaders
        );

        try {
            $request = $this->sendApiRequest(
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
                'Authorization' => $this->getAuthorization(),
                'Content-type' => 'application/json'
            ],
            $additionalHeaders
        );

        try {
            $request = $this->sendApiRequest(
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
                'Authorization' => $this->getAuthorization(),
                'Content-type' => 'application/json'
            ],
            $additionalHeaders
        );

        try {
            $request = $this->sendApiRequest(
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
                'Authorization' => $this->getAuthorization()
            ],
            $additionalHeaders
        );

        try {
            $request = $this->sendApiRequest(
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
                'Authorization' => $this->getAuthorization(),
                'Content-type' => 'application/json',
            ],
            $additionalHeaders
        );

        try {
            $request = $this->sendApiRequest(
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
     * Get a record by its Salesforce ID.
     *
     * @param string $object
     * @param string $id
     * @param string[] $fields Field names, all accessible fields if empty
     * @param array<string, string> $additionalHeaders
     * @return array<string, mixed>|mixed The decoded record
     * @throws GuzzleException in case of an error response ({@see \GuzzleHttp\Exception\BadResponseException} or {@see \GuzzleHttp\Exception\RequestException}
     * @throws SalesforceException On client error (auth, rate limit, etc.)
     */
    public function getRecord(string $object, string $id, array $fields = [], array $additionalHeaders = []): mixed
    {
        return $this->requestJson(
            'GET',
            "{$this->getDataUrl()}/sobjects/{$this->encodePathSegment($object)}/{$this->encodePathSegment($id)}",
            $additionalHeaders,
            $fields === [] ? [] : ['query' => ['fields' => implode(',', $fields)]]
        );
    }

    /**
     * Run a SOSL search.
     *
     * @param string $search A SOSL search, e.g. FIND {Acme} IN NAME FIELDS RETURNING Account(Id,Name)
     * @param array<string, string> $additionalHeaders
     * @return array<string, mixed>|mixed The decoded response, the records are in `searchRecords`
     * @throws GuzzleException in case of an error response ({@see \GuzzleHttp\Exception\BadResponseException} or {@see \GuzzleHttp\Exception\RequestException}
     * @throws SalesforceException On client error (auth, rate limit, etc.)
     */
    public function search(string $search, array $additionalHeaders = []): mixed
    {
        return $this->requestJson('GET', "{$this->getDataUrl()}/search", $additionalHeaders, ['query' => ['q' => $search]]);
    }

    /**
     * Get the limits of the org with their maximum and remaining values, e.g. DailyApiRequests.
     *
     * @param array<string, string> $additionalHeaders
     * @return array<string, array<string, mixed>>|mixed
     * @throws GuzzleException in case of an error response ({@see \GuzzleHttp\Exception\BadResponseException} or {@see \GuzzleHttp\Exception\RequestException}
     * @throws SalesforceException On client error (auth, rate limit, etc.)
     */
    public function limits(array $additionalHeaders = []): mixed
    {
        return $this->requestJson('GET', "{$this->getDataUrl()}/limits", $additionalHeaders);
    }

    /**
     * Create up to 200 records in one API call.
     *
     * Failed records do not throw an exception, check `success` of every result.
     *
     * @param string $object Object type, a record can override it with its own `attributes`
     * @param array<array<string, mixed>> $records
     * @param bool $allOrNone Roll back all records if one fails
     * @param array<string, string> $additionalHeaders
     * @return array<int, array<string, mixed>>|mixed One result per record with `id`, `success` and `errors`
     * @throws GuzzleException in case of an error response ({@see \GuzzleHttp\Exception\BadResponseException} or {@see \GuzzleHttp\Exception\RequestException}
     * @throws SalesforceException On client error (auth, rate limit, etc.)
     */
    public function createMany(string $object, array $records, bool $allOrNone = false, array $additionalHeaders = []): mixed
    {
        return $this->requestJson(
            'POST',
            "{$this->getDataUrl()}/composite/sobjects",
            $additionalHeaders,
            ['json' => $this->getCollectionData($object, $records, $allOrNone)]
        );
    }

    /**
     * Get multiple records of one object type in one API call.
     *
     * @param string $object
     * @param string[] $ids
     * @param string[] $fields
     * @param array<string, string> $additionalHeaders
     * @return array<int, array<string, mixed>|null>|mixed The records in the order of the IDs, null for records that cannot be read
     * @throws GuzzleException in case of an error response ({@see \GuzzleHttp\Exception\BadResponseException} or {@see \GuzzleHttp\Exception\RequestException}
     * @throws SalesforceException On client error (auth, rate limit, etc.)
     */
    public function retrieveMany(string $object, array $ids, array $fields, array $additionalHeaders = []): mixed
    {
        /* POST instead of GET, the URL would get too long with many IDs */
        return $this->requestJson(
            'POST',
            "{$this->getDataUrl()}/composite/sobjects/{$this->encodePathSegment($object)}",
            $additionalHeaders,
            ['json' => ['ids' => array_values($ids), 'fields' => array_values($fields)]]
        );
    }

    /**
     * Update up to 200 records in one API call.
     *
     * Failed records do not throw an exception, check `success` of every result.
     *
     * @param string $object Object type, a record can override it with its own `attributes`
     * @param array<array<string, mixed>> $records Each record has to contain its `id`
     * @param bool $allOrNone Roll back all records if one fails
     * @param array<string, string> $additionalHeaders
     * @return array<int, array<string, mixed>>|mixed One result per record with `id`, `success` and `errors`
     * @throws GuzzleException in case of an error response ({@see \GuzzleHttp\Exception\BadResponseException} or {@see \GuzzleHttp\Exception\RequestException}
     * @throws SalesforceException On client error (auth, rate limit, etc.)
     */
    public function updateMany(string $object, array $records, bool $allOrNone = false, array $additionalHeaders = []): mixed
    {
        return $this->requestJson(
            'PATCH',
            "{$this->getDataUrl()}/composite/sobjects",
            $additionalHeaders,
            ['json' => $this->getCollectionData($object, $records, $allOrNone)]
        );
    }

    /**
     * Create or update up to 200 records in one API call, matched by an external ID field.
     *
     * Failed records do not throw an exception, check `success` of every result.
     *
     * @param string $object
     * @param string $field Name of the external ID field
     * @param array<array<string, mixed>> $records Each record has to contain the external ID field
     * @param bool $allOrNone Roll back all records if one fails
     * @param array<string, string> $additionalHeaders
     * @return array<int, array<string, mixed>>|mixed One result per record with `id`, `success` and `errors`
     * @throws GuzzleException in case of an error response ({@see \GuzzleHttp\Exception\BadResponseException} or {@see \GuzzleHttp\Exception\RequestException}
     * @throws SalesforceException On client error (auth, rate limit, etc.)
     */
    public function upsertMany(string $object, string $field, array $records, bool $allOrNone = false, array $additionalHeaders = []): mixed
    {
        return $this->requestJson(
            'PATCH',
            "{$this->getDataUrl()}/composite/sobjects/{$this->encodePathSegment($object)}/{$this->encodePathSegment($field)}",
            $additionalHeaders,
            ['json' => $this->getCollectionData($object, $records, $allOrNone)]
        );
    }

    /**
     * Delete up to 200 records in one API call.
     *
     * Failed records do not throw an exception, check `success` of every result.
     *
     * @param string[] $ids Salesforce IDs, can belong to different object types
     * @param bool $allOrNone Roll back all deletions if one fails
     * @param array<string, string> $additionalHeaders
     * @return array<int, array<string, mixed>>|mixed One result per record with `id`, `success` and `errors`
     * @throws GuzzleException in case of an error response ({@see \GuzzleHttp\Exception\BadResponseException} or {@see \GuzzleHttp\Exception\RequestException}
     * @throws SalesforceException On client error (auth, rate limit, etc.)
     */
    public function deleteMany(array $ids, bool $allOrNone = false, array $additionalHeaders = []): mixed
    {
        foreach ($ids as $id) {
            /* IDs are joined by comma, so a manipulated value could delete additional records */
            if (!is_string($id) || !ctype_alnum($id)) {
                throw new SalesforceException('Invalid Salesforce ID in deleteMany()');
            }
        }

        return $this->requestJson(
            'DELETE',
            "{$this->getDataUrl()}/composite/sobjects",
            $additionalHeaders,
            ['query' => ['ids' => implode(',', $ids), 'allOrNone' => $allOrNone ? 'true' : 'false']]
        );
    }

    /**
     * Run up to 25 dependent requests in one API call. Later requests can use results of earlier ones,
     * e.g. @{newAccount.id}.
     *
     * Failed requests do not throw an exception, check `httpStatusCode` of every result.
     *
     * @see https://developer.salesforce.com/docs/platform/api-rest/guide/resources-composite-composite-post.html
     *
     * @param array<array<string, mixed>> $requests Each with `method`, `url`, `referenceId` and optional `body`.
     *                                              URLs start with /services/data/, see {@see getApiVersion()}
     * @param bool $allOrNone Roll back all requests if one fails
     * @param array<string, string> $additionalHeaders
     * @return array<string, mixed>|mixed The decoded response, the results are in `compositeResponse`
     * @throws GuzzleException in case of an error response ({@see \GuzzleHttp\Exception\BadResponseException} or {@see \GuzzleHttp\Exception\RequestException}
     * @throws SalesforceException On client error (auth, rate limit, etc.)
     */
    public function composite(array $requests, bool $allOrNone = false, array $additionalHeaders = []): mixed
    {
        return $this->requestJson(
            'POST',
            "{$this->getDataUrl()}/composite",
            $additionalHeaders,
            ['json' => ['allOrNone' => $allOrNone, 'compositeRequest' => array_values($requests)]]
        );
    }

    /**
     * Run up to 25 independent requests in one API call. Completed requests are never rolled back.
     *
     * Failed requests do not throw an exception, check `hasErrors` and `statusCode` of every result.
     *
     * @see https://developer.salesforce.com/docs/platform/api-rest/guide/requests-composite-batch.html
     *
     * @param array<array<string, mixed>> $requests Each with `method`, `url` and optional `richInput`.
     *                                              URLs start with the API version, see {@see getApiVersion()}
     * @param bool $haltOnError Do not run the remaining requests after a failed one
     * @param array<string, string> $additionalHeaders
     * @return array<string, mixed>|mixed The decoded response, the results are in `results`
     * @throws GuzzleException in case of an error response ({@see \GuzzleHttp\Exception\BadResponseException} or {@see \GuzzleHttp\Exception\RequestException}
     * @throws SalesforceException On client error (auth, rate limit, etc.)
     */
    public function batch(array $requests, bool $haltOnError = false, array $additionalHeaders = []): mixed
    {
        return $this->requestJson(
            'POST',
            "{$this->getDataUrl()}/composite/batch",
            $additionalHeaders,
            ['json' => ['haltOnError' => $haltOnError, 'batchRequests' => array_values($requests)]]
        );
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
                'Authorization' => $this->getAuthorization(),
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

        try {
            $request = $this->sendApiRequest(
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
     * @return string Value of the Authorization header
     * @throws SalesforceException If no access token has been set
     */
    private function getAuthorization(): string
    {
        return "Bearer {$this->getAccessToken()}";
    }

    /**
     * @return string Base URL of the REST API including the version
     * @throws SalesforceException If no instance URL has been set
     */
    private function getDataUrl(): string
    {
        return "{$this->getInstanceUrl()}/services/data/{$this->apiVersion}";
    }

    /**
     * Request body for creating, updating and upserting multiple records.
     *
     * @param string $object
     * @param array<array<string, mixed>> $records
     * @param bool $allOrNone
     * @return array<string, mixed>
     */
    private function getCollectionData(string $object, array $records, bool $allOrNone): array
    {
        return [
            'allOrNone' => $allOrNone,
            'records' => array_map(
                static fn(array $record): array => array_merge(['attributes' => ['type' => $object]], $record),
                array_values($records)
            ),
        ];
    }

    /**
     * Send a request with authorization and decode the JSON response.
     *
     * @param string $method
     * @param string $url
     * @param array<string, string> $additionalHeaders
     * @param array<string, mixed> $options Additional Guzzle request options
     * @return mixed
     * @throws GuzzleException
     * @throws SalesforceException On client error or if the status code is not 200
     */
    private function requestJson(string $method, string $url, array $additionalHeaders, array $options = []): mixed
    {
        $headers = $this->getHeaders(
            ['Authorization' => $this->getAuthorization()],
            $additionalHeaders
        );

        try {
            $response = $this->sendApiRequest($method, $url, ['headers' => $headers] + $options);
        } catch (ClientException $e) {
            throw SalesforceException::fromClientException($e);
        }

        $status = $response->getStatusCode();

        if ($status !== 200) {
            throw new SalesforceException(
                "Error: call to URL {$url} failed with status {$status}, response: {$response->getReasonPhrase()}"
            );
        }

        return json_decode($response->getBody(), true);
    }

    /**
     * Send a request to the API and handle an expired session, if enabled.
     *
     * @param string $method
     * @param string $url Absolute URL starting with the instance URL
     * @param array<string, mixed> $options Guzzle request options including the headers
     * @return ResponseInterface
     * @throws GuzzleException
     * @throws SalesforceException If the new login fails
     */
    private function sendApiRequest(string $method, string $url, array $options): ResponseInterface
    {
        try {
            return $this->sendHttpRequest($method, $url, $options);
        } catch (ClientException $e) {
            $authorization = $this->getAuthorization();

            /* a custom Authorization header cannot be renewed */
            if (
                $this->authentication === null
                || ($options['headers']['Authorization'] ?? null) !== $authorization
                || !$this->isSessionExpired($e->getResponse())
            ) {
                throw $e;
            }
        }

        $path = substr($url, strlen($this->getInstanceUrl()));

        $this->authentication->authenticate();
        $this->setAccessToken($this->authentication->getAccessToken());
        $this->setInstanceUrl($this->authentication->getInstanceUrl());

        $options['headers']['Authorization'] = $this->getAuthorization();

        return $this->sendHttpRequest($method, $this->getInstanceUrl() . $path, $options);
    }

    /**
     * @param ResponseInterface $response
     * @return bool
     */
    private function isSessionExpired(ResponseInterface $response): bool
    {
        if ($response->getStatusCode() !== 401) {
            return false;
        }

        $errors = json_decode((string)$response->getBody(), true);

        return is_array($errors) && ($errors[0]['errorCode'] ?? null) === 'INVALID_SESSION_ID';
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
