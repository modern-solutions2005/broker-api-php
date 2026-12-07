<?php

require_once __DIR__ . '/../lib/BrokerApi.php';

$api = new BrokerApi(require __DIR__ . '/config.php');

// PasswordCheck throws if the password is wrong
try {
    $api->call('PasswordCheck', [
        'Login' => 'test@example.com',
        'Password' => 'aaa111',
        'SessionType' => BrokerApi::SessionType['TRADER'],
    ]);
    echo 'Right' . PHP_EOL;
} catch (BrokerApi_Exception $e) {
    echo 'Wrong: ' . $e->getKey() . PHP_EOL;
}
