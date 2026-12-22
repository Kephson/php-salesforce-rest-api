# PHP Salesforce REST API wrapper

-- Small and easy to use --

Forked from:
```bjsmasth/php-salesforce-rest-api``` ```Cleeng/php-salesforce-rest-api``` ```jerkob/php-salesforce-rest-api-forked```

## Similar packages

* SOQL with Doctrine DBAL: https://github.com/codelicia/trineforce
* Interacting with Salesforce objects: https://github.com/roblesterjr04/EloquentSalesForce

## Install

Via [Packagist](https://packagist.org/packages/ehaerer/php-salesforce-rest-api) with **[composer](https://getcomposer.org/)**:

``` bash
composer require ehaerer/php-salesforce-rest-api
```

# Getting Started

Setting up an External Client App

Since Spring '26, Salesforce no longer allows creating new Connected Apps by default. Use an External Client App instead. Existing Connected Apps can still be used with this package.

### 1. Create the app

1. Log into your Salesforce org and open `Setup` through the gear icon
2. Search for `External Client App Manager` and open it
3. Click `New External Client App`
4. Enter the app name, API name and contact email
5. Under `API (Enable OAuth Settings)` check `Enable OAuth`
6. Enter a callback URL. The client credentials and JWT bearer flows do not use it, so any valid URL such as `https://localhost` works
7. Add the OAuth scope `Manage user data via APIs (api)`
8. Enable the flow you want to use, see below
9. Click `Create`. It may take a few minutes until the app is available

### 2. Configure the flow

See [Authentication](#authentication) for the matching PHP classes.

**Client credentials** (recommended for server-to-server integrations)

1. Check `Enable Client Credentials Flow` in the OAuth settings of the app
2. After creating the app, open its `Policies` tab and click `Edit`
3. Under `OAuth Policies` check `Enable Client Credentials Flow` and enter the user for the API calls in `Run As (Username)`. Use a dedicated user with minimal permissions
4. Search for `My Domain` in `Setup` and copy the `Current My Domain URL`, it is needed as endpoint

**JWT bearer** (server-to-server with a certificate)

1. Create a private key and a self-signed certificate:
   ```bash
   openssl req -x509 -newkey rsa:2048 -nodes -sha256 -days 365 -keyout private.pem -out server.crt
   ```
   Keep `private.pem` secret, outside of the web root and out of version control. Renew the certificate before it expires
2. Check `Enable JWT Bearer Flow` in the OAuth settings of the app and upload `server.crt`
3. After creating the app, open its `Policies` tab, click `Edit` and set `Permitted Users` to `Admin approved users are pre-authorized`
4. Select the profiles or permission sets of the users that may use the app. Otherwise the login fails with `invalid_grant`

**Refresh token**

1. Also add the OAuth scope `Perform requests at any time (refresh_token, offline_access)`
2. Get the first refresh token through a user authorization, e.g. with the web server flow and your callback URL. This package does not include that step

**Username-password**

Do not use this flow for new integrations. External Client Apps do not support it, and Salesforce retires it on 20.02.2027.

### 3. Get the credentials

Open the `Settings` tab of the app and click `Consumer Key and Secret` in the `OAuth Settings` section. Use the _consumer key_ as client ID and the _consumer secret_ as client secret. The JWT bearer flow only needs the consumer key.

# Setup

### Example

See a full example which could be tested with [ddev local](https://github.com/ddev/ddev) in [/example folder](example/) folder. It uses the client credentials flow. Opening the page only reads data, the button creates a Lead in the connected org.

### Authentication

All authentication classes share the methods `setEndpoint()`, `authenticate()`, `getAccessToken()` and `getInstanceUrl()`.

| Class | Flow | Use case |
| --- | --- | --- |
| `ClientCredentialsAuthentication` | Client credentials | Server-to-server, runs as the user assigned to the app |
| `JwtBearerAuthentication` | JWT bearer | Server-to-server with a certificate, for a given user |
| `RefreshTokenAuthentication` | Refresh token | Renew access after a user has authorized the app |
| `PasswordAuthentication` | Username-password | **Deprecated**, stops working on 20.02.2027 |

#### Client credentials

```php
    /* requires the My Domain URL, login.salesforce.com and test.salesforce.com are not supported */
    $salesforce = new \EHAERER\Salesforce\Authentication\ClientCredentialsAuthentication(
        'CONSUMERKEY',
        'CONSUMERSECRET',
        'https://example.my.salesforce.com/'
    );
    $salesforce->authenticate();
```

#### JWT bearer

Requires the PHP extension `openssl`.

```php
    /* the private key can also be passed as PEM string, an optional passphrase is the fourth argument */
    $salesforce = new \EHAERER\Salesforce\Authentication\JwtBearerAuthentication(
        'CONSUMERKEY',
        'SALESFORCE_USERNAME',
        'file:///path/to/private.pem'
    );
    /* only for sandboxes */
    $salesforce->setEndpoint('https://test.salesforce.com/');
    $salesforce->authenticate();
```

If you use a My Domain URL as endpoint, also pass the named argument `audience: 'https://login.salesforce.com'` (or `https://test.salesforce.com` for sandboxes).

#### Refresh token

```php
    /* the consumer secret is optional if the app does not require it */
    $salesforce = new \EHAERER\Salesforce\Authentication\RefreshTokenAuthentication(
        'CONSUMERKEY',
        'REFRESH_TOKEN',
        'CONSUMERSECRET'
    );
    $salesforce->authenticate();

    /* store this value, Salesforce may have issued a new refresh token */
    $refreshToken = $salesforce->getRefreshToken();
```

#### Username-password (deprecated)

> **Warning:** Salesforce [retires this flow on 20.02.2027](https://help.salesforce.com/s/articleView?id=005461279&language=en_US&type=1) without opt-out. After that date, `PasswordAuthentication` can no longer log in. Switch to client credentials or JWT bearer before then.

The flow only works with an existing Connected App and is blocked by default in orgs created in Summer '23 or later.

```php
    $options = [
        'grant_type' => 'password',
        'client_id' => 'CONSUMERKEY', /* insert consumer key here */
        'client_secret' => 'CONSUMERSECRET', /* insert consumer secret here */
        'username' => 'SALESFORCE_USERNAME', /* insert Salesforce username here */
        'password' => 'SALESFORCE_PASSWORD' . 'SECURITY_TOKEN' /* insert Salesforce user password and security token here */
    ];

    $salesforce = new \EHAERER\Salesforce\Authentication\PasswordAuthentication($options);
    /* if you want to login to a Sandbox change the url to https://test.salesforce.com/ */
    $endPoint = 'https://login.salesforce.com/';
    $salesforce->setEndpoint($endPoint);
    $salesforce->authenticate();
```

### Usage

After `authenticate()`, the next steps are the same for all authentication classes:

```php
    $salesforceFunctions = \EHAERER\Salesforce\SalesforceFunctions::fromAuthentication($salesforce);

    /* optional: use another API version than the default v68.0 (Winter '27) */
    $salesforceFunctions = \EHAERER\Salesforce\SalesforceFunctions::fromAuthentication($salesforce, 'v67.0');
```

`fromAuthentication()` accepts any class that implements `AuthenticationInterface`, so you can also pass your own. If you only have the access token and instance URL, e.g. from a cache, use the constructor:

```php
    /* store these values after authenticate() */
    $accessToken = $salesforce->getAccessToken();
    $instanceUrl = $salesforce->getInstanceUrl();

    $salesforceFunctions = new \EHAERER\Salesforce\SalesforceFunctions($instanceUrl, $accessToken);
```

#### Query

```php
    $query = 'SELECT Id,Name FROM ACCOUNT LIMIT 100';

    $additionalHeaders = ['key' => 'value'];

    /* returns array with the queried data */
    $data = $salesforceFunctions->query($query, $additionalHeaders);
```

Salesforce splits large results into pages, and `query()` only returns the first one. Use `queryRecords()` to iterate over all records. It requests the next page when needed and keeps only one page in memory:

```php
    foreach ($salesforceFunctions->queryRecords('SELECT Id,Name FROM Account') as $record) {
        print $record['Name'];
    }
```

The requests are sent while iterating, so put the `try`/`catch` around the loop. Each page counts as an API call.

To control the paging yourself, use `queryMore()`:

```php
    $page = $salesforceFunctions->query('SELECT Id,Name FROM Account');
    $records = $page['records'];

    while (!empty($page['nextRecordsUrl'])) {
        $page = $salesforceFunctions->queryMore($page['nextRecordsUrl']);
        $records = array_merge($records, $page['records']);
    }
```

#### Create

```php
    $data = [
       'Name' => 'Some name',
    ];
    $additionalHeaders = ['key' => 'value'];

    /* returns the id of the created object or full response */
    $accountId = $salesforceFunctions->create('Account', $data, $additionalHeaders);
    $fullResponse = $salesforceFunctions->create('Account', $data, $additionalHeaders, true);
```

#### Retrieve

```php
    /* returns array with the selected fields of the record, or all fields without the third argument */
    $account = $salesforceFunctions->getRecord('Account', $id, ['Id', 'Name']);
```

Use `retrieve()` to find a record by the value of a field:

```php
    $additionalHeaders = ['key' => 'value'];

    /* returns array with the record, found by its Salesforce ID */
    $account = $salesforceFunctions->retrieve('Account', 'Id', $id, $additionalHeaders);

    /* or by the value of an external ID field */
    $account = $salesforceFunctions->retrieve('Account', 'MyExternalId__c', 'value', $additionalHeaders);
```

#### Update

```php
    $newData = [
       'Name' => 'another name',
    ];
    $additionalHeaders = ['key' => 'value'];

    /* returns statuscode */
    $salesforceFunctions->update('Account', $id, $newData, $additionalHeaders);
```

#### Upsert

```php
    $newData = [
       'Name' => 'another name',
    ];
    $additionalHeaders = ['key' => 'value'];

    /* returns statuscode */
    $salesforceFunctions->upsert('Account', 'API Name/ Field Name', 'value', $newData, $additionalHeaders);
```

#### Delete

```php
    $additionalHeaders = ['key' => 'value'];
    $salesforceFunctions->delete('Account', $id, $additionalHeaders);
```

#### Describe

```php
    $additionalHeaders = ['key' => 'value'];
    $salesforceFunctions->describe('Account', $additionalHeaders);
```

#### Search

```php
    /* SOSL search, the records are in $result['searchRecords'] */
    $result = $salesforceFunctions->search('FIND {Acme} IN NAME FIELDS RETURNING Account(Id,Name)');
```

Escape user input in SOSL and SOQL yourself, it is not escaped by this package.

#### Limits

```php
    $limits = $salesforceFunctions->limits();
    $remainingApiCalls = $limits['DailyApiRequests']['Remaining'];
```

#### Multiple records

Create, update, upsert or delete up to 200 records in one API call:

```php
    $results = $salesforceFunctions->createMany('Account', [
        ['Name' => 'First account'],
        ['Name' => 'Second account'],
    ]);
    $results = $salesforceFunctions->updateMany('Account', [['id' => $id, 'Name' => 'New name']]);
    $results = $salesforceFunctions->upsertMany('Account', 'MyExternalId__c', [['MyExternalId__c' => '1', 'Name' => 'Name']]);
    $results = $salesforceFunctions->deleteMany([$id]);

    /* failed records do not throw an exception */
    foreach ($results as $result) {
        if (!$result['success']) {
            print_r($result['errors']);
        }
    }

    /* roll back all records if one fails */
    $results = $salesforceFunctions->createMany('Account', [['Name' => 'Some name']], allOrNone: true);

    /* records in the order of the IDs, null if a record cannot be read */
    $accounts = $salesforceFunctions->retrieveMany('Account', [$id], ['Id', 'Name']);
```

#### Composite and batch

Run up to 25 requests in one API call. With `composite()`, a request can use the results of earlier ones:

```php
    $path = '/services/data/' . $salesforceFunctions->getApiVersion();

    $response = $salesforceFunctions->composite([
        [
            'method' => 'POST',
            'url' => "$path/sobjects/Account",
            'referenceId' => 'newAccount',
            'body' => ['Name' => 'Some name'],
        ],
        [
            'method' => 'POST',
            'url' => "$path/sobjects/Contact",
            'referenceId' => 'newContact',
            'body' => ['LastName' => 'Doe', 'AccountId' => '@{newAccount.id}'],
        ],
    ], allOrNone: true);

    /* failed requests do not throw an exception */
    foreach ($response['compositeResponse'] as $result) {
        print $result['referenceId'] . ': ' . $result['httpStatusCode'];
    }
```

Use `batch()` for independent requests:

```php
    $version = $salesforceFunctions->getApiVersion();

    $response = $salesforceFunctions->batch([
        ['method' => 'GET', 'url' => "$version/limits"],
        ['method' => 'PATCH', 'url' => "$version/sobjects/Account/$id", 'richInput' => ['Name' => 'New name']],
    ]);

    /* $response['hasErrors'] is true if a request failed, see statusCode in $response['results'] */
```

#### Custom endpoint

```php
    $additionalHeaders = ['key' => 'value'];
    /* arrays are JSON-encoded, strings are sent unchanged, null sends no body */
    $data = ['key' => 'value'];
    $salesforceFunctions->customEndpoint('apex/myCustomEndpoint', $data, 200, $additionalHeaders);
```

### Expired sessions

Access tokens expire. Pass the authentication object to `enableReauthentication()` to log in again automatically. If Salesforce answers with `INVALID_SESSION_ID`, the login and the failed request are each repeated once:

```php
    $salesforceFunctions->enableReauthentication($salesforce);
```

This also works with a stored access token, `authenticate()` is then only called when needed:

```php
    $salesforceFunctions = new \EHAERER\Salesforce\SalesforceFunctions($storedInstanceUrl, $storedAccessToken);
    $salesforceFunctions->enableReauthentication($salesforce);

    $data = $salesforceFunctions->query('SELECT Id,Name FROM Account LIMIT 100');

    /* store these values again, they may have changed */
    $accessToken = $salesforceFunctions->getAccessToken();
    $instanceUrl = $salesforceFunctions->getInstanceUrl();
```

- With `RefreshTokenAuthentication`, also store the value of `getRefreshToken()` after your requests.
- If the new login fails, the API methods throw a `SalesforceAuthenticationException`.
- Do not serialize `$salesforceFunctions` afterwards, e.g. into a session. It then contains the credentials of the authentication object.

### Timeouts

By default, a request is cancelled after 120 seconds and a connection attempt after 10 seconds. Change the limits with `setTimeouts()`, which is available in all authentication classes and `SalesforceFunctions`:

```php
    /* before calling authenticate() */
    $salesforce->setTimeouts(timeout: 15, connectTimeout: 5);

    /* e.g. for long-running custom endpoints, 0 disables the limit for the request */
    $salesforceFunctions->setTimeouts(timeout: 600, connectTimeout: 5);
```

An omitted value or `null` keeps the default. A timeout throws a `SalesforceException` with code 0, or a `SalesforceAuthenticationException` during the login. Salesforce may still have processed the request, so check this before repeating a write request.

### Custom HTTP client

All authentication classes and `SalesforceFunctions` accept a custom [Guzzle client](https://docs.guzzlephp.org/en/stable/quickstart.html), e.g. to set a proxy, to add middleware for logging and retries, or to mock requests in tests. The default timeouts do not apply to a custom client. Set them in the client or with `setTimeouts()`, which takes precedence.

```php
    $httpClient = new \GuzzleHttp\Client([
        'connect_timeout' => 5,
        'timeout' => 30,
    ]);

    /* before calling authenticate() */
    $salesforce->setHttpClient($httpClient);
    $salesforceFunctions->setHttpClient($httpClient);
```

If you log requests, make sure not to log the `Authorization` header and the body of the login request.

### Error handling

| Exception | Thrown when |
| --- | --- |
| `SalesforceAuthenticationException` | The login fails, including server errors and connection problems, the token response is incomplete or `authenticate()` was not called |
| `SalesforceException` | A request fails with an error response (4xx or 5xx), a connection problem or a timeout, it returns an unexpected status code or invalid JSON, or the access token or instance URL is missing |

`SalesforceAuthenticationException` extends `SalesforceException`, so catching the latter covers both.

```php
    try {
        $data = $salesforceFunctions->query('SELECT Id,Name FROM Account LIMIT 100');
    } catch (\EHAERER\Salesforce\Exception\SalesforceException $e) {
        /* HTTP status code, 0 if there was no response or its status code was unexpected */
        $statusCode = $e->getCode();
        /* decoded error response, e.g. [['errorCode' => 'MALFORMED_QUERY', 'message' => '...']] */
        $errors = $e->getErrors();
        /* first error code, e.g. 'MALFORMED_QUERY' or 'invalid_grant' for a failed login, null if there is none */
        $errorCode = $e->getErrorCode();
        /* original exception, e.g. a Guzzle ConnectException, null if there is none */
        $previous = $e->getPrevious();
    }
```

The Guzzle exception contains the request, including the access token or the login credentials. Do not log or dump it completely.

### Development

Run the tests with [ddev](https://github.com/ddev/ddev). They use mocked responses and need no Salesforce org:

```bash
ddev start
ddev composer install
ddev composer test
```

#### Changelog: ####

##### Unreleased #####
- [breaking] successful responses with invalid JSON throw a `SalesforceException` instead of returning `null`
- [breaking] `update()` has the return type `int` instead of `mixed`, only relevant for classes that override it
- [breaking] removed unused property `PasswordAuthentication::$client`
- added PHPUnit tests
- added missing requirement `ext-ctype`
- secrets are hidden in the stack trace arguments of this package
- [breaking] server errors (5xx), connection problems and timeouts throw a `SalesforceException` or `SalesforceAuthenticationException` instead of a Guzzle exception, which is available through `getPrevious()`
- added `SalesforceFunctions::fromAuthentication()` to create an instance from any `AuthenticationInterface` object
- added `getErrorCode()` to `SalesforceException`
- deprecated `SalesforceException::fromClientException()`, use `fromGuzzleException()` instead
- [breaking] requests are cancelled after 120 seconds and connection attempts after 10 seconds, custom HTTP clients keep their own settings
- added `setTimeouts()` to change the timeouts
- added `enableReauthentication()` to log in again automatically if the session has expired
- added `setHttpClient()` to use a custom Guzzle client for authentication and API requests
- added `getRecord()`, `search()` and `limits()`
- added `createMany()`, `retrieveMany()`, `updateMany()`, `upsertMany()` and `deleteMany()` for up to 200 records per API call
- added `composite()` and `batch()` to combine requests in one API call
- API requests send the access token with the standard `Bearer` scheme instead of `OAuth`
- the default HTTP client is reused for all requests
- added `queryRecords()` and `queryMore()` to get query results with more than one page
- added `ClientCredentialsAuthentication`, `JwtBearerAuthentication` and `RefreshTokenAuthentication`
- deprecated `PasswordAuthentication`, Salesforce retires the username-password flow on 20.02.2027
- updated setup guide for External Client Apps
- switched example to the client credentials flow, an existing `example/config.php` has to be adapted
- example only creates a Lead after clicking a button and escapes its output
- documented `retrieve()` and error handling
- raised PHP version to minimum version >= 8.3
- [breaking] raised default Salesforce API from v61.0 to v68.0 (Winter '27), pass the API version to the constructor to keep the old one
- added public constant `SalesforceFunctions::DEFAULT_API_VERSION`
- [breaking] `query()` throws a `SalesforceException` on client errors (4xx) like all other methods, instead of a Guzzle `ClientException`
- [breaking] `customEndpoint()` sends strings unchanged instead of JSON-encoding them again, and also accepts arrays and other JSON-encodable data
- [breaking] additional headers replace default headers of the same name instead of being appended
- [breaking] object names, field names and IDs are URL-encoded, do not encode them yourself or append query strings
- fixed `TypeError` on error responses without a JSON body
- missing access token or instance URL throws a `SalesforceException` instead of a PHP `Error`
- incomplete authentication responses throw a `SalesforceAuthenticationException`
- trailing slash in `setEndpoint()` is optional
- example stops after failed authentication

##### 21.05.2026 #####
- raised PHP version to minimum version >= 8.2
- updated ddev to latest version
- updated example code
- code cleanup
- set default Salesforce API to v61.0 (Summer '24)

##### 29.03.2022 #####
- updated Guzzle dependency to ^7.4
- added full example in /example folder with ddev local configuration
- added option to add additional headers like on https://developer.salesforce.com/docs/atlas.en-us.api_rest.meta/api_rest/headers.htm
- updated documentation

##### 06.05.2021 #####
- [breaking] switched version parameter in constructor to the end

##### 01.03.2021 #####
 - added method to use custom endpoints

##### 08.09.2020 #####
 - added describe method

##### 18.01.2020 #####
 - switched to PHP >7.0
 - renamed class from CRUD to SalesforceFunctions
 - added dependency to ext-json in composer package
