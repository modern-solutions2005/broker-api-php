<?php

require_once __DIR__ . '/../lib/BrokerApi.php';

$api = new BrokerApi(require __DIR__ . '/config.php');

$profile_url = 'https://my.example.com/';

try {
    $auth = $api->call('ApiTraderAuth', [
        'Login' => 'test@example.com',
        'Password' => 'testPassword',
        'IP' => $_SERVER['REMOTE_ADDR'] ?? '10.11.12.13',
        'UserAgent' => $_SERVER['HTTP_USER_AGENT'] ?? 'Mozilla/5.0',
    ]);

    $url = $profile_url . '?jwt=' . urlencode($auth['JWT']);
    echo '<a href="' . htmlspecialchars($url) . '">Login to profile</a>';
} catch (BrokerApi_Exception $e) {
    echo 'Error: ' . htmlspecialchars($e->getKey());
}
