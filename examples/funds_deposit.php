<?php

require_once __DIR__ . '/../lib/BrokerApi.php';

$api = new BrokerApi(require __DIR__ . '/config.php');

$currency = 'USD';
$amount = 1000;
$pay_system_code = 'YM';
$purse = '123456712345';

// PaySystem adds the deposit to the client's personal account history
$result = $api->call('BalanceAdd', [
    'TradingAccountId' => 1,
    'Amount' => $api->depositToInt($currency, $amount),
    'Comment' => implode(' ', ['DP', $pay_system_code, $amount, $purse]),
    'PaySystem' => $pay_system_code,
    'Purse' => $purse,
]);

var_dump($result['Ticket']);
