<?php /** @noinspection PhpUnused */

declare(strict_types=1);

namespace EHAERER\Salesforce\Authentication;

use SensitiveParameter;

/**
 * OAuth 2.0 username-password flow.
 *
 * Salesforce retires this flow on 2027-02-20 without opt-out. It is already blocked by default
 * in orgs created in Summer '23 or later, and External Client Apps do not support it.
 *
 * @deprecated Use {@see ClientCredentialsAuthentication} or {@see JwtBearerAuthentication} instead.
 *             This class will be removed in a later major release.
 * @see https://help.salesforce.com/s/articleView?id=005461279&language=en_US&type=1
 */
class PasswordAuthentication extends AbstractAuthentication
{

    /**
     * @var array<string, string>
     */
    protected array $options;

    /**
     * PasswordAuthentication constructor.
     *
     * @param array<string, string> $options Form parameters of the token request
     */
    public function __construct(#[SensitiveParameter] array $options)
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
