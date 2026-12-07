<?php

require_once __DIR__ . '/../lib/BrokerApi.php';

$api = new BrokerApi(require __DIR__ . '/config.php');

// floatMode() enables float mode for one search;
// 'floatMode' => true in the config enables it for every request
$orders = $api->search(
    'Ticket',
    'OpenTime',
    'CloseTime',
    'TradeCmd',
    'Volume',
    'OpenPrice',
    'ClosePrice',
    'SymbolId',
    'Profit',
    'Commission',
    'Swap',
)
    ->from(BrokerApi::SearchContext['Orders'])
    ->where('TradingAccountId', '=', 1)
    ->andWhere('CloseTime', '>', 0)
    ->andWhere('TradeCmd', 'IN', [
        BrokerApi::TradeCmd['BUY'],
        BrokerApi::TradeCmd['SELL'],
    ])
    ->orderBy('Ticket', 'DESC')
    ->limit(10)
    ->floatMode()
    ->execute()
    ->asArray();

var_dump($orders);
