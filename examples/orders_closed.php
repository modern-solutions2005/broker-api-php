<?php

require_once __DIR__ . '/../lib/BrokerApi.php';

$api = new BrokerApi(require __DIR__ . '/config.php');

$result = $api->search(
    'TradingAccounts.CurrencyId',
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
    [BrokerApi::expr('Profit + Commission + Swap'), 'TotalProfit'],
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
    ->offset(0)
    ->execute();

// Integer values to floats
$orders = array_map(fn (array $order) => array_merge($order, [
    'OpenPrice' => $api->priceFromInt($order['SymbolId'], $order['OpenPrice']),
    'ClosePrice' => $api->priceFromInt($order['SymbolId'], $order['ClosePrice']),
    'Volume' => $api->volumeFromInt($order['SymbolId'], $order['Volume']),
    'Profit' => $api->depositFromInt($order['TradingAccounts.CurrencyId'], $order['Profit']),
    'Commission' => $api->depositFromInt($order['TradingAccounts.CurrencyId'], $order['Commission']),
]), $result->asArray());

var_dump([
    'orders' => $orders,
    'tickets' => $result->asArray('Ticket'),
    'by_ticket' => $result->asMap('Ticket'),
    'profits' => $result->asMap('Ticket', 'TotalProfit'),
    'first' => $result->first(),
]);
