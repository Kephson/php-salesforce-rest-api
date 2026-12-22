<?php /** @noinspection PhpUnused */

declare(strict_types=1);

namespace EHAERER\Salesforce\Authentication;

use SensitiveParameter;

/**
 * OAuth 2.0 client credentials flow for server-to-server integrations.
 *
 * The app needs this flow enabled and a "Run As" user assigned in Salesforce.
 */
class ClientCredentialsAuthentication extends AbstractAuthentication
{

    /**
     * @param string $clientId Consumer key
     * @param string $clientSecret Consumer secret
     * @param string $endPoint My Domain URL, e.g. https://example.my.salesforce.com/.
     *                         The generic login hosts do not support this flow.
     */
    public function __construct(
        protected string $clientId,
        #[SensitiveParameter] protected string $clientSecret,
        string $endPoint
    ) {
        $this->setEndpoint($endPoint);
    }

    /**
     * @inheritDoc
     */
    protected function getTokenRequestParameters(): array
    {
        return [
            'grant_type' => 'client_credentials',
            'client_id' => $this->clientId,
            'client_secret' => $this->clientSecret,
        ];
    }
}
