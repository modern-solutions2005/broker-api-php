<?php

require_once __DIR__ . '/../lib/BrokerApi.php';

$api = new BrokerApi(require __DIR__ . '/config.php');

$email = 'test@example.com';
$current_password = 'test222';
$new_password = 'test111';

try {
    // Throws if the current password is wrong
    $api->call('PasswordCheck', [
        'Login' => $email,
        'Password' => $current_password,
        'SessionType' => BrokerApi::SessionType['TRADER'],
    ]);

    $client_id = $api->search('Id')
        ->from(BrokerApi::SearchContext['Clients'])
        ->where('Email', '=', $email)
        ->limit(1)
        ->execute()
        ->get('Id');

    if (!$client_id) {
        throw new RuntimeException('ClientNotFound');
    }

    $api->call('PasswordSet', [
        'ClientId' => $client_id,
        'Login' => $email,
        'Password' => $new_password,
        'SessionType' => BrokerApi::SessionType['TRADER'],
    ]);

    echo 'Password changed' . PHP_EOL;
} catch (BrokerApi_Exception $e) {
    echo 'Error: ' . $e->getKey() . PHP_EOL;
}
