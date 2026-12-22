<?php

declare(strict_types=1);

namespace EHAERER\Salesforce\Tests;

use EHAERER\Salesforce\Exception\SalesforceException;
use EHAERER\Salesforce\SalesforceFunctions;
use GuzzleHttp\Client;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

final class HttpClientTraitTest extends TestCase
{

    use MockHttpClientTrait;

    public function testCustomClientKeepsItsTimeouts(): void
    {
        $options = $this->sendRequest(['timeout' => 7]);

        self::assertSame(7, $options['timeout']);
        self::assertArrayNotHasKey('connect_timeout', $options);
    }

    public function testTimeoutsReplaceClientSettings(): void
    {
        $options = $this->sendRequest(
            ['timeout' => 7],
            static fn(SalesforceFunctions $f) => $f->setTimeouts(timeout: 0, connectTimeout: 2.5)
        );

        self::assertSame(0.0, $options['timeout']);
        self::assertSame(2.5, $options['connect_timeout']);
    }

    public function testNullKeepsClientSetting(): void
    {
        $options = $this->sendRequest(['timeout' => 7], static function (SalesforceFunctions $f): void {
            $f->setTimeouts(timeout: 1);
            $f->setTimeouts(connectTimeout: 2);
        });

        self::assertSame(7, $options['timeout']);
        self::assertSame(2.0, $options['connect_timeout']);
    }

    #[DataProvider('provideNegativeTimeouts')]
    public function testNegativeTimeoutsAreRejected(?float $timeout, ?float $connectTimeout): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new SalesforceFunctions())->setTimeouts($timeout, $connectTimeout);
    }

    /**
     * @return iterable<string, array{float|null, float|null}>
     */
    public static function provideNegativeTimeouts(): iterable
    {
        yield 'timeout' => [-1.0, null];
        yield 'connect timeout' => [null, -1.0];
    }

    public function testDefaultClient(): void
    {
        $property = new ReflectionProperty(SalesforceFunctions::class, 'defaultHttpClient');
        $property->setValue(null, null);

        try {
            /* fails before a request is sent, because the data cannot be encoded */
            (new SalesforceFunctions('https://example.invalid', 'token'))->create('Account', "\xff");
            self::fail('No exception was thrown');
        } catch (SalesforceException) {
            $client = $property->getValue();
        } finally {
            $property->setValue(null, null);
        }

        self::assertInstanceOf(Client::class, $client);
        $config = (new ReflectionProperty(Client::class, 'config'))->getValue($client);
        self::assertSame(120.0, $config['timeout']);
        self::assertSame(10.0, $config['connect_timeout']);
    }

    public function testObjectWithoutCustomClientIsSerializable(): void
    {
        $functions = new SalesforceFunctions('https://example.com', 'token');
        $functions->setTimeouts(1, 2);

        self::assertEquals($functions, unserialize(serialize($functions)));
    }

    /**
     * @param array<string, mixed> $config
     * @param (callable(SalesforceFunctions): void)|null $configure
     * @return array<string, mixed> Guzzle options of the request
     */
    private function sendRequest(array $config, ?callable $configure = null): array
    {
        $functions = new SalesforceFunctions('https://example.com', 'token');
        $functions->setHttpClient($this->createHttpClient([$this->jsonResponse([])], $config));

        if ($configure !== null) {
            $configure($functions);
        }

        $functions->limits();

        return $this->history[0]['options'];
    }
}
