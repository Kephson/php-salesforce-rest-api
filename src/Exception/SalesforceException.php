<?php /** @noinspection PhpUnused */

declare(strict_types=1);

namespace EHAERER\Salesforce\Exception;

use Exception;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\RequestException;
use SensitiveParameter;

class SalesforceException extends Exception
{

    /**
     * Prefix of the messages created by fromGuzzleException()
     */
    protected const string ERROR_MESSAGE = 'Salesforce request error';

    /**
     * @var array
     */
    private array $errors = [];

    /**
     * Wrap any Guzzle exception, which stays available through getPrevious(). The code is the HTTP status
     * code, or 0 if there was no response, e.g. because of a timeout.
     *
     * @param GuzzleException $e
     * @return static
     */
    public static function fromGuzzleException(#[SensitiveParameter] GuzzleException $e): static
    {
        $response = $e instanceof RequestException ? $e->getResponse() : null;
        $responseData = $response !== null ? json_decode((string)$response->getBody(), true) : null;

        $ret = new static(static::ERROR_MESSAGE . ': ' . $e->getMessage(), $response?->getStatusCode() ?? 0, $e);
        $ret->setErrors(is_array($responseData) ? $responseData : []);
        return $ret;
    }

    /**
     * @param ClientException $e
     * @return SalesforceException
     * @deprecated Use fromGuzzleException() instead
     */
    public static function fromClientException(#[SensitiveParameter] ClientException $e): SalesforceException
    {
        return static::fromGuzzleException($e);
    }

    /**
     * First Salesforce error code, e.g. MALFORMED_QUERY, or the OAuth error of a failed login, e.g. invalid_grant.
     *
     * @return string|null Null if the response does not contain an error code
     */
    public function getErrorCode(): ?string
    {
        $errorCode = $this->errors[0]['errorCode'] ?? $this->errors['error'] ?? null;

        return is_string($errorCode) ? $errorCode : null;
    }

    /**
     * @return array
     */
    public function getErrors(): array
    {
        return $this->errors;
    }

    /**
     * @param array $errors
     */
    public function setErrors(array $errors): void
    {
        $this->errors = $errors;
    }
}
