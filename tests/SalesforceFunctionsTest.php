<?php

declare(strict_types=1);

namespace EHAERER\Salesforce\Tests;

use Closure;
use EHAERER\Salesforce\Authentication\AuthenticationInterface;
use EHAERER\Salesforce\Authentication\ClientCredentialsAuthentication;
use EHAERER\Salesforce\Exception\SalesforceAuthenticationException;
use EHAERER\Salesforce\Exception\SalesforceException;
use EHAERER\Salesforce\SalesforceFunctions;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use JsonException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Throwable;

final class SalesforceFunctionsTest extends TestCase
{

    use MockHttpClientTrait;

    private const string INSTANCE_URL = 'https://example.my.salesforce.com';
    private const string DATA_URL = self::INSTANCE_URL . '/services/data/' . SalesforceFunctions::DEFAULT_API_VERSION;

    /**
     * @param array<string, mixed>|array<int, mixed>|null $data Null for an empty body
     * @param Closure(SalesforceFunctions): mixed $call
     */
    #[DataProvider('provideApiCalls')]
    public function testApiCall(Closure $call, int $status, ?array $data, mixed $expected, string $method, string $path, string $body = ''): void
    {
        $response = $data === null ? new Response($status) : $this->jsonResponse($data, $status);

        self::assertSame($expected, $call($this->createFunctions($response)));
        self::assertCount(1, $this->history);
        $this->assertRequest($method, self::DATA_URL . $path, $body);
        self::assertSame('Bearer token', $this->getRequest()->getHeaderLine('Authorization'));

        if ($body !== '') {
            self::assertSame('application/json', $this->getRequest()->getHeaderLine('Content-Type'));
        }
    }

    /**
     * @return iterable<string, array<int, mixed>>
     */
    public static function provideApiCalls(): iterable
    {
        $record = ['Id' => '1', 'Name' => 'Test'];
        $results = [['id' => '1', 'success' => true, 'errors' => []]];

        yield 'query' => [
            static fn(SalesforceFunctions $f) => $f->query("SELECT Id FROM Account WHERE Name = 'a&b'"),
            200, ['records' => [$record]], ['records' => [$record]],
            'GET', '/query?q=SELECT%20Id%20FROM%20Account%20WHERE%20Name%20%3D%20%27a%26b%27',
        ];
        yield 'retrieve' => [
            static fn(SalesforceFunctions $f) => $f->retrieve('Account', 'Ext__c', '1'),
            200, $record, $record,
            'GET', '/sobjects/Account/Ext__c/1',
        ];
        yield 'getRecord with fields' => [
            static fn(SalesforceFunctions $f) => $f->getRecord('Account', '1', ['Id', 'Name']),
            200, $record, $record,
            'GET', '/sobjects/Account/1?fields=Id%2CName',
        ];
        yield 'getRecord without fields' => [
            static fn(SalesforceFunctions $f) => $f->getRecord('Account', '1'),
            200, $record, $record,
            'GET', '/sobjects/Account/1',
        ];
        yield 'create' => [
            static fn(SalesforceFunctions $f) => $f->create('Account', ['Name' => 'Test']),
            201, ['id' => '1', 'success' => true], '1',
            'POST', '/sobjects/Account/', '{"Name":"Test"}',
        ];
        yield 'create with full response' => [
            static fn(SalesforceFunctions $f) => $f->create('Account', ['Name' => 'Test'], [], true),
            201, ['id' => '1', 'success' => true], ['id' => '1', 'success' => true],
            'POST', '/sobjects/Account/', '{"Name":"Test"}',
        ];
        yield 'update' => [
            static fn(SalesforceFunctions $f) => $f->update('Account', '1', ['Name' => 'Test']),
            204, null, 204,
            'PATCH', '/sobjects/Account/1', '{"Name":"Test"}',
        ];
        yield 'upsert' => [
            static fn(SalesforceFunctions $f) => $f->upsert('Account', 'Ext__c', '1', ['Name' => 'Test']),
            201, ['id' => '1'], 201,
            'PATCH', '/sobjects/Account/Ext__c/1', '{"Name":"Test"}',
        ];
        yield 'delete' => [
            static fn(SalesforceFunctions $f) => $f->delete('Account', '1'),
            204, null, true,
            'DELETE', '/sobjects/Account/1',
        ];
        yield 'describe' => [
            static fn(SalesforceFunctions $f) => $f->describe('Account'),
            200, ['name' => 'Account'], ['name' => 'Account'],
            'GET', '/sobjects/Account/describe/',
        ];
        yield 'search' => [
            static fn(SalesforceFunctions $f) => $f->search('FIND {Acme}'),
            200, ['searchRecords' => []], ['searchRecords' => []],
            'GET', '/search?q=FIND%20%7BAcme%7D',
        ];
        yield 'limits' => [
            static fn(SalesforceFunctions $f) => $f->limits(),
            200, ['DailyApiRequests' => ['Remaining' => 1]], ['DailyApiRequests' => ['Remaining' => 1]],
            'GET', '/limits',
        ];
        yield 'createMany' => [
            static fn(SalesforceFunctions $f) => $f->createMany('Account', ['x' => ['Name' => 'Test']], true),
            200, $results, $results,
            'POST', '/composite/sobjects',
            '{"allOrNone":true,"records":[{"attributes":{"type":"Account"},"Name":"Test"}]}',
        ];
        yield 'retrieveMany' => [
            static fn(SalesforceFunctions $f) => $f->retrieveMany('Account', ['1', '2'], ['Id']),
            200, [$record, null], [$record, null],
            'POST', '/composite/sobjects/Account', '{"ids":["1","2"],"fields":["Id"]}',
        ];
        yield 'updateMany' => [
            static fn(SalesforceFunctions $f) => $f->updateMany('Account', [['id' => '1', 'Name' => 'Test']]),
            200, $results, $results,
            'PATCH', '/composite/sobjects',
            '{"allOrNone":false,"records":[{"attributes":{"type":"Account"},"id":"1","Name":"Test"}]}',
        ];
        yield 'upsertMany' => [
            static fn(SalesforceFunctions $f) => $f->upsertMany('Account', 'Ext__c', [['Ext__c' => '1']]),
            200, $results, $results,
            'PATCH', '/composite/sobjects/Account/Ext__c',
            '{"allOrNone":false,"records":[{"attributes":{"type":"Account"},"Ext__c":"1"}]}',
        ];
        yield 'deleteMany' => [
            static fn(SalesforceFunctions $f) => $f->deleteMany(['1', '2'], true),
            200, $results, $results,
            'DELETE', '/composite/sobjects?ids=1%2C2&allOrNone=true',
        ];
        yield 'composite' => [
            static fn(SalesforceFunctions $f) => $f->composite([['method' => 'GET']], true),
            200, ['compositeResponse' => []], ['compositeResponse' => []],
            'POST', '/composite', '{"allOrNone":true,"compositeRequest":[{"method":"GET"}]}',
        ];
        yield 'batch' => [
            static fn(SalesforceFunctions $f) => $f->batch([['method' => 'GET']], true),
            200, ['hasErrors' => false], ['hasErrors' => false],
            'POST', '/composite/batch', '{"haltOnError":true,"batchRequests":[{"method":"GET"}]}',
        ];
    }

    /**
     * @param Closure(SalesforceFunctions): mixed $call
     */
    #[DataProvider('provideAllMethods')]
    public function testClientErrorIsConverted(Closure $call): void
    {
        $exception = $this->catchException(
            fn() => $call($this->createFunctions($this->errorResponse(400, 'SOME_ERROR')))
        );

        self::assertSame(SalesforceException::class, $exception::class);
        self::assertSame(400, $exception->getCode());
        self::assertSame('SOME_ERROR', $exception->getErrorCode());
    }

    /**
     * @param Closure(SalesforceFunctions): mixed $call
     */
    #[DataProvider('provideAllMethods')]
    public function testConnectionErrorIsConverted(Closure $call): void
    {
        $previous = new ConnectException('Timeout', new Request('GET', self::INSTANCE_URL));
        $exception = $this->catchException(fn() => $call($this->createFunctions($previous)));

        self::assertSame(SalesforceException::class, $exception::class);
        self::assertSame(0, $exception->getCode());
        self::assertSame($previous, $exception->getPrevious());
    }

    /**
     * @param Closure(SalesforceFunctions): mixed $call
     */
    #[DataProvider('provideAllMethods')]
    public function testUnexpectedStatusCode(Closure $call): void
    {
        $this->expectException(SalesforceException::class);
        $this->expectExceptionMessage('failed with status 202');

        $call($this->createFunctions(new Response(202)));
    }

    /**
     * @return iterable<string, array{Closure(SalesforceFunctions): mixed}>
     */
    public static function provideAllMethods(): iterable
    {
        foreach (self::provideApiCalls() as $name => $arguments) {
            yield $name => [$arguments[0]];
        }

        yield 'queryMore' => [static fn(SalesforceFunctions $f) => $f->queryMore('/services/data/v68.0/query/1')];
        yield 'queryRecords' => [static fn(SalesforceFunctions $f) => iterator_to_array($f->queryRecords('SELECT Id'))];
        yield 'customEndpoint' => [static fn(SalesforceFunctions $f) => $f->customEndpoint('apex/test', null)];
    }

    public function testErrorWithoutJsonBody(): void
    {
        $exception = $this->catchException(
            fn() => $this->createFunctions(new Response(500, [], '<html>Error</html>'))->query('SELECT Id')
        );

        self::assertSame(500, $exception->getCode());
        self::assertSame([], $exception->getErrors());
        self::assertNull($exception->getErrorCode());
    }

    #[DataProvider('provideInvalidJson')]
    public function testInvalidJsonInSuccessfulResponse(string $body): void
    {
        $exception = $this->catchException(
            fn() => $this->createFunctions(new Response(200, [], $body))->query('SELECT Id')
        );

        self::assertSame(200, $exception->getCode());
        self::assertInstanceOf(JsonException::class, $exception->getPrevious());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideInvalidJson(): iterable
    {
        yield 'HTML' => ['<html></html>'];
        yield 'empty' => [''];
    }

    public function testDataThatCannotBeEncoded(): void
    {
        $this->expectException(SalesforceException::class);

        $this->createFunctions()->create('Account', ['Name' => "\xff"]);
    }

    public function testHttpErrorsCannotBeDisabledByCustomClient(): void
    {
        $functions = new SalesforceFunctions(self::INSTANCE_URL, 'token');
        $functions->setHttpClient($this->createHttpClient([$this->errorResponse(404, 'NOT_FOUND')], ['http_errors' => false]));

        $exception = $this->catchException(static fn() => $functions->query('SELECT Id'));

        self::assertSame('NOT_FOUND', $exception->getErrorCode());
    }

    public function testQueryRecordsFollowsAllPages(): void
    {
        $functions = $this->createFunctions(
            $this->jsonResponse(['records' => [['Id' => '1'], ['Id' => '2']], 'nextRecordsUrl' => '/services/data/v68.0/query/next']),
            $this->jsonResponse(['records' => [['Id' => '3']]])
        );

        $records = $functions->queryRecords('SELECT Id', ['X-Test' => 'a']);
        self::assertCount(0, $this->history, 'The first request has to be sent while iterating');

        /* keys must be unique, otherwise iterator_to_array() would lose records */
        self::assertSame([['Id' => '1'], ['Id' => '2'], ['Id' => '3']], iterator_to_array($records));
        self::assertCount(2, $this->history);
        $this->assertRequest('GET', self::INSTANCE_URL . '/services/data/v68.0/query/next', index: 1);
        self::assertSame('a', $this->getRequest(1)->getHeaderLine('X-Test'));
    }

    public function testQueryRecordsRejectsResponseWithoutRecords(): void
    {
        $this->expectException(SalesforceException::class);
        $this->expectExceptionMessage('does not contain records');

        iterator_to_array($this->createFunctions($this->jsonResponse([]))->queryRecords('SELECT Id'));
    }

    public function testQueryMore(): void
    {
        $functions = $this->createFunctions($this->jsonResponse(['records' => []]));

        self::assertSame(['records' => []], $functions->queryMore('/services/data/v68.0/query/1'));
        $this->assertRequest('GET', self::INSTANCE_URL . '/services/data/v68.0/query/1');
    }

    public function testQueryMoreRejectsForeignUrl(): void
    {
        $exception = $this->catchException(fn() => $this->createFunctions()->queryMore('.evil.example.com/'));

        self::assertStringContainsString('Invalid nextRecordsUrl', $exception->getMessage());
        self::assertCount(0, $this->history);
    }

    #[DataProvider('provideInvalidIds')]
    public function testDeleteManyRejectsInvalidIds(mixed $id): void
    {
        $exception = $this->catchException(fn() => $this->createFunctions()->deleteMany(['1', $id]));

        self::assertStringContainsString('Invalid Salesforce ID', $exception->getMessage());
        self::assertCount(0, $this->history);
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function provideInvalidIds(): iterable
    {
        yield 'additional ID' => ['2,3'];
        yield 'empty' => [''];
        yield 'integer' => [2];
    }

    #[DataProvider('provideCustomEndpointData')]
    public function testCustomEndpointBody(mixed $data, string $expectedBody): void
    {
        $response = new Response(202, [], 'raw');
        $functions = $this->createFunctions($response);

        self::assertSame($response, $functions->customEndpoint('apex/test?a=b', $data, 202, [], 'PUT'));
        $this->assertRequest('PUT', self::INSTANCE_URL . '/services/apex/test?a=b', $expectedBody);
    }

    /**
     * @return iterable<string, array{mixed, string}>
     */
    public static function provideCustomEndpointData(): iterable
    {
        yield 'string is sent unchanged' => ['{"a":1}', '{"a":1}'];
        yield 'array is encoded' => [['a' => 1], '{"a":1}'];
        yield 'false is encoded' => [false, 'false'];
        yield 'null sends no body' => [null, ''];
    }

    public function testAdditionalHeadersReplaceDefaults(): void
    {
        $this->createFunctions(new Response(200))->customEndpoint('apex/test', 'text', 200, [
            'content-type' => 'text/plain',
            'AUTHORIZATION' => 'Custom value',
            'X-Test' => 'a',
        ]);

        self::assertSame(['text/plain'], $this->getRequest()->getHeader('Content-Type'));
        self::assertSame(['Custom value'], $this->getRequest()->getHeader('Authorization'));
        self::assertSame(['a'], $this->getRequest()->getHeader('X-Test'));
    }

    /**
     * @param Closure(SalesforceFunctions, string): mixed $call
     */
    #[DataProvider('providePathMethods')]
    public function testPathSegmentsAreEncoded(Closure $call, int $status, string $path): void
    {
        $call($this->createFunctions($this->jsonResponse(['id' => '1'], $status)), 'a/b?c#d e');

        self::assertSame(self::DATA_URL . $path, (string)$this->getRequest()->getUri());
    }

    /**
     * @param Closure(SalesforceFunctions, string): mixed $call
     */
    #[DataProvider('providePathMethodCalls')]
    public function testRelativePathSegmentsAreRejected(Closure $call): void
    {
        foreach (['.', '..'] as $segment) {
            $exception = $this->catchException(fn() => $call($this->createFunctions(), $segment));
            self::assertStringContainsString('Invalid URL path segment', $exception->getMessage());
        }

        self::assertCount(0, $this->history);
    }

    /**
     * @return iterable<string, array{Closure(SalesforceFunctions, string): mixed, int, string}>
     */
    public static function providePathMethods(): iterable
    {
        $encoded = 'a%2Fb%3Fc%23d%20e';

        yield 'retrieve' => [static fn(SalesforceFunctions $f, string $v) => $f->retrieve($v, $v, $v), 200, "/sobjects/$encoded/$encoded/$encoded"];
        yield 'getRecord' => [static fn(SalesforceFunctions $f, string $v) => $f->getRecord($v, $v), 200, "/sobjects/$encoded/$encoded"];
        yield 'create' => [static fn(SalesforceFunctions $f, string $v) => $f->create($v, []), 201, "/sobjects/$encoded/"];
        yield 'update' => [static fn(SalesforceFunctions $f, string $v) => $f->update($v, $v, []), 200, "/sobjects/$encoded/$encoded"];
        yield 'upsert' => [static fn(SalesforceFunctions $f, string $v) => $f->upsert($v, $v, $v, []), 200, "/sobjects/$encoded/$encoded/$encoded"];
        yield 'delete' => [static fn(SalesforceFunctions $f, string $v) => $f->delete($v, $v), 204, "/sobjects/$encoded/$encoded"];
        yield 'describe' => [static fn(SalesforceFunctions $f, string $v) => $f->describe($v), 200, "/sobjects/$encoded/describe/"];
        yield 'retrieveMany' => [static fn(SalesforceFunctions $f, string $v) => $f->retrieveMany($v, ['1'], ['Id']), 200, "/composite/sobjects/$encoded"];
        yield 'upsertMany' => [static fn(SalesforceFunctions $f, string $v) => $f->upsertMany($v, $v, []), 200, "/composite/sobjects/$encoded/$encoded"];
    }

    /**
     * @return iterable<string, array{Closure(SalesforceFunctions, string): mixed}>
     */
    public static function providePathMethodCalls(): iterable
    {
        foreach (self::providePathMethods() as $name => $arguments) {
            yield $name => [$arguments[0]];
        }
    }

    public function testMissingInstanceUrl(): void
    {
        $this->expectException(SalesforceException::class);
        $this->expectExceptionMessage('No instance URL set');

        (new SalesforceFunctions(null, 'token'))->query('SELECT Id');
    }

    public function testMissingAccessToken(): void
    {
        $this->expectException(SalesforceException::class);
        $this->expectExceptionMessage('No access token set');

        (new SalesforceFunctions(self::INSTANCE_URL))->query('SELECT Id');
    }

    public function testInstanceUrlTrailingSlashIsRemoved(): void
    {
        self::assertSame(self::INSTANCE_URL, (new SalesforceFunctions(self::INSTANCE_URL . '/'))->getInstanceUrl());
    }

    public function testApiVersion(): void
    {
        $functions = $this->createFunctions($this->jsonResponse([]), $this->jsonResponse([]));
        self::assertSame(SalesforceFunctions::DEFAULT_API_VERSION, $functions->getApiVersion());

        $functions->setApiVersion('v60.0');
        $functions->limits();

        $this->assertRequest('GET', self::INSTANCE_URL . '/services/data/v60.0/limits');
        self::assertSame('v59.0', (new SalesforceFunctions(null, null, 'v59.0'))->getApiVersion());
    }

    public function testFromAuthentication(): void
    {
        $authentication = new class implements AuthenticationInterface {
            public function getAccessToken(): string
            {
                return 'own-token';
            }

            public function getInstanceUrl(): string
            {
                return 'https://own.example.com/';
            }
        };

        $functions = SalesforceFunctions::fromAuthentication($authentication, 'v60.0');

        self::assertSame('own-token', $functions->getAccessToken());
        self::assertSame('https://own.example.com', $functions->getInstanceUrl());
        self::assertSame('v60.0', $functions->getApiVersion());
        self::assertSame(
            SalesforceFunctions::DEFAULT_API_VERSION,
            SalesforceFunctions::fromAuthentication($authentication)->getApiVersion()
        );
    }

    public function testFromAuthenticationRequiresLogin(): void
    {
        $this->expectException(SalesforceAuthenticationException::class);

        SalesforceFunctions::fromAuthentication($this->createAuthentication());
    }

    public function testExpiredSessionIsRenewedOnce(): void
    {
        $functions = $this->createFunctions(
            $this->errorResponse(401, 'INVALID_SESSION_ID'),
            $this->jsonResponse(['id' => '1'], 201)
        );
        $functions->enableReauthentication($this->createAuthentication($this->tokenResponse()));

        self::assertSame('1', $functions->create('Account', ['Name' => 'Test']));
        self::assertCount(3, $this->history);
        $this->assertRequest(
            'POST',
            'https://new.example.com/services/data/' . SalesforceFunctions::DEFAULT_API_VERSION . '/sobjects/Account/',
            '{"Name":"Test"}',
            2
        );
        self::assertSame('Bearer new-token', $this->getRequest(2)->getHeaderLine('Authorization'));
        self::assertSame('new-token', $functions->getAccessToken());
        self::assertSame('https://new.example.com', $functions->getInstanceUrl());
    }

    public function testSecondExpiredSessionIsNotRenewed(): void
    {
        $functions = $this->createFunctions(
            $this->errorResponse(401, 'INVALID_SESSION_ID'),
            $this->errorResponse(401, 'INVALID_SESSION_ID')
        );
        $functions->enableReauthentication($this->createAuthentication($this->tokenResponse()));

        $exception = $this->catchException(static fn() => $functions->query('SELECT Id'));

        self::assertSame('INVALID_SESSION_ID', $exception->getErrorCode());
        self::assertCount(3, $this->history);
    }

    /**
     * @param array<string, string> $headers
     */
    #[DataProvider('provideErrorsWithoutReauthentication')]
    public function testOtherErrorsDoNotTriggerLogin(int $status, string $errorCode, array $headers): void
    {
        $functions = $this->createFunctions($this->errorResponse($status, $errorCode));
        $functions->enableReauthentication($this->createAuthentication());

        $exception = $this->catchException(static fn() => $functions->query('SELECT Id', $headers));

        self::assertSame($errorCode, $exception->getErrorCode());
        self::assertCount(1, $this->history);
    }

    /**
     * @return iterable<string, array{int, string, array<string, string>}>
     */
    public static function provideErrorsWithoutReauthentication(): iterable
    {
        yield 'other status' => [403, 'INVALID_SESSION_ID', []];
        yield 'other error code' => [401, 'OTHER', []];
        yield 'custom authorization' => [401, 'INVALID_SESSION_ID', ['Authorization' => 'Bearer other']];
    }

    public function testExpiredSessionWithoutReauthentication(): void
    {
        $exception = $this->catchException(
            fn() => $this->createFunctions($this->errorResponse(401, 'INVALID_SESSION_ID'))->query('SELECT Id')
        );

        self::assertSame('INVALID_SESSION_ID', $exception->getErrorCode());
        self::assertCount(1, $this->history);
    }

    public function testFailedReauthentication(): void
    {
        $functions = $this->createFunctions($this->errorResponse(401, 'INVALID_SESSION_ID'));
        $functions->enableReauthentication(
            $this->createAuthentication($this->jsonResponse(['error' => 'invalid_client'], 400))
        );

        $exception = $this->catchException(static fn() => $functions->query('SELECT Id'));

        self::assertInstanceOf(SalesforceAuthenticationException::class, $exception);
        self::assertSame('invalid_client', $exception->getErrorCode());
    }

    public function testAccessTokenIsHiddenInStackTrace(): void
    {
        $functions = new SalesforceFunctions(self::INSTANCE_URL, 'SECRET');
        $functions->setHttpClient($this->createHttpClient([$this->errorResponse(400, 'SOME_ERROR')]));

        $this->assertTraceDoesNotContain('SECRET', $this->catchException(static fn() => $functions->query('SELECT Id')));
    }

    private function createFunctions(Response|Throwable ...$queue): SalesforceFunctions
    {
        $functions = new SalesforceFunctions(self::INSTANCE_URL, 'token');
        $functions->setHttpClient($this->createHttpClient($queue));

        return $functions;
    }

    private function createAuthentication(Response ...$queue): ClientCredentialsAuthentication
    {
        $authentication = new ClientCredentialsAuthentication('id', 'secret', self::INSTANCE_URL);
        $authentication->setHttpClient($this->createHttpClient($queue));

        return $authentication;
    }

    /**
     * @param Closure(): mixed $call
     */
    private function catchException(Closure $call): SalesforceException
    {
        try {
            $call();
        } catch (SalesforceException $e) {
            return $e;
        }

        self::fail('No SalesforceException was thrown');
    }
}
