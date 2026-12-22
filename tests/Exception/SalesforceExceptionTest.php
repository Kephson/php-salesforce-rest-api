<?php

declare(strict_types=1);

namespace EHAERER\Salesforce\Tests\Exception;

use EHAERER\Salesforce\Exception\SalesforceAuthenticationException;
use EHAERER\Salesforce\Exception\SalesforceException;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SalesforceExceptionTest extends TestCase
{

    /**
     * @param array<int|string, mixed> $errors
     */
    #[DataProvider('provideErrorBodies')]
    public function testErrorsAndErrorCode(string $body, array $errors, ?string $errorCode): void
    {
        $previous = new ClientException('Message', new Request('GET', '/'), new Response(400, [], $body));
        $exception = SalesforceException::fromGuzzleException($previous);

        self::assertSame('Salesforce request error: Message', $exception->getMessage());
        self::assertSame(400, $exception->getCode());
        self::assertSame($previous, $exception->getPrevious());
        self::assertSame($errors, $exception->getErrors());
        self::assertSame($errorCode, $exception->getErrorCode());
    }

    /**
     * @return iterable<string, array{string, array<int|string, mixed>, string|null}>
     */
    public static function provideErrorBodies(): iterable
    {
        yield 'API error' => ['[{"errorCode":"NOT_FOUND"}]', [['errorCode' => 'NOT_FOUND']], 'NOT_FOUND'];
        yield 'OAuth error' => ['{"error":"invalid_grant"}', ['error' => 'invalid_grant'], 'invalid_grant'];
        yield 'other JSON' => ['{"a":1}', ['a' => 1], null];
        yield 'error code is not a string' => ['{"error":{"a":1}}', ['error' => ['a' => 1]], null];
        yield 'JSON string' => ['"error"', [], null];
        yield 'HTML' => ['<html></html>', [], null];
        yield 'empty' => ['', [], null];
    }

    public function testErrorsWithoutResponse(): void
    {
        $request = new Request('GET', '/');

        foreach ([new ConnectException('Timeout', $request), new RequestException('Error', $request)] as $previous) {
            $exception = SalesforceException::fromGuzzleException($previous);

            self::assertSame(0, $exception->getCode());
            self::assertSame([], $exception->getErrors());
            self::assertSame($previous, $exception->getPrevious());
        }
    }

    public function testDeprecatedFactory(): void
    {
        $previous = new ClientException('Message', new Request('GET', '/'), new Response(400));

        self::assertSame(SalesforceException::class, SalesforceException::fromClientException($previous)::class);

        $exception = SalesforceAuthenticationException::fromClientException($previous);
        self::assertSame(SalesforceAuthenticationException::class, $exception::class);
        self::assertSame('Salesforce authentication request error: Message', $exception->getMessage());
    }
}
