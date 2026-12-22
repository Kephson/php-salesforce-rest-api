<?php

declare(strict_types=1);

namespace EHAERER\Salesforce\Exception;

class SalesforceAuthenticationException extends SalesforceException
{

    protected const string ERROR_MESSAGE = 'Salesforce authentication request error';
}
