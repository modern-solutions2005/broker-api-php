<?php

require_once __DIR__ . '/../lib/BrokerApi.php';

$failed = 0;

function check(string $name, callable $test): void
{
    global $failed;

    try {
        $test();
        echo "ok - $name\n";
    } catch (Throwable $e) {
        $failed++;
        echo "not ok - $name: {$e->getMessage()}\n";
    }
}

function same(mixed $expected, mixed $actual): void
{
    if ($expected !== $actual) {
        throw new RuntimeException(
            'expected ' . json_encode($expected) . ', got ' . json_encode($actual)
        );
    }
}

function throwsKey(string $key, callable $fn): BrokerApi_Exception
{
    try {
        $fn();
    } catch (BrokerApi_Exception $e) {
        same($key, $e->getKey());
        return $e;
    }
    throw new RuntimeException("expected $key");
}

$port = 18000 + random_int(0, 999);
$server = proc_open(
    [PHP_BINARY, '-S', "127.0.0.1:$port", __DIR__ . '/server.php'],
    [['pipe', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']],
    $pipes
);
usleep(300000);

$url = "http://127.0.0.1:$port/v2";
$api = new BrokerApi(['url' => $url, 'token' => 'abc']);

check('requires url and token or jwt', function () {
    throwsKey('InvalidConfig', fn() => new BrokerApi([]));
    throwsKey('InvalidConfig', fn() => new BrokerApi(['token' => 'abc']));
    same(
        'url must be a full URL, including the path',
        throwsKey('InvalidConfig', fn() => new BrokerApi([
            'url' => 'https://api.example.com',
            'token' => 'abc',
        ]))->getDescription()
    );
    same(
        'url must be a full URL, including the path',
        throwsKey('InvalidConfig', fn() => new BrokerApi([
            'url' => 'api.example.com/json-rpc',
            'token' => 'abc',
        ]))->getDescription()
    );
    same(
        'token or jwt is required',
        throwsKey('InvalidConfig', fn() => new BrokerApi(['url' => 'https://api.example.com/v2']))->getDescription()
    );
    new BrokerApi(['url' => 'HTTPS://api.example.com/v2', 'token' => 'abc']);
    same(
        'timeout must be a positive number',
        throwsKey('InvalidConfig', fn() => new BrokerApi([
            'url' => 'https://api.example.com/v2',
            'token' => 'abc',
            'timeout' => 0,
        ]))->getDescription()
    );
    throwsKey('InvalidConfig', fn() => new BrokerApi(['broker' => 1, 'password' => 'secret']));
});

check('sends auth headers and params', function () use ($url) {
    $api = new BrokerApi(['url' => $url, 'token' => 'abc', 'floatMode' => true]);
    same(
        ['Params' => ['Id' => 7], 'Authorization' => 'Bearer abc', 'FloatMode' => 'true'],
        $api->call('Echo', ['Id' => 7])
    );

    $jwt = new BrokerApi(['url' => $url, 'jwt' => 'xyz']);
    same('JWT xyz', $jwt->call('Echo')['Authorization']);
    same([], $jwt->call('Echo')['Params']);
});

check('throws API errors by key', function () use ($api) {
    $e = throwsKey('ClientNotFound', fn() => $api->call('Missing'));
    same('ClientNotFound', $e->getMessage());
    same('Client not found', $e->getDescription());
    same(['Id' => 1], $e->getArgs());
    same(-32001, $e->getCode());
});

check('throws HTTP errors with status text', function () use ($api) {
    $e = throwsKey('InvalidToken', fn() => $api->call('Unauthorized'));
    same(401, $e->getCode());
});

check('converts prices, volumes and amounts', function () use ($api) {
    same(112345, $api->priceToInt('EURUSD', 1.12345));
    same(1.12345, $api->priceFromInt(1, 112345));
    same(1, $api->volumeToInt('EURUSD', 0.01));
    same(0.01, $api->volumeFromInt('EURUSD', 1));
    same(10015, $api->depositToInt('USD', 100.15));
    same(101, BrokerApi::toInt(1.005, 2));
    same(100.15, $api->depositFromInt(3, 10015));
    throwsKey('SymbolNotFound', fn() => $api->priceToInt('GBPUSD', 1));
});

check('compiles select, sort, limit and offset', function () use ($api) {
    same([
        'Context' => 'Orders',
        'Select' => ['Ticket', ['Expr' => 'Profit', 'As' => 'P'], ['Expr' => ['Profit', '+', 'Swap'], 'As' => 'Total']],
        'Where' => ['TradingAccountId', '=', 1],
        'SortBy' => 'Ticket',
        'SortDir' => 'DESC',
        'Limit' => 10,
        'Offset' => 5,
    ], $api->search('Ticket', ['Profit', 'P'], [BrokerApi::expr('Profit + Swap'), 'Total'])
        ->from('Orders')
        ->where('TradingAccountId', '=', 1)
        ->orderBy('Ticket', 'desc')
        ->limit(10)
        ->offset(5)
        ->compile());
});

check('groups AND chains when mixed with OR', function () use ($api) {
    $where = $api->search('Id')->from('Clients')
        ->where('A', '=', 1)
        ->andWhere('B', 'in', 2)
        ->orWhere('C', '=', 3)
        ->compile()['Where'];
    same([['A', '=', 1, 'AND', 'B', 'IN', [2]], 'OR', 'C', '=', 3], $where);
});

check('nests explicit groups', function () use ($api) {
    $where = $api->search('Id')->from('Clients')
        ->where('A', '=', 1)
        ->andWhereOpen()
        ->where('B', '=', 2)
        ->orWhere('C', '=', 3)
        ->whereClose()
        ->andWhere('D', '=', 4)
        ->compile()['Where'];
    same(['A', '=', 1, 'AND', ['B', '=', 2, 'OR', 'C', '=', 3], 'AND', 'D', '=', 4], $where);
});

check('uses multi-level Sort', function () use ($api) {
    $query = $api->search('Id')->from('Clients')->orderBy('Name')->orderBy('Id', 'DESC')->compile();
    same([['By' => 'Name', 'Dir' => 'ASC'], ['By' => 'Id', 'Dir' => 'DESC']], $query['Sort']);
});

check('keeps a two-element expression and limits sort', function () use ($api) {
    $select = $api->search(BrokerApi::expr('COUNT(*)'))->from('Orders')->compile()['Select'];
    same([['COUNT', ['*']]], $select);

    try {
        $api->search('Id')->from('Clients')->orderBy('A')->orderBy('B')->orderBy('C')->orderBy('D');
        throw new RuntimeException('expected sort limit');
    } catch (LogicException $e) {
        same(true, str_contains($e->getMessage(), '3 levels'));
    }

    try {
        $api->search('Id')->from('Clients')->orderBy('Id', 'UP');
        throw new RuntimeException('expected sort direction');
    } catch (LogicException $e) {
        same(true, str_contains($e->getMessage(), 'ASC'));
    }
});

check('parses function expressions', function () {
    same(['COUNT', ['*']], BrokerApi::expr('COUNT(*)'));
    same(['SUM', ['Profit', '+', 'Swap']], BrokerApi::expr('SUM(Profit + Swap)'));
    same(['TradingAccounts.Leverage', '*', '2'], BrokerApi::expr('TradingAccounts.Leverage * 2'));
});

check('executes search and wraps rows', function () use ($api) {
    $result = $api->search('Ticket', 'Profit')
        ->from(BrokerApi::SearchContext['Orders'])
        ->where('Ticket', '>', 0)
        ->execute();
    same([1, 2], $result->asArray('Ticket'));
    same([1 => 10, 2 => -5], $result->asMap('Ticket', 'Profit'));
    same(['Ticket' => 1, 'Profit' => 10], $result->first());
    same(10, $result->get('Profit'));
    same('x', $result->get('Missing', 'x'));
});

proc_terminate($server);

exit($failed ? 1 : 0);
