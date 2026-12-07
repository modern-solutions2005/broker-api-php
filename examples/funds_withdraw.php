<?php

require_once __DIR__ . '/../lib/BrokerApi.php';

$api = new BrokerApi(require __DIR__ . '/config.php');

$trading_account_id = 1;
$currency = 'USD';
$amount = 100;
$pay_system_code = 'YM';
$purse = '123456712345';

try {
    $amount_int = $api->depositToInt($currency, $amount);

    $money = $api->call('MoneyInfo', [
        'TradingAccounts' => [$trading_account_id],
    ])[$trading_account_id];

    if ($money['Free'] - $money['Credit'] < $amount_int) {
        throw new RuntimeException('NotEnoughMoney');
    }

    // PaySystem adds the withdrawal to the client's personal account history
    $result = $api->call('BalanceAdd', [
        'TradingAccountId' => $trading_account_id,
        'Amount' => -$amount_int,
        'Comment' => implode(' ', ['WD', $pay_system_code, $amount, $purse]),
        'PaySystem' => $pay_system_code,
        'Purse' => $purse,
    ]);

    var_dump($result['Ticket']);
} catch (Exception $e) {
    echo 'Error: ' . $e->getMessage() . PHP_EOL;
}
