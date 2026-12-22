<?php

declare(strict_types=1);

namespace EHAERER\Salesforce;

use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use InvalidArgumentException;
use Psr\Http\Message\ResponseInterface;
use SensitiveParameter;

/**
 * Shared HTTP client handling of the authentication and API classes.
 *
 * @internal
 */
trait HttpClientTrait
{

    /**
     * Timeouts of the default client in seconds. A custom client uses its own settings.
     */
    private const float DEFAULT_TIMEOUT = 120.0;
    private const float DEFAULT_CONNECT_TIMEOUT = 10.0;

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
     * @var float|null
     */
    private ?float $timeout = null;

    /**
     * @var float|null
     */
    private ?float $connectTimeout = null;

    /**
     * Set the timeouts of this object in seconds. They also replace the settings of a custom client.
     *
     * @param float|null $timeout Maximum duration of a whole request, 0 for no limit, null for the client setting
     * @param float|null $connectTimeout Maximum duration of the connection setup, 0 for the limit of the
     *                                   HTTP handler, null for the client setting
     * @throws InvalidArgumentException If a timeout is negative
     */
    public function setTimeouts(?float $timeout = null, ?float $connectTimeout = null): void
    {
        if ($timeout < 0 || $connectTimeout < 0) {
            throw new InvalidArgumentException('Timeouts must not be negative');
        }

        $this->timeout = $timeout;
        $this->connectTimeout = $connectTimeout;
    }

    /**
     * Use a custom Guzzle client, e.g. to set a proxy, to add middleware or to mock requests.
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
    protected function sendHttpRequest(string $method, string $url, #[SensitiveParameter] array $options): ResponseInterface
    {
        $client = $this->httpClient ?? self::$defaultHttpClient ??= new Client([
            'timeout' => self::DEFAULT_TIMEOUT,
            'connect_timeout' => self::DEFAULT_CONNECT_TIMEOUT,
        ]);

        $timeouts = array_filter(
            ['timeout' => $this->timeout, 'connect_timeout' => $this->connectTimeout],
            static fn(?float $seconds): bool => $seconds !== null
        );

        /* error handling relies on exceptions, even if they are disabled in a custom client */
        return $client->request($method, $url, ['http_errors' => true] + $options + $timeouts);
    }
}
