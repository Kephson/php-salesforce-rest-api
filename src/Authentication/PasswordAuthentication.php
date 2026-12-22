<?php /** @noinspection PhpUnused */

namespace EHAERER\Salesforce\Authentication;

/**
 * OAuth 2.0 username-password flow.
 *
 * Salesforce blocks this flow by default in orgs created in Summer '23 or later,
 * and External Client Apps do not support it.
 * Prefer {@see ClientCredentialsAuthentication} or {@see JwtBearerAuthentication}.
 */
class PasswordAuthentication extends AbstractAuthentication
{

    /**
     * @var string
     */
    protected string $client;

    /**
     * @var array
     */
    protected array $options;

    /**
     * PasswordAuthentication constructor.
     *
     * @param $options
     */
    public function __construct($options)
    {
        $this->options = $options;
    }

    /**
     * @inheritDoc
     */
    protected function getTokenRequestParameters(): array
    {
        return $this->options;
    }
}
