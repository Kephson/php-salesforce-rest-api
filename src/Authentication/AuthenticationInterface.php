<?php /** @noinspection PhpUnused */

declare(strict_types=1);

namespace EHAERER\Salesforce\Authentication;

interface AuthenticationInterface
{

    /**
     * @return string
     */
    public function getAccessToken(): string;

    /**
     * @return string
     */
    public function getInstanceUrl(): string;
}
