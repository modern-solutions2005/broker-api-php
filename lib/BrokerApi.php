<?php

declare(strict_types=1);

require_once __DIR__ . '/BrokerApi/Exception.php';
require_once __DIR__ . '/BrokerApi/Search.php';
require_once __DIR__ . '/BrokerApi/SearchResult.php';

/**
 * JSON-RPC 2.0 client for the Broker API.
 * One instance is reused for all requests.
 *
 * @example
 * $api = new BrokerApi($config);
 * $client = $api->call('ClientGet', ['Id' => 123]);
 */
class BrokerApi
{
    public const VERSION = '3.0.0';

    public const TradeCmd = [
        'BUY' => 0,
        'SELL' => 1,
        'BUY_LIMIT' => 2,
        'SELL_LIMIT' => 3,
        'BUY_STOP' => 4,
        'SELL_STOP' => 5,
        'BALANCE' => 6,
        'BONUS' => 7,
        'CREDIT' => 8,
    ];

    public const TradingAccountType = [
        'TEST' => 0,
        'REAL' => 1,
        'DEMO' => 2,
        'TIS' => 3,
        'INVEST' => 4,
        'CONTEST' => 5,
    ];

    public const SessionType = [
        'TRADER' => 0,
        'WITHDRAW' => 4,
        'INVESTOR' => 5,
    ];

    public const SearchContext = [
        'Clients' => 'Clients',
        'TradingAccounts' => 'TradingAccounts',
        'Orders' => 'Orders',
        'BinaryOptions' => 'BinaryOptions',
        'Leads' => 'Leads',
    ];

    private array $config;
    private int $requestId = 0;
    private ?array $symbols = null;
    private ?array $currencies = null;

    /**
     * @param array{token?: string, jwt?: string, url: string, floatMode?: bool, timeout?: int} $config
     *        `url` is the full API URL, including the path.
     *        `token` is an API token sent as `Authorization: Bearer`.
     *        `jwt` is a manager JWT sent as `Authorization: JWT`.
     *        `floatMode` returns prices, volumes and amounts as floats, default false.
     *        `timeout` is the request timeout in ms, default 30000.
     * @throws BrokerApi_Exception InvalidConfig when `url` is missing or is not a full URL,
     *                             or neither token nor jwt is set.
     *                             CurlRequired when the cURL extension is missing.
     *
     * @example
     * $api = new BrokerApi($config + ['floatMode' => true]);
     */
    public function __construct(array $config)
    {
        if (
            !isset($config['url'])
            || !is_string($config['url'])
            || trim($config['url']) === ''
        ) {
            throw new BrokerApi_Exception('InvalidConfig', 'url is required');
        }

        $url = trim($config['url']);
        $parts = parse_url($url);
        $scheme = strtolower(is_array($parts) ? ($parts['scheme'] ?? '') : '');
        $host = is_array($parts) ? ($parts['host'] ?? '') : '';
        $path = is_array($parts) ? ($parts['path'] ?? '') : '';

        if (
            !in_array($scheme, ['http', 'https'], true)
            || $host === ''
            || $path === ''
            || $path === '/'
        ) {
            throw new BrokerApi_Exception(
                'InvalidConfig',
                'url must be a full URL, including the path'
            );
        }

        if (empty($config['token']) && empty($config['jwt'])) {
            throw new BrokerApi_Exception('InvalidConfig', 'token or jwt is required');
        }

        $timeout = $config['timeout'] ?? 30000;

        if (!is_int($timeout) || $timeout <= 0) {
            throw new BrokerApi_Exception('InvalidConfig', 'timeout must be a positive number');
        }

        if (!extension_loaded('curl')) {
            throw new BrokerApi_Exception('CurlRequired', 'cURL extension must be installed');
        }

        $config['url'] = $url;
        $config['timeout'] = $timeout;
        $this->config = $config + [
            'floatMode' => false,
        ];
    }

    /**
     * Calls an API method and returns its result.
     * Method names, parameters and results are described in the API documentation.
     *
     * @param string $method Method name, for example `ClientGet`.
     * @param array<string, mixed> $params Method parameters.
     * @return mixed Method result.
     * @throws BrokerApi_Exception On a network error, an HTTP error or an API error.
     *                             The key is the API error key, for example `ClientNotFound`.
     *
     * @example
     * $client = $api->call('ClientGet', ['Id' => 123]);
     *
     * $accounts = $api->call('TradingAccountsGet', ['Id' => $client['Id']]);
     */
    public function call(string $method, array $params = []): mixed
    {
        $headers = [
            'Content-Type: application/json',
            'Authorization: ' . (!empty($this->config['token'])
                ? 'Bearer ' . $this->config['token']
                : 'JWT ' . $this->config['jwt']),
        ];

        if ($this->config['floatMode']) {
            $headers[] = 'X-FloatMode: true';
        }

        $id = $this->requestId + 1;

        try {
            $payload = json_encode([
                'jsonrpc' => '2.0',
                'id' => $id,
                'method' => $method,
                'params' => $params ?: new stdClass(),
            ], JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new BrokerApi_Exception('InvalidConfig', $e->getMessage());
        }

        $this->requestId = $id;

        $statusText = '';
        $curl = curl_init();

        curl_setopt_array($curl, [
            CURLOPT_URL => $this->config['url'],
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_USERAGENT => 'BrokerApi-PHP/' . self::VERSION,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_CONNECTTIMEOUT_MS => min(10000, $this->config['timeout']),
            CURLOPT_TIMEOUT_MS => $this->config['timeout'],
            CURLOPT_HEADERFUNCTION => function (CurlHandle $curl, string $header) use (&$statusText) {
                if (preg_match('#^HTTP/\S+\s+\d+\s*(.*)$#', trim($header), $match)) {
                    $statusText = $match[1];
                }
                return strlen($header);
            },
        ]);

        $response = curl_exec($curl);
        $status = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $curlError = curl_error($curl);

        if ($response === false) {
            $key = curl_errno($curl) === CURLE_OPERATION_TIMEDOUT ? 'Timeout' : 'NetworkError';
            throw new BrokerApi_Exception($key, $curlError);
        }

        if ($status !== 200) {
            throw new BrokerApi_Exception(
                $statusText ?: 'HttpError',
                (string)$response,
                [],
                $status
            );
        }

        $body = json_decode($response, true);

        if (!is_array($body) || array_is_list($body)) {
            throw new BrokerApi_Exception(
                'InvalidResponse',
                $body === null ? json_last_error_msg() : 'JSON-RPC response must be an object'
            );
        }

        if (!empty($body['error'])) {
            $error = is_array($body['error']) ? $body['error'] : [];
            $details = is_array($error['error'] ?? null) ? $error['error'] : [];
            $key = $details['Key']
                ?? (is_string($error['error'] ?? null) ? $error['error'] : null)
                ?? ($error['message'] ?? null)
                ?? 'UnknownError';
            $description = $details['Message'] ?? $error['message'] ?? '';

            throw new BrokerApi_Exception(
                is_string($key) ? $key : 'UnknownError',
                is_string($description) ? $description : '',
                is_array($details['Args'] ?? null) ? $details['Args'] : [],
                (int)($error['code'] ?? 0)
            );
        }

        if (!array_key_exists('result', $body)) {
            throw new BrokerApi_Exception('InvalidResponse', 'JSON-RPC response has no result');
        }

        return $body['result'];
    }

    /**
     * Starts a search query.
     * A column is a field name. `[expr, alias]` names the result.
     *
     * @param string|array ...$columns Columns to return.
     *
     * @example
     * $result = $api->search('Ticket', [BrokerApi::expr('Profit + Swap'), 'Total'])
     *     ->from(BrokerApi::SearchContext['Orders'])
     *     ->where('CloseTime', '>', 0)
     *     ->orderBy('Ticket', 'DESC')
     *     ->limit(10)
     *     ->execute();
     */
    public function search(string|array ...$columns): BrokerApi_Search
    {
        return new BrokerApi_Search($this, $columns);
    }

    /**
     * Parses a select expression such as `Profit + Swap` or `COUNT(*)`.
     * Pass the result as the first element of a `[expr, alias]` column.
     *
     * @return array Expression in the form accepted by the Search method.
     *
     * @example
     * $api->search([BrokerApi::expr('Profit + Commission + Swap'), 'TotalProfit']);
     */
    public static function expr(string $string): array
    {
        return BrokerApi_Search::expr($string);
    }

    /**
     * Returns all symbols. The list is loaded once per instance.
     *
     * @example
     * $symbols = $api->getSymbols();
     */
    public function getSymbols(): array
    {
        return $this->symbols ??= $this->loadList('SymbolsGet');
    }

    /**
     * Finds a symbol by id or name.
     *
     * @param int|string $symbol Symbol id, or name such as `EURUSD`.
     * @return array|null `null` when the symbol does not exist.
     *
     * @example
     * $byName = $api->getSymbol('EURUSD');
     * $byId = $api->getSymbol($byName['Id']);
     */
    public function getSymbol(int|string $symbol): ?array
    {
        return self::findBy($this->getSymbols(), $symbol);
    }

    /**
     * Returns all currencies. The list is loaded once per instance.
     *
     * @example
     * $currencies = $api->getCurrencies();
     */
    public function getCurrencies(): array
    {
        return $this->currencies ??= $this->loadList('CurrenciesGet');
    }

    /**
     * Finds a currency by id or name.
     *
     * @param int|string $currency Currency id, or name such as `USD`.
     * @return array|null `null` when the currency does not exist.
     *
     * @example
     * $usd = $api->getCurrency('USD');
     * $same = $api->getCurrency($usd['Id']);
     */
    public function getCurrency(int|string $currency): ?array
    {
        return self::findBy($this->getCurrencies(), $currency);
    }

    /**
     * Converts a price to the integer used by the API.
     * Digits come from the symbol's `FractionalDigits`.
     *
     * @param int|string $symbol Symbol id or name.
     * @throws BrokerApi_Exception SymbolNotFound.
     *
     * @example
     * $price = $api->priceToInt('EURUSD', 1.05);
     */
    public function priceToInt(int|string $symbol, float $price): int
    {
        return self::toInt($price, $this->digits($this->requireSymbol($symbol)['FractionalDigits'] ?? null));
    }

    /**
     * Converts an API price integer back to a float.
     *
     * @param int|string $symbol Symbol id or name.
     * @throws BrokerApi_Exception SymbolNotFound.
     *
     * @example
     * $price = $api->priceFromInt('EURUSD', 105000);
     */
    public function priceFromInt(int|string $symbol, int $price): float
    {
        return self::toFloat(
            $price,
            $this->digits($this->requireSymbol($symbol)['FractionalDigits'] ?? null)
        );
    }

    /**
     * Converts a volume to the integer used by the API.
     * The volume is in the margin currency of the symbol:
     * `1000` for EURUSD is 1000 EUR.
     *
     * @param int|string $symbol Symbol id or name.
     * @throws BrokerApi_Exception SymbolNotFound or CurrencyNotFound.
     *
     * @example
     * $volume = $api->volumeToInt('EURUSD', 1000);
     */
    public function volumeToInt(int|string $symbol, float $volume): int
    {
        return self::toInt($volume, $this->volumeDigits($symbol));
    }

    /**
     * Converts an API volume integer back to a float.
     *
     * @param int|string $symbol Symbol id or name.
     * @throws BrokerApi_Exception SymbolNotFound or CurrencyNotFound.
     *
     * @example
     * $volume = $api->volumeFromInt('EURUSD', 100000);
     */
    public function volumeFromInt(int|string $symbol, int $volume): float
    {
        return self::toFloat($volume, $this->volumeDigits($symbol));
    }

    /**
     * Converts an amount to the integer used by the API.
     * Digits come from the currency's `DepositFractionalDigits`.
     *
     * @param int|string $currency Currency id or name.
     * @throws BrokerApi_Exception CurrencyNotFound.
     *
     * @example
     * $amount = $api->depositToInt('USD', 100);
     */
    public function depositToInt(int|string $currency, float $amount): int
    {
        return self::toInt(
            $amount,
            $this->digits($this->requireCurrency($currency)['DepositFractionalDigits'] ?? null)
        );
    }

    /**
     * Converts an API amount integer back to a float.
     *
     * @param int|string $currency Currency id or name.
     * @throws BrokerApi_Exception CurrencyNotFound.
     *
     * @example
     * $amount = $api->depositFromInt('USD', 10000);
     */
    public function depositFromInt(int|string $currency, int $amount): float
    {
        return self::toFloat(
            $amount,
            $this->digits($this->requireCurrency($currency)['DepositFractionalDigits'] ?? null)
        );
    }

    /**
     * Rounds a float to an integer with the given number of fractional digits.
     *
     * @example
     * BrokerApi::toInt(1.05, 5); // 105000
     */
    public static function toInt(float $number, int $digits): int
    {
        return (int)round((float)($number . 'e' . $digits));
    }

    /**
     * Restores a float from an integer with the given number of fractional digits.
     *
     * @example
     * BrokerApi::toFloat(105000, 5); // 1.05
     */
    public static function toFloat(int $number, int $digits): float
    {
        return (float)($number . 'e-' . $digits);
    }

    /**
     * Symbol by id or name.
     *
     * @throws BrokerApi_Exception SymbolNotFound.
     */
    private function requireSymbol(int|string $symbol): array
    {
        return $this->getSymbol($symbol)
            ?? throw new BrokerApi_Exception('SymbolNotFound', '', ['symbol' => $symbol]);
    }

    /**
     * Currency by id or name.
     *
     * @throws BrokerApi_Exception CurrencyNotFound.
     */
    private function requireCurrency(int|string $currency): array
    {
        return $this->getCurrency($currency)
            ?? throw new BrokerApi_Exception('CurrencyNotFound', '', ['currency' => $currency]);
    }

    /**
     * Fractional digits of the symbol's margin currency volume.
     */
    private function volumeDigits(int|string $symbol): int
    {
        $marginCurrencyId = $this->requireSymbol($symbol)['MarginCurrencyId'] ?? null;

        if (!is_int($marginCurrencyId) && !is_string($marginCurrencyId)) {
            throw new BrokerApi_Exception('InvalidResponse', 'MarginCurrencyId is missing');
        }

        return $this->digits(
            $this->requireCurrency($marginCurrencyId)['VolumeFractionalDigits'] ?? null
        );
    }

    /**
     * Loads a dictionary once. A failed call is not cached.
     */
    private function loadList(string $method): array
    {
        $rows = $this->call($method);

        if (!is_array($rows) || !array_is_list($rows)) {
            throw new BrokerApi_Exception('InvalidResponse', $method . ' result must be an array');
        }

        return $rows;
    }

    /**
     * Fractional digits taken from a symbol or a currency.
     */
    private function digits(mixed $value): int
    {
        if (!is_int($value)) {
            throw new BrokerApi_Exception('InvalidResponse', 'Fractional digits are missing');
        }

        return $value;
    }

    /**
     * Finds an item by Id when value is an integer, otherwise by Name.
     */
    private static function findBy(array $items, int|string $value): ?array
    {
        $key = is_int($value) ? 'Id' : 'Name';

        foreach ($items as $item) {
            if ($item[$key] === $value) {
                return $item;
            }
        }

        return null;
    }
}
