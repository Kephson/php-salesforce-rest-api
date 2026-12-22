<?php
/*
 * you can test this script with ddev local: https://github.com/drud/ddev/
 * 1. start ddev with 'ddev start'
 * 2. load all packages with 'ddev composer update'
 * 3. copy /example/config.sample.php to /example/config.php and add the credentials
 *    of your External Client App and your My Domain URL (see "Getting Started" in README.md)
 * 4. call the script via https://php-sf-rest-api.local/
*/

use EHAERER\Salesforce\Authentication\ClientCredentialsAuthentication;
use EHAERER\Salesforce\Exception\SalesforceAuthenticationException;
use EHAERER\Salesforce\Exception\SalesforceException;
use EHAERER\Salesforce\SalesforceFunctions;
use GuzzleHttp\Exception\GuzzleException;

if (!file_exists('../vendor/autoload.php')) {
    print 'Before you can start: please do a "composer install" or "composer update" to load the dependencies.';
} else if (!file_exists('config.php')) {
    print 'Before you can start: please copy config.sample.php to config.php and add your app configuration.';
} else {
    require_once '../vendor/autoload.php';
    $options = require 'config.php';

    if (!isset($options['client_id'], $options['client_secret'], $options['endpoint'])) {
        print 'Please add client_id, client_secret and endpoint to config.php, see config.sample.php.';
        return;
    }

    $salesforce = new ClientCredentialsAuthentication(
        $options['client_id'],
        $options['client_secret'],
        $options['endpoint']
    );
    $errorMessage = 'Error-Message: ';

    try {
        $salesforce->authenticate();
    } catch (SalesforceAuthenticationException|SalesforceException $e) {
        print $errorMessage . $e->getMessage();
        return;
    } catch (GuzzleException $e) {
        print $errorMessage . $e->getMessage();
        return;
    }

    /* if you need access token or instance url */
    $accessToken = $salesforce->getAccessToken();
    $instanceUrl = $salesforce->getInstanceUrl();

    $salesforceFunctions = new SalesforceFunctions($instanceUrl, $accessToken, "v61.0");

    /* query function */
    $queryData = [];
    $query = 'select Id,Name from ACCOUNT LIMIT 2';
    try {
        $queryData = $salesforceFunctions->query($query);
    } catch (SalesforceException $e) {
        print $errorMessage . $e->getMessage();
    } catch (GuzzleException $e) {
        print $errorMessage . $e->getMessage();
    }
    print '############ query function with 2 accounts ############' . "\r\n";
    print '<pre>';
    print_r($queryData);
    print '</pre>';

    /* create function */
    $createData = [];
    try {
        $createData = $salesforceFunctions->create(
            'Lead',
            ['FirstName' => 'Max', 'LastName' => 'Muster', 'Company' => 'My company', 'Status' => 'new'],
            [],
            true
        );
    } catch (SalesforceException $e) {
        print $errorMessage . $e->getMessage();
    } catch (GuzzleException $e) {
        print $errorMessage . $e->getMessage();
    }
    print '############ create function with lead ############' . "\r\n";
    print '<pre>';
    print_r($createData);
    print '</pre>';

    /* retrieve function */
    $retrieveData = [];
    if (isset($createData['id'])) {
        try {
            $retrieveData = $salesforceFunctions->retrieve('Lead', 'Id', $createData['id']);
        } catch (SalesforceException $e) {
            print $errorMessage . $e->getMessage();
        } catch (GuzzleException $e) {
            print $errorMessage . $e->getMessage();
        }
        print '############ retrieve function with lead id ############' . "\r\n";
        print '<pre>';
        print_r($retrieveData);
        print '</pre>';
    }
}
