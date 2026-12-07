<?php

require_once __DIR__ . '/../lib/BrokerApi.php';

$api = new BrokerApi(require __DIR__ . '/config.php');

$email = 'test@example.com';

try {
    $client = $api->call('ClientCreate', [
        'Name' => 'Test',
        'Email' => $email,
        'Lang' => 'en',
    ]);

    $api->call('PasswordSet', [
        'ClientId' => $client['Id'],
        'Login' => $email,
        'Password' => 'aaa111',
        'SessionType' => BrokerApi::SessionType['TRADER'],
    ]);

    $trading_account = $api->call('TradingAccountCreate', [
        'ClientId' => $client['Id'],
        'Leverage' => 100,
        'SettingsTemplate' => 'USD',
        'DisplayName' => 'Dollar',
        'Tags' => ['USD'],
        'Type' => BrokerApi::TradingAccountType['REAL'],
    ]);

    $api->call('BalanceAdd', [
        'TradingAccountId' => $trading_account['Id'],
        'Amount' => $api->depositToInt('USD', 100),
        'Comment' => 'Welcome deposit',
    ]);

    var_dump($client, $trading_account);
} catch (BrokerApi_Exception $e) {
    echo 'Error: ' . $e->getKey() . PHP_EOL;
}
