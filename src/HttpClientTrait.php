<?php

namespace EHAERER\Salesforce;

use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use Psr\Http\Message\ResponseInterface;

/**
 * Shared HTTP client handling of the authentication and API classes.
 *
 * @internal
 */
trait HttpClientTrait
{

    /**
     * Default client, reused to keep connections open. It is static because a Guzzle client cannot be
     * serialized, and objects using this trait should stay serializable if no custom client is set.
     */
    private static ?ClientInterface $defaultHttpClient = null;

    /**
     * @var ClientInterface|null
     */
    private ?ClientInterface $httpClient = null;

    /**
     * Use a custom Guzzle client, e.g. to set timeouts or a proxy, to add middleware or to mock requests.
     *
     * @param ClientInterface $httpClient
     */
    public function setHttpClient(ClientInterface $httpClient): void
    {
        $this->httpClient = $httpClient;
    }

    /**
     * @param string $method
     * @param string $url
     * @param array<string, mixed> $options Guzzle request options
     * @return ResponseInterface
     * @throws GuzzleException
     */
    protected function sendHttpRequest(string $method, string $url, array $options): ResponseInterface
    {
        $client = $this->httpClient ?? self::$defaultHttpClient ??= new Client();

        /* error handling relies on exceptions, even if they are disabled in a custom client */
        return $client->request($method, $url, ['http_errors' => true] + $options);
    }
}
