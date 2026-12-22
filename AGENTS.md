# AGENTS.md

Guidance for AI coding agents working in this repository.

## Working rules

- **Never commit.** Do not run `git commit`, `git push`, `git tag` or create pull requests. Leave changes in the working tree; the maintainer reviews and commits them.
- **Always suggest a commit message** in English after changing files. Match the existing history: short, lowercase, past tense (e.g. `updated composer dependencies`).
- **English everywhere in the project**: code, comments, PHPDoc, documentation, changelog, file names and suggested commit messages.
- **German in conversation**: talk to the maintainer in German.
- `IMPROVEMENTS.md` is a local, numbered backlog. It is ignored through `.git/info/exclude` and must never be committed. It may be missing in other clones.
- Never write real Salesforce credentials to tracked files. They belong in `example/config.php`, which is gitignored.

## Project overview

`ehaerer/php-salesforce-rest-api` is a small PHP wrapper around the Salesforce REST API, distributed as a Composer library via Packagist (MIT license). It is a fork of `bjsmasth/php-salesforce-rest-api`, with later work from the Cleeng and jerkob forks.

- PHP `>=8.3`, `ext-ctype`, `ext-json`, `guzzlehttp/guzzle ^7.19`; `ext-openssl` is suggested for the JWT bearer flow
- Dev dependencies: `phpunit/phpunit` (`^12`, the last major version for PHP 8.3), `ergebnis/composer-normalize`
- Autoloading: PSR-4, `EHAERER\Salesforce\` maps to `src/`
- Default Salesforce API version: `v68.0` (Winter '27)
- No framework, no database use, no build step

## Layout

| Path | Purpose |
| --- | --- |
| `src/SalesforceFunctions.php` | Main class: query, CRUD, describe and custom endpoint calls |
| `src/HttpClientTrait.php` | `setHttpClient()`, `setTimeouts()` and request sending for all authentication classes and `SalesforceFunctions` |
| `src/Authentication/AuthenticationInterface.php` | Contract: `getAccessToken()`, `getInstanceUrl()` |
| `src/Authentication/AbstractAuthentication.php` | Shared token request, response validation and getters |
| `src/Authentication/ClientCredentialsAuthentication.php` | OAuth 2.0 client credentials flow (needs a My Domain URL) |
| `src/Authentication/JwtBearerAuthentication.php` | OAuth 2.0 JWT bearer flow, RS256 (needs `ext-openssl`) |
| `src/Authentication/RefreshTokenAuthentication.php` | OAuth 2.0 refresh token flow |
| `src/Authentication/PasswordAuthentication.php` | OAuth 2.0 username-password flow. Deprecated: Salesforce retires it on 2027-02-20. Do not extend it or use it in examples |
| `src/Exception/SalesforceException.php` | Base exception; `getErrors()` returns the decoded Salesforce error body, `getErrorCode()` the first error code |
| `src/Exception/SalesforceAuthenticationException.php` | Thrown if the authentication fails |
| `tests/` | PHPUnit tests, `MockHttpClientTrait` provides mocked HTTP clients |
| `phpunit.xml.dist` | PHPUnit configuration |
| `example/index.php` | Runnable demo (client credentials flow) and ddev docroot |
| `example/config.sample.php` | Template for `example/config.php` |
| `.ddev/config.yaml` | Local environment (PHP 8.3, nginx-fpm) |

## Architecture

1. An authentication class extends `AbstractAuthentication` and supplies the form parameters through `getTokenRequestParameters()`. Add new flows the same way; override `handleTokenResponse()` to read extra response fields. `PasswordAuthentication` takes the raw form parameters as an array, the others take named constructor arguments.
2. `setEndpoint()` selects the login host. The default is `https://login.salesforce.com/`; sandboxes use `https://test.salesforce.com/`. A trailing slash is optional.
3. `authenticate()` posts to `services/oauth2/token` and stores the access token and instance URL. Calling the getters before it succeeds throws `SalesforceAuthenticationException`, as does an incomplete token response.
4. `SalesforceFunctions::fromAuthentication($authentication, $apiVersion)` copies both values from any `AuthenticationInterface`. Alternatively, the caller passes them to `new SalesforceFunctions($instanceUrl, $accessToken, $apiVersion)`. The objects are otherwise independent, unless `enableReauthentication($authentication)` is called: a 401 with `INVALID_SESSION_ID` then triggers one new login and one retry.

### `SalesforceFunctions` methods

All paths except `customEndpoint` are relative to `{instanceUrl}/services/data/{apiVersion}`. Each method takes an optional `$additionalHeaders` array.

| Method | Request | Returns |
| --- | --- | --- |
| `query($query)` | `GET /query?q=` | Decoded array, first result page only |
| `queryMore($nextRecordsUrl)` | `GET {instanceUrl}{nextRecordsUrl}` | Decoded array, next result page |
| `queryRecords($query)` | `query()`, then `queryMore()` per page | Lazy `Generator` over all records; exceptions are thrown while iterating |
| `retrieve($object, $field, $id)` | `GET /sobjects/{object}/{field}/{id}` | Decoded record, looked up by the given ID field |
| `create($object, $data, $headers, $fullResponse)` | `POST /sobjects/{object}/` | New ID, or the decoded response if `$fullResponse` is true |
| `update($object, $id, $data)` | `PATCH /sobjects/{object}/{id}` | HTTP status code |
| `upsert($object, $field, $id, $data)` | `PATCH /sobjects/{object}/{field}/{id}` | HTTP status code |
| `delete($object, $id)` | `DELETE /sobjects/{object}/{id}` | `true` |
| `describe($object)` | `GET /sobjects/{object}/describe/` | Decoded metadata |
| `getRecord($object, $id, $fields)` | `GET /sobjects/{object}/{id}?fields=` | Decoded record |
| `search($sosl)` | `GET /search?q=` | Decoded response with `searchRecords` |
| `limits()` | `GET /limits` | Decoded limits |
| `createMany($object, $records, $allOrNone)` | `POST /composite/sobjects` | Result per record |
| `retrieveMany($object, $ids, $fields)` | `POST /composite/sobjects/{object}` | Records in ID order, `null` if not readable |
| `updateMany($object, $records, $allOrNone)` | `PATCH /composite/sobjects` | Result per record |
| `upsertMany($object, $field, $records, $allOrNone)` | `PATCH /composite/sobjects/{object}/{field}` | Result per record |
| `deleteMany($ids, $allOrNone)` | `DELETE /composite/sobjects?ids=` | Result per record |
| `composite($requests, $allOrNone)` | `POST /composite` | Decoded response with `compositeResponse` |
| `batch($requests, $haltOnError)` | `POST /composite/batch` | Decoded response with `results` and `hasErrors` |
| `customEndpoint($path, $data, $successStatusCode, $headers, $method)` | `{method} {instanceUrl}/services/{path}` | PSR-7 `ResponseInterface` |

### Error handling

- All Guzzle exceptions (4xx, 5xx, connection errors, timeouts) are converted with `fromGuzzleException()`: to `SalesforceAuthenticationException` during the login, otherwise to `SalesforceException`. The code is the HTTP status, or 0 without a response. `getErrors()` is empty if the body is not JSON.
- `getPrevious()` returns the Guzzle exception. It contains the request with credentials, so never log or print it completely.
- A missing instance URL or access token throws `SalesforceException`.
- Invalid JSON in a successful response throws `SalesforceException` with the HTTP status as code. Error bodies are decoded leniently.
- An unexpected success status raises `SalesforceException` without `getErrors()` data.

### Known pitfalls

- `*Many()`, `composite()` and `batch()` return HTTP 200 even if single records or requests fail. They do not throw in this case, callers have to check the results.
- `customEndpoint()` sends strings as raw body, JSON-encodes other data and sends no body for `null`. Its path is not encoded.
- Additional headers replace defaults of the same name, including `Authorization`.
- Object names, field names and IDs are encoded by `encodePathSegment()`. Pass raw values; use it for new path parameters too.
- Send API requests through the private methods `requestJson()` (decoded response) or `request()` (PSR-7 response) in `SalesforceFunctions`. They handle authorization, expired sessions, errors and expected status codes. Send token requests through `sendHttpRequest()` from `HttpClientTrait`, never through a new `GuzzleHttp\Client`. Otherwise custom clients and mocks set with `setHttpClient()` are bypassed.
- The default timeouts (120 s, 10 s to connect) are set in the default client only, so custom clients keep their own. Values from `setTimeouts()` are sent as request options and override both. The authentication object used for re-authentication has its own timeouts.
- The default client is static, so objects stay serializable. Do not store it in an instance property.

Update this section when one of these is fixed.

## Development

The host may not have PHP or Composer; run everything through ddev.

```bash
ddev start
ddev composer install
ddev composer test
ddev composer validate --strict
ddev composer normalize --dry-run
ddev composer audit
ddev exec 'find src tests example -name "*.php" | xargs -n1 php -l'
```

There is **no static analysis, code style tooling or CI**. Run the checks above after a change, and state clearly what was not tested.

### Tests

- The tests use Guzzle's `MockHandler` and must never send real requests. They do not prove that Salesforce accepts a request.
- Cover new API methods in `SalesforceFunctionsTest::provideApiCalls()`, this also runs the error tests for them. Methods with object names, field names or IDs in the path also belong into `providePathMethods()`.
- Add a regression test for every bug fix.
- Do not add keys or credentials as fixtures. The JWT tests create their keys at runtime.

### Running the example

Copy `example/config.sample.php` to `example/config.php`, add credentials, then open <https://php-salesforce-rest-api.ddev.site>.

Opening the page logs in and reads data. **Clicking the button (any POST request) creates a real Lead** in the connected org. Do neither without the maintainer's approval if `example/config.php` exists.

## Conventions

- Follow `.editorconfig`: UTF-8, LF, 4 spaces for PHP, 2 for YAML, final newline. `composer.json` is the exception: it uses 2 spaces.
- Start every PHP file with `declare(strict_types=1)`. Mark parameters containing secrets with `#[\SensitiveParameter]`, also in overriding methods.
- Match the existing style: typed properties, parameters and return values, plus PHPDoc with `@throws`.
- This is a public library. Treat signature, return type and exception changes as breaking, and point them out.
- Code must run on PHP 8.3 while `composer.json` allows it.
- The default API version is defined only in `SalesforceFunctions::DEFAULT_API_VERSION`. When raising it, also update the release name in its comment, the README and this file.
- For user-visible changes, update the README usage section and its changelog (newest first, `DD.MM.YYYY` headings).

## Branches and releases

- `dev` is the working branch; `main` is the release and pull request target.
- Releases are Git tags without a `v` prefix (latest: `1.3.0`). `composer.json` has no `version` field.
- Tagging and publishing are done by the maintainer only.
