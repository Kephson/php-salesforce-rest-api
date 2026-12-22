<?php /** @noinspection PhpUnused */

declare(strict_types=1);

namespace EHAERER\Salesforce\Authentication;

use SensitiveParameter;

/**
 * OAuth 2.0 refresh token flow. Exchanges an existing refresh token for a new access token.
 */
class RefreshTokenAuthentication extends AbstractAuthentication
{

    /**
     * @param string $clientId Consumer key
     * @param string $refreshToken Refresh token from a previous authorization
     * @param string|null $clientSecret Consumer secret, null if the app does not require one
     */
    public function __construct(
        protected string $clientId,
        #[SensitiveParameter] protected string $refreshToken,
        #[SensitiveParameter] protected ?string $clientSecret = null
    ) {
    }

    /**
     * Returns the current refresh token. If Salesforce issues a new one (refresh token rotation),
     * it differs from the constructor value after authenticate() and has to be stored by the caller.
     *
     * @return string
     */
    public function getRefreshToken(): string
    {
        return $this->refreshToken;
    }

    /**
     * @inheritDoc
     */
    protected function getTokenRequestParameters(): array
    {
        $parameters = [
            'grant_type' => 'refresh_token',
            'client_id' => $this->clientId,
            'refresh_token' => $this->refreshToken,
        ];

        if ($this->clientSecret !== null) {
            $parameters['client_secret'] = $this->clientSecret;
        }

        return $parameters;
    }

    /**
     * @inheritDoc
     */
    protected function handleTokenResponse(#[SensitiveParameter] array $response): void
    {
        parent::handleTokenResponse($response);

        if (!empty($response['refresh_token'])) {
            $this->refreshToken = $response['refresh_token'];
        }
    }
}
