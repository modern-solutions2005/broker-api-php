# Клиент Broker API для PHP

## Оглавление

- [Начало работы](#начало-работы)
  - [Установка](#установка)
  - [Авторизация](#авторизация)
  - [Вызов методов](#вызов-методов)
  - [Ошибки](#ошибки)
  - [Float mode](#float-mode)
- [Хелперы конвертации](#хелперы-конвертации)
  - [Символы и валюты](#символы-и-валюты)
  - [Цены, объёмы и суммы](#цены-объёмы-и-суммы)
- [Поиск](#поиск)
  - [Построитель запросов](#построитель-запросов)
  - [Условия](#условия)
  - [Сортировка и страницы](#сортировка-и-страницы)
  - [Выражения](#выражения)
  - [Результат](#результат)
- [Константы](#константы)

# Начало работы

Библиотека — тонкий JSON-RPC 2.0 клиент для Broker API. Методы, их параметры и ответы описаны в документации API в админке: **Брокер → API → Документация**. Любой из них вызывается через `call()`.

Нужен PHP 8.1 или новее с расширениями `curl` и `json`.

## Установка

```bash
composer require broker-api/broker-api
```

Без Composer подключите файл библиотеки:

```php
require_once 'path/to/lib/BrokerApi.php';
```

## Авторизация

Создайте API-токен в админке (**Брокер → API**) и передайте его в `token`. Вместо токена можно передать JWT менеджера в `jwt`.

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

Параметры конфига:

| Параметр | Описание | По умолчанию |
| --- | --- | --- |
| token | API-токен, уходит как `Authorization: Bearer` | |
| jwt | JWT менеджера, уходит как `Authorization: JWT` | |
| url | Полный URL API, включая путь | |
| floatMode | Цены, объёмы и суммы дробными числами | `false` |
| timeout | Таймаут запроса в мс | `30000` |

`url` — полный адрес запроса: схема, хост и путь, в том виде, в котором его выдали. Путь у разных установок отличается. Обязательны `url` и `token` или `jwt`. Один экземпляр можно использовать для всех запросов. SSL-сертификаты проверяются.

## Вызов методов

`call($method, $params)` отправляет запрос и возвращает результат метода ассоциативным массивом.

```php
$client = $api->call('ClientGet', ['Id' => 123]);

$accounts = $api->call('TradingAccountsGet', ['Id' => $client['Id']]);
```

Больше примеров — в папке `examples` репозитория: `php examples/get_client.php`.

## Ошибки

Ошибки API и сети бросаются как `BrokerApi_Exception`. `getMessage()` и `getKey()` возвращают ключ ошибки из API, например `ClientNotFound`.

```php
try {
    $api->call('ClientGet', ['Id' => 123]);
} catch (BrokerApi_Exception $e) {
    echo $e->getKey(), $e->getDescription();
    print_r($e->getArgs());
}
```

| Метод | Описание |
| --- | --- |
| getKey() | Ключ API, текст HTTP-статуса (`InvalidToken`, `SessionExpired`) или ключ клиента (`InvalidConfig`, `InvalidResponse`, `SymbolNotFound`, `CurrencyNotFound`, `Timeout`, `NetworkError`) |
| getDescription() | Текст ошибки, если есть |
| getArgs() | Аргументы ошибки из API |
| getCode() | Код ошибки JSON-RPC или HTTP-статус |

## Float mode

По умолчанию цены, объёмы и суммы — целые числа. С `'floatMode' => true` API принимает и отдаёт их дробными, и хелперы конвертации не нужны.

```php
$api = new BrokerApi($config + ['floatMode' => true]);
```

# Хелперы конвертации

## Символы и валюты

Символы и валюты загружаются при первом обращении и хранятся в памяти экземпляра. Чтобы перечитать их, создайте новый экземпляр.

```php
$symbols = $api->getSymbols();
$eurusd = $api->getSymbol('EURUSD'); // по Name или Id
$usd = $api->getCurrency('USD');
```

## Цены, объёмы и суммы

Без float mode значения переводятся этими хелперами. Символ и валюта передаются по Name или Id.

| Метод | Описание |
| --- | --- |
| priceToInt($symbol, $price) | Цена в целое |
| priceFromInt($symbol, $price) | Цена в дробное |
| volumeToInt($symbol, $volume) | Объём в целое |
| volumeFromInt($symbol, $volume) | Объём в дробное |
| depositToInt($currency, $amount) | Сумма в целое |
| depositFromInt($currency, $amount) | Сумма в дробное |

Объём задаётся в валюте маржи символа: `1000` для EURUSD — это 1000 EUR. `AdminOpenOrder` возвращает массив тикетов открытых ордеров.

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

# Поиск

## Построитель запросов

Метод API `Search` работает как SQL. Построитель собирает его параметры.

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

`search(...$columns)` принимает поля, которые нужно вернуть. Псевдоним поля задаётся массивом: `['Profit', 'OrderProfit']`.

`from($context)` задаёт контекст: `Clients`, `TradingAccounts`, `Orders`, `BinaryOptions`, `Leads`.

`compile()` возвращает параметры без запроса. Их можно передать в `call('Search', $params)`.

## Условия

| Метод | Описание |
| --- | --- |
| where($column, $op, $value) | То же, что andWhere |
| andWhere($column, $op, $value) | Условие через AND |
| orWhere($column, $op, $value) | Условие через OR |
| whereOpen() / andWhereOpen() | Открывает группу `(` через AND |
| orWhereOpen() | Открывает группу `(` через OR |
| whereClose() | Закрывает группу `)` |

Операторы: `=`, `==`, `!=`, `<>`, `>`, `>=`, `<`, `<=`, `IN`, `NOT IN`, `LIKE`, `NOT LIKE`, `REGEXP`, `NOT REGEXP`. Для `IN` одиночное значение оборачивается в массив.

AND связывает сильнее OR, как в SQL:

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

Поля связанных таблиц указываются через точку: `TradingAccounts.client_id`.

## Сортировка и страницы

| Метод | Описание |
| --- | --- |
| orderBy($column, $direction) | Сортировка, по умолчанию `ASC`. Повторные вызовы добавляют уровни, до 3 |
| groupBy($column) | Группировка по полю |
| limit($number) | Количество строк |
| offset($number) | Сколько строк пропустить |
| floatMode($value) | Float mode только для этого запроса |

## Выражения

`BrokerApi::expr()` превращает строку в выражение для поля. Выражению всегда нужен псевдоним.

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

## Результат

`execute()` возвращает `BrokerApi_SearchResult`:

| Метод | Описание |
| --- | --- |
| asArray() | Все строки |
| asArray($column) | Значения одного поля |
| asMap($key) | Строки с ключом по полю |
| asMap($key, $column) | Значения поля с ключом по полю |
| first() | Первая строка или `null` |
| get($column, $default) | Поле первой строки |

# Константы

`BrokerApi::TradeCmd`:

| Имя | Значение |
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

| Имя | Значение |
| --- | --- |
| TEST | 0 |
| REAL | 1 |
| DEMO | 2 |
| TIS | 3 |
| INVEST | 4 |
| CONTEST | 5 |

`BrokerApi::SessionType`, для `PasswordSet` и `PasswordCheck`:

| Имя | Значение |
| --- | --- |
| TRADER | 0 |
| WITHDRAW | 4 |
| INVESTOR | 5 |

`GetJWT` принимает `TRADER` и `INVESTOR`.

`BrokerApi::SearchContext`: `Clients`, `TradingAccounts`, `Orders`, `BinaryOptions`, `Leads`.

