<?php

declare(strict_types=1);

namespace EHAERER\Salesforce\Tests;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\RequestInterface;
use Throwable;

/**
 * Creates HTTP clients that answer from a queue and record all requests, so no test uses the network.
 */
trait MockHttpClientTrait
{

    /**
     * Recorded requests of all clients in the order they were sent
     *
     * @var array<int, array{request: RequestInterface, options: array<string, mixed>}>
     */
    private array $history = [];

    /**
     * @param array<int, Response|Throwable> $queue
     * @param array<string, mixed> $config
     */
    private function createHttpClient(array $queue, array $config = []): Client
    {
        $stack = HandlerStack::create(new MockHandler($queue));
        $stack->push(Middleware::history($this->history));

        return new Client(['handler' => $stack] + $config);
    }

    private function jsonResponse(mixed $data, int $status = 200): Response
    {
        return new Response($status, ['Content-Type' => 'application/json'], json_encode($data, JSON_THROW_ON_ERROR));
    }

    private function errorResponse(int $status, string $errorCode): Response
    {
        return $this->jsonResponse([['errorCode' => $errorCode, 'message' => 'Some message']], $status);
    }

    private function tokenResponse(string $accessToken = 'new-token', string $instanceUrl = 'https://new.example.com'): Response
    {
        return $this->jsonResponse(['access_token' => $accessToken, 'instance_url' => $instanceUrl]);
    }

    private function getRequest(int $index = 0): RequestInterface
    {
        self::assertArrayHasKey($index, $this->history, "Request {$index} was not sent");

        return $this->history[$index]['request'];
    }

    private function assertRequest(string $method, string $uri, ?string $body = null, int $index = 0): void
    {
        $request = $this->getRequest($index);

        self::assertSame($method, $request->getMethod());
        self::assertSame($uri, (string)$request->getUri());

        if ($body !== null) {
            self::assertSame($body, (string)$request->getBody());
        }
    }

    /**
     * Only checks the methods of this package, Guzzle does not hide its arguments.
     */
    private function assertTraceDoesNotContain(string $secret, Throwable $exception): void
    {
        $arguments = [];
        foreach ($exception->getTrace() as $frame) {
            $class = $frame['class'] ?? '';
            if (str_starts_with($class, 'EHAERER\\Salesforce\\') && !str_starts_with($class, __NAMESPACE__)) {
                $arguments[] = $frame['args'] ?? [];
            }
        }

        self::assertNotSame([], array_filter($arguments), 'The stack trace does not contain arguments');
        self::assertStringNotContainsString($secret, print_r($arguments, true));
    }
}
