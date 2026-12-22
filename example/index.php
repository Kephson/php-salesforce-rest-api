<?php
/*
 * you can test this script with ddev local: https://github.com/ddev/ddev
 * 1. start ddev with 'ddev start'
 * 2. load all packages with 'ddev composer update'
 * 3. copy /example/config.sample.php to /example/config.php and add the credentials
 *    of your External Client App and your My Domain URL (see "Getting Started" in README.md)
 * 4. call the script via https://php-salesforce-rest-api.ddev.site/
 *
 * Opening the page only reads data. The button creates a Lead in the connected org.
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
        print $errorMessage . htmlspecialchars($e->getMessage());
        return;
    } catch (GuzzleException $e) {
        print $errorMessage . htmlspecialchars($e->getMessage());
        return;
    }

    /* if you need access token or instance url */
    $accessToken = $salesforce->getAccessToken();
    $instanceUrl = $salesforce->getInstanceUrl();

    $salesforceFunctions = new SalesforceFunctions($instanceUrl, $accessToken);

    /* query function */
    $queryData = [];
    $query = 'select Id,Name from ACCOUNT LIMIT 2';
    try {
        $queryData = $salesforceFunctions->query($query);
    } catch (SalesforceException $e) {
        print $errorMessage . htmlspecialchars($e->getMessage());
    } catch (GuzzleException $e) {
        print $errorMessage . htmlspecialchars($e->getMessage());
    }
    print '############ query function with 2 accounts ############' . "\r\n";
    print '<pre>';
    print htmlspecialchars(print_r($queryData, true));
    print '</pre>';

    /* only create a Lead if the button was clicked, not on every page load */
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        print '<form method="post"><button type="submit">Create a Lead in the connected org</button></form>';
        return;
    }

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
        print $errorMessage . htmlspecialchars($e->getMessage());
    } catch (GuzzleException $e) {
        print $errorMessage . htmlspecialchars($e->getMessage());
    }
    print '############ create function with lead ############' . "\r\n";
    print '<pre>';
    print htmlspecialchars(print_r($createData, true));
    print '</pre>';

    /* retrieve function */
    $retrieveData = [];
    if (isset($createData['id'])) {
        try {
            $retrieveData = $salesforceFunctions->retrieve('Lead', 'Id', $createData['id']);
        } catch (SalesforceException $e) {
            print $errorMessage . htmlspecialchars($e->getMessage());
        } catch (GuzzleException $e) {
            print $errorMessage . htmlspecialchars($e->getMessage());
        }
        print '############ retrieve function with lead id ############' . "\r\n";
        print '<pre>';
        print htmlspecialchars(print_r($retrieveData, true));
        print '</pre>';
    }
}
