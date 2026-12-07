<?php

require_once __DIR__ . '/../lib/BrokerApi.php';

$api = new BrokerApi(require __DIR__ . '/config.php');

// Can be called no more than once a second
$quotes = $api->call('SymbolQuotesGet', [
    'Symbols' => ['BTCUSD', 'EURUSD'],
]);

foreach ($quotes as $symbol => $quote) {
    // null if the symbol has no quote yet
    if ($quote === null) {
        continue;
    }

    echo $symbol . ' '
        . $api->priceFromInt($symbol, $quote['Bid']) . ' / '
        . $api->priceFromInt($symbol, $quote['Ask']) . PHP_EOL;
}
