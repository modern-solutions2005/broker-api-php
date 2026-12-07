<?php

require_once __DIR__ . '/../lib/BrokerApi.php';

$api = new BrokerApi(require __DIR__ . '/config.php');

$symbol = $api->getSymbol('BTCUSD');

// Returns tickets of the opened orders
$tickets = $api->call('AdminOpenOrder', [
    'TradingAccountId' => 1,
    'SymbolId' => $symbol['Id'],
    // Volume is in the margin currency of the symbol: 0.001 BTC
    'Volume' => $api->volumeToInt($symbol['Id'], 0.001),
    'TradeCmd' => BrokerApi::TradeCmd['SELL'],
]);

$ticket = $tickets[0];

$api->call('AdminModifyOrder', [
    'Ticket' => $ticket,
    'Comment' => 'Test ' . time(),
]);

// AdminCloseOrder and AdminDeleteOrder (for limit and stop orders)
// are not in the public API docs and need a full access token
$api->call('AdminCloseOrder', ['Ticket' => $ticket]);

var_dump($tickets);
