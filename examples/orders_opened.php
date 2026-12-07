<?php

require_once __DIR__ . '/../lib/BrokerApi.php';

$api = new BrokerApi(require __DIR__ . '/config.php');

$orders = $api->search(
    'TradingAccounts.CurrencyId',
    'Ticket',
    'OpenTime',
    'TradeCmd',
    'Volume',
    'OpenPrice',
    'SymbolId',
    'Profit',
    'Commission',
    'Swap',
)
    ->from(BrokerApi::SearchContext['Orders'])
    ->where('TradingAccountId', '=', 1)
    ->andWhere('CloseTime', '=', 0)
    ->andWhere('SymbolId', '=', 7)
    ->andWhere('TradeCmd', 'IN', [
        BrokerApi::TradeCmd['BUY'],
        BrokerApi::TradeCmd['SELL'],
    ])
    ->orderBy('Ticket', 'DESC')
    ->limit(10)
    ->execute()
    ->asArray();

foreach ($orders as &$order) {
    $symbol_id = $order['SymbolId'];
    $currency_id = $order['TradingAccounts.CurrencyId'];
    $order['OpenPrice'] = $api->priceFromInt($symbol_id, $order['OpenPrice']);
    $order['Volume'] = $api->volumeFromInt($symbol_id, $order['Volume']);
    $order['Profit'] = $api->depositFromInt($currency_id, $order['Profit']);
    $order['Commission'] = $api->depositFromInt($currency_id, $order['Commission']);
}
unset($order);

var_dump($orders);
