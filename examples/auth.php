<?php

require_once __DIR__ . '/../lib/BrokerApi.php';

$api = new BrokerApi(require __DIR__ . '/config.php');

try {
    $auth = $api->call('ApiTraderAuth', [
        'Login' => 'test@example.com',
        'Password' => 'testPassword',
        'IP' => '10.11.12.13',
        'UserAgent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 '
            . '(KHTML, like Gecko) Chrome/71.0.3578.80 Safari/537.36',
    ]);

    echo 'JWT: ' . $auth['JWT'] . ' ClientId: ' . $auth['ClientId'] . PHP_EOL;
} catch (BrokerApi_Exception $e) {
    echo 'Error: ' . $e->getKey() . PHP_EOL;
}
