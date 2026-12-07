<?php

require_once __DIR__ . '/../lib/BrokerApi.php';

$api = new BrokerApi(require __DIR__ . '/config.php');

$terminal_url = 'https://terminal.example.com/';

try {
    $auth = $api->call('ApiTraderAuth', [
        'Login' => 'test@example.com',
        'Password' => 'testPassword',
        'IP' => $_SERVER['REMOTE_ADDR'] ?? '10.11.12.13',
        'UserAgent' => $_SERVER['HTTP_USER_AGENT'] ?? 'Mozilla/5.0',
        // Rejects unverified clients if the broker blocks them in the terminal
        'Place' => 'terminal',
    ]);

    $url = $terminal_url . '?jwt=' . urlencode($auth['JWT']);
    echo '<a href="' . htmlspecialchars($url) . '">Login to terminal</a>';
} catch (BrokerApi_Exception $e) {
    echo 'Error: ' . htmlspecialchars($e->getKey());
}
