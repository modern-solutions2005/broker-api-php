<?php

require_once __DIR__ . '/../lib/BrokerApi.php';

$api = new BrokerApi(require __DIR__ . '/config.php');

$jwt = $api->call('GetJWT', [
    'ClientId' => 1,
    'IP' => '10.11.12.13',
    'UserAgent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 '
        . '(KHTML, like Gecko) Chrome/71.0.3578.80 Safari/537.36',
    'SessionType' => BrokerApi::SessionType['TRADER'],
]);

echo 'JWT: ' . $jwt . PHP_EOL;
