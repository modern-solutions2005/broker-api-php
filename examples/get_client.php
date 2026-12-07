<?php

require_once __DIR__ . '/../lib/BrokerApi.php';

$api = new BrokerApi(require __DIR__ . '/config.php');

try {
    var_dump($api->call('ClientGet', ['Id' => 1]));
} catch (BrokerApi_Exception $e) {
    // getKey() is the API error key, e.g. ClientNotFound
    echo 'Error: ' . $e->getKey() . ' ' . $e->getDescription() . PHP_EOL;
    var_dump($e->getArgs());
}
