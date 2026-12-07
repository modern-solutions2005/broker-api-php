<?php

// Router for the built-in PHP server used by tests/run.php

$body = json_decode(file_get_contents('php://input'), true);
$method = $body['method'] ?? '';

if ($method === 'Unauthorized') {
    header('HTTP/1.1 401 InvalidToken');
    echo 'HTTP Error 401 InvalidToken';
    return;
}

header('Content-Type: application/json');

if ($method === 'Missing') {
    echo json_encode([
        'jsonrpc' => '2.0',
        'id' => $body['id'],
        'error' => [
            'code' => -32001,
            'message' => 'ClientNotFound',
            'error' => ['Key' => 'ClientNotFound', 'Message' => 'Client not found', 'Args' => ['Id' => 1]],
        ],
    ]);
    return;
}

$results = [
    'SymbolsGet' => [['Id' => 1, 'Name' => 'EURUSD', 'FractionalDigits' => 5, 'MarginCurrencyId' => 2]],
    'CurrenciesGet' => [
        ['Id' => 2, 'Name' => 'EUR', 'DepositFractionalDigits' => 2, 'VolumeFractionalDigits' => 2],
        ['Id' => 3, 'Name' => 'USD', 'DepositFractionalDigits' => 2, 'VolumeFractionalDigits' => 0],
    ],
    'Search' => [['Ticket' => 1, 'Profit' => 10], ['Ticket' => 2, 'Profit' => -5]],
    'Echo' => [
        'Params' => $body['params'],
        'Authorization' => $_SERVER['HTTP_AUTHORIZATION'] ?? '',
        'FloatMode' => $_SERVER['HTTP_X_FLOATMODE'] ?? '',
    ],
];

echo json_encode(['jsonrpc' => '2.0', 'id' => $body['id'], 'result' => $results[$method] ?? null]);
