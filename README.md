# Broker API client for PHP

## Contents

- [Getting started](#getting-started)
  - [Installation](#installation)
  - [Authorization](#authorization)
  - [Calling methods](#calling-methods)
  - [Errors](#errors)
  - [Float mode](#float-mode)
- [Conversion helpers](#conversion-helpers)
  - [Symbols and currencies](#symbols-and-currencies)
  - [Prices, volumes and amounts](#prices-volumes-and-amounts)
- [Search](#search)
  - [Query builder](#query-builder)
  - [Conditions](#conditions)
  - [Sorting and paging](#sorting-and-paging)
  - [Expressions](#expressions)
  - [Result](#result)
- [Constants](#constants)

# Getting started

The library is a thin JSON-RPC 2.0 client for the Broker API. Methods, their parameters and results are described in the API documentation in the admin panel: **Broker → API → Documentation**. Any of them is called with `call()`.

Requires PHP 8.1 or newer with the `curl` and `json` extensions.

## Installation

```bash
composer require broker-api/broker-api
```

Without Composer, include the library file:

```php
require_once 'path/to/lib/BrokerApi.php';
```

## Authorization

Create an API token in the admin panel (**Broker → API**) and pass it as `token`. A manager JWT can be passed as `jwt` instead.

```php
// config.php
return [
    'url' => 'https://api.example.com/json-rpc',
    'token' => 'your-api-token',
];
```

```php
$config = require __DIR__ . '/config.php';
$api = new BrokerApi($config);
```

Config options:

| Option | Description | Default |
| --- | --- | --- |
| token | API token, sent as `Authorization: Bearer` | |
| jwt | Manager JWT, sent as `Authorization: JWT` | |
| url | Full API URL, including the path | |
| floatMode | Prices, volumes and amounts as floats | `false` |
| timeout | Request timeout in ms | `30000` |

`url` is the complete request address: scheme, host and path, as it was issued to you. The path differs between installations. `url` and either `token` or `jwt` are required. One instance can be reused for all requests. SSL certificates are verified.

## Calling methods

`call($method, $params)` sends a request and returns the method result as an associative array.

```php
$client = $api->call('ClientGet', ['Id' => 123]);

$accounts = $api->call('TradingAccountsGet', ['Id' => $client['Id']]);
```

More examples are in the `examples` directory of the repository: `php examples/get_client.php`.

## Errors

API and network errors are thrown as `BrokerApi_Exception`. `getMessage()` and `getKey()` return the error key from the API, for example `ClientNotFound`.

```php
try {
    $api->call('ClientGet', ['Id' => 123]);
} catch (BrokerApi_Exception $e) {
    echo $e->getKey(), $e->getDescription();
    print_r($e->getArgs());
}
```

| Method | Description |
| --- | --- |
| getKey() | API key, HTTP status text (`InvalidToken`, `SessionExpired`), or a client key (`InvalidConfig`, `InvalidResponse`, `SymbolNotFound`, `CurrencyNotFound`, `Timeout`, `NetworkError`) |
| getDescription() | Human readable message, if any |
| getArgs() | Error arguments from the API |
| getCode() | JSON-RPC error code or HTTP status |

## Float mode

By default prices, volumes and amounts are integers. With `'floatMode' => true` the API accepts and returns them as floats, and the conversion helpers are not needed.

```php
$api = new BrokerApi($config + ['floatMode' => true]);
```

# Conversion helpers

## Symbols and currencies

Symbols and currencies are loaded on first use and kept in memory of the instance. Create a new instance to reload them.

```php
$symbols = $api->getSymbols();
$eurusd = $api->getSymbol('EURUSD'); // by Name or Id
$usd = $api->getCurrency('USD');
```

## Prices, volumes and amounts

Without float mode, convert values with these helpers. Symbol and currency are passed by Name or Id.

| Method | Description |
| --- | --- |
| priceToInt($symbol, $price) | Price to integer |
| priceFromInt($symbol, $price) | Price to float |
| volumeToInt($symbol, $volume) | Volume to integer |
| volumeFromInt($symbol, $volume) | Volume to float |
| depositToInt($currency, $amount) | Amount to integer |
| depositFromInt($currency, $amount) | Amount to float |

Volume is in the margin currency of the symbol: `1000` for EURUSD is 1000 EUR. `AdminOpenOrder` returns an array of tickets of the opened orders.

```php
$api->call('BalanceAdd', [
    'TradingAccountId' => 123,
    'Amount' => $api->depositToInt('USD', 100),
    'Comment' => 'Deposit',
]);

$tickets = $api->call('AdminOpenOrder', [
    'TradingAccountId' => 123,
    'SymbolId' => $api->getSymbol('EURUSD')['Id'],
    'TradeCmd' => BrokerApi::TradeCmd['BUY_LIMIT'],
    'Volume' => $api->volumeToInt('EURUSD', 1000),
    'Price' => $api->priceToInt('EURUSD', 1.05),
]);
```

# Search

## Query builder

The `Search` API method works like SQL. The builder assembles its params.

```php
$result = $api
    ->search('Ticket', 'OpenTime', 'Volume', ['Profit', 'OrderProfit'])
    ->from(BrokerApi::SearchContext['Orders'])
    ->where('TradingAccountId', '=', 123)
    ->andWhere('CloseTime', '>', 0)
    ->orderBy('Ticket', 'DESC')
    ->limit(10)
    ->execute();

$orders = $result->asArray();
```

`search(...$columns)` takes the columns to return. A column alias is set with an array: `['Profit', 'OrderProfit']`.

`from($context)` sets the context: `Clients`, `TradingAccounts`, `Orders`, `BinaryOptions`, `Leads`.

`compile()` returns the params without sending a request. It can be passed to `call('Search', $params)`.

## Conditions

| Method | Description |
| --- | --- |
| where($column, $op, $value) | Same as andWhere |
| andWhere($column, $op, $value) | AND condition |
| orWhere($column, $op, $value) | OR condition |
| whereOpen() / andWhereOpen() | Opens an AND group `(` |
| orWhereOpen() | Opens an OR group `(` |
| whereClose() | Closes a group `)` |

Operators: `=`, `==`, `!=`, `<>`, `>`, `>=`, `<`, `<=`, `IN`, `NOT IN`, `LIKE`, `NOT LIKE`, `REGEXP`, `NOT REGEXP`. For `IN` a single value is wrapped in an array.

AND binds stronger than OR, like in SQL:

```php
// A = 1 AND (B = 2 OR C = 3)
$api->search('Id')
    ->from('Clients')
    ->where('A', '=', 1)
    ->andWhereOpen()
    ->where('B', '=', 2)
    ->orWhere('C', '=', 3)
    ->whereClose();
```

Fields of related tables are addressed with a dot: `TradingAccounts.client_id`.

## Sorting and paging

| Method | Description |
| --- | --- |
| orderBy($column, $direction) | Sort, `ASC` by default. Repeated calls add levels, up to 3 |
| groupBy($column) | Group by a column |
| limit($number) | Number of rows |
| offset($number) | Rows to skip |
| floatMode($value) | Float mode for this query only |

## Expressions

`BrokerApi::expr()` turns a string into an expression for a column. An expression always needs an alias.

```php
$result = $api
    ->search(
        ['TradingAccountId', 'Account'],
        [BrokerApi::expr('SUM(Profit + Commission + Swap)'), 'Total'],
        [BrokerApi::expr('COUNT(*)'), 'Orders']
    )
    ->from('Orders')
    ->where('CloseTime', '>', 0)
    ->groupBy('TradingAccountId')
    ->execute();
```

## Result

`execute()` returns `BrokerApi_SearchResult`:

| Method | Description |
| --- | --- |
| asArray() | All rows |
| asArray($column) | Values of one column |
| asMap($key) | Rows keyed by a column |
| asMap($key, $column) | Column values keyed by a column |
| first() | First row or `null` |
| get($column, $default) | Column of the first row |

# Constants

`BrokerApi::TradeCmd`:

| Name | Value |
| --- | --- |
| BUY | 0 |
| SELL | 1 |
| BUY_LIMIT | 2 |
| SELL_LIMIT | 3 |
| BUY_STOP | 4 |
| SELL_STOP | 5 |
| BALANCE | 6 |
| BONUS | 7 |
| CREDIT | 8 |

`BrokerApi::TradingAccountType`:

| Name | Value |
| --- | --- |
| TEST | 0 |
| REAL | 1 |
| DEMO | 2 |
| TIS | 3 |
| INVEST | 4 |
| CONTEST | 5 |

`BrokerApi::SessionType`, for `PasswordSet` and `PasswordCheck`:

| Name | Value |
| --- | --- |
| TRADER | 0 |
| WITHDRAW | 4 |
| INVESTOR | 5 |

`GetJWT` takes `TRADER` and `INVESTOR`.

`BrokerApi::SearchContext`: `Clients`, `TradingAccounts`, `Orders`, `BinaryOptions`, `Leads`.

