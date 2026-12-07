<?php

require_once __DIR__ . '/../lib/BrokerApi.php';

$api = new BrokerApi(require __DIR__ . '/config.php');

try {
    var_dump($api->call('TradingAccountGet', ['Id' => 1]));
} catch (BrokerApi_Exception $e) {
    echo 'Error: ' . $e->getKey() . PHP_EOL;
}
