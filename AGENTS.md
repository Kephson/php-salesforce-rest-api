# AGENTS.md

Guidance for AI coding agents working in this repository.

## Working rules

- **Never commit.** Do not run `git commit`, `git push`, `git tag` or create pull requests. Leave changes in the working tree; the maintainer reviews and commits them.
- **English everywhere in the project**: code, comments, PHPDoc, documentation, changelog, file names and suggested commit messages.
- **German in conversation**: talk to the maintainer in German.
- `IMPROVEMENTS.md` is a local, numbered backlog. It is ignored through `.git/info/exclude` and must never be committed. It may be missing in other clones.
- Never write real Salesforce credentials to tracked files. They belong in `example/config.php`, which is gitignored.

## Project overview

`ehaerer/php-salesforce-rest-api` is a small PHP wrapper around the Salesforce REST API, distributed as a Composer library via Packagist (MIT license). It is a fork of `bjsmasth/php-salesforce-rest-api`, with later work from the Cleeng and jerkob forks.

- PHP `>=8.2`, `ext-json`, `guzzlehttp/guzzle ^7.19`
- Dev dependency: `ergebnis/composer-normalize`
- Autoloading: PSR-4, `EHAERER\Salesforce\` maps to `src/`
- Default Salesforce API version: `v61.0`
- No framework, no database use, no build step

## Layout

| Path | Purpose |
| --- | --- |
| `src/SalesforceFunctions.php` | Main class: query, CRUD, describe and custom endpoint calls |
| `src/Authentication/AuthenticationInterface.php` | Contract: `getAccessToken()`, `getInstanceUrl()` |
| `src/Authentication/PasswordAuthentication.php` | OAuth 2.0 username-password flow |
| `src/Exception/SalesforceException.php` | Base exception; `getErrors()` returns the decoded Salesforce error body |
| `src/Exception/SalesforceAuthenticationException.php` | Thrown on 4xx responses during authentication |
| `example/index.php` | Runnable demo and ddev docroot |
| `example/config.sample.php` | Template for `example/config.php` |
| `.ddev/config.yaml` | Local environment (PHP 8.2, nginx-fpm) |

## Architecture

1. `PasswordAuthentication` receives the OAuth form parameters (`grant_type`, `client_id`, `client_secret`, `username`, `password` with the security token appended).
2. `setEndpoint()` selects the login host. The default is `https://login.salesforce.com/`; sandboxes use `https://test.salesforce.com/`. **The trailing slash is required**, because the token path is appended directly.
3. `authenticate()` posts to `services/oauth2/token` and stores the access token and instance URL. Calling the getters before it succeeds raises a PHP `Error` (uninitialized typed property).
4. The caller passes both values to `new SalesforceFunctions($instanceUrl, $accessToken, $apiVersion)`. The two classes are otherwise independent; there is no automatic token refresh.

### `SalesforceFunctions` methods

All paths except `customEndpoint` are relative to `{instanceUrl}/services/data/{apiVersion}`. Each method takes an optional `$additionalHeaders` array.

| Method | Request | Returns |
| --- | --- | --- |
| `query($query)` | `GET /query?q=` | Decoded array, first result page only |
| `retrieve($object, $field, $id)` | `GET /sobjects/{object}/{field}/{id}` | Decoded record, looked up by the given ID field |
| `create($object, $data, $headers, $fullResponse)` | `POST /sobjects/{object}/` | New ID, or the decoded response if `$fullResponse` is true |
| `update($object, $id, $data)` | `PATCH /sobjects/{object}/{id}` | HTTP status code |
| `upsert($object, $field, $id, $data)` | `PATCH /sobjects/{object}/{field}/{id}` | HTTP status code |
| `delete($object, $id)` | `DELETE /sobjects/{object}/{id}` | `true` |
| `describe($object)` | `GET /sobjects/{object}/describe/` | Decoded metadata |
| `customEndpoint($path, $data, $successStatusCode, $headers, $method)` | `{method} {instanceUrl}/services/{path}` | PSR-7 `ResponseInterface` |

### Error handling

- 4xx responses are converted to `SalesforceException`, **except in `query()`**, which lets Guzzle's `ClientException` through.
- 5xx and connection errors always surface as Guzzle exceptions (`GuzzleException`).
- An unexpected success status raises `SalesforceException` without `getErrors()` data.

### Known pitfalls

- `customEndpoint()` only accepts a string and JSON-encodes it again, so an already encoded JSON string arrives double-encoded.
- Additional headers are merged with `array_merge_recursive`, so they append to defaults such as `Content-type` and cannot replace them.
- A 4xx response with a non-JSON body causes a `TypeError` in `setErrors()`.
- Object names, field names and IDs are not URL-encoded.
- Every method creates its own `GuzzleHttp\Client`, so HTTP calls cannot be mocked by injection.

Update this section when one of these is fixed.

## Development

The host may not have PHP or Composer; run everything through ddev.

```bash
ddev start
ddev composer install
ddev composer validate --strict
ddev composer normalize --dry-run
ddev composer audit
ddev exec 'find src example -name "*.php" | xargs -n1 php -l'
```

There are **no automated tests, static analysis, code style tooling or CI**. Run the checks above after a change, and state clearly what was not tested.

### Running the example

Copy `example/config.sample.php` to `example/config.php`, add credentials, then open <https://php-salesforce-rest-api.ddev.site>.

**Every page load creates a real Lead** in the connected org. Use a sandbox, and do not open the page without the maintainer's approval if `example/config.php` exists.

## Conventions

- Follow `.editorconfig`: UTF-8, LF, 4 spaces for PHP, 2 for YAML, final newline. `composer.json` is the exception: it uses 2 spaces.
- Match the existing style: typed properties, parameters and return values, plus PHPDoc with `@throws`.
- This is a public library. Treat signature, return type and exception changes as breaking, and point them out.
- Code must run on PHP 8.2 while `composer.json` allows it.
- The default API version appears twice in `src/SalesforceFunctions.php` (constant and property default) and also in `example/index.php`. The README example sets its own version. Keep them consistent.
- For user-visible changes, update the README usage section and its changelog (newest first, `DD.MM.YYYY` headings).

## Branches and releases

- `dev` is the working branch; `main` is the release and pull request target.
- Releases are Git tags without a `v` prefix (latest: `1.3.0`). `composer.json` has no `version` field.
- Tagging and publishing are done by the maintainer only.
