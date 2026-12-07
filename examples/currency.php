<?php

require_once __DIR__ . '/../lib/BrokerApi.php';

$api = new BrokerApi(require __DIR__ . '/config.php');

var_dump([
    'by_name' => $api->getCurrency('USD'),
    'by_id' => $api->getCurrency(6),
]);
