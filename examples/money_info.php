<?php

require_once __DIR__ . '/../lib/BrokerApi.php';

$api = new BrokerApi(require __DIR__ . '/config.php');

$trading_account_id = 1;

// Result is keyed by trading account id
$money_info = $api->call('MoneyInfo', [
    'TradingAccounts' => [$trading_account_id],
    'Currency' => 'USD',
]);

var_dump($money_info[$trading_account_id]);
