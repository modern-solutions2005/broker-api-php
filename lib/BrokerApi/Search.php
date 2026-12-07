<?php

declare(strict_types=1);

/**
 * Query builder for the Search API method.
 * Created by BrokerApi::search(); every method returns the same query.
 *
 * Mixed AND and OR are grouped like SQL: AND binds tighter than OR.
 * The API itself keeps only one logic operator per nesting level.
 *
 * @example
 * $result = $api->search('Id', 'Email')
 *     ->from(BrokerApi::SearchContext['Clients'])
 *     ->where('Email', '=', 'test@example.com')
 *     ->limit(1)
 *     ->execute();
 */
class BrokerApi_Search
{
    private const LOGIC_AND = 'AND';
    private const LOGIC_OR = 'OR';

    private BrokerApi $client;
    private array $select;
    private string $context = '';
    private array $root = [];
    /** @var array<int, array> References to open where groups */
    private array $stack = [];
    private array $sort = [];
    private string|array|null $groupBy = null;
    private ?int $limit = null;
    private ?int $offset = null;
    private ?bool $floatMode = null;

    /**
     * @param string[]|array[] $columns Columns passed to BrokerApi::search().
     */
    public function __construct(BrokerApi $client, array $columns)
    {
        $this->client = $client;
        $this->select = $columns;
        $this->stack[] = &$this->root;
    }

    /**
     * Parses a select expression such as `Profit + Swap` or `COUNT(*)`.
     * Spaces are ignored. `+`, `-`, `*` and `/` split the expression,
     * and parentheses become a nested array.
     *
     * @example
     * BrokerApi_Search::expr('Profit + Commission + Swap');
     * // ['Profit', '+', 'Commission', '+', 'Swap']
     *
     * BrokerApi_Search::expr('COUNT(*)');
     * // ['COUNT', ['*']]
     */
    public static function expr(string $string): array
    {
        return self::parseExpr($string, 0)[1];
    }

    /**
     * Sets what to search. Required before execute().
     *
     * @param string $context One of BrokerApi::SearchContext.
     *
     * @example
     * $api->search('Id')->from(BrokerApi::SearchContext['Clients']);
     */
    public function from(string $context): static
    {
        $this->context = $context;
        return $this;
    }

    /**
     * Adds a condition joined with AND. Same as andWhere().
     *
     * @param string $column Field name. Related tables use a dot: `TradingAccounts.client_id`.
     * @param string $op `=`, `!=`, `<>`, `>`, `>=`, `<`, `<=`,
     *                   `IN`, `NOT IN`, `LIKE`, `NOT LIKE`, `REGEXP`, `NOT REGEXP`.
     * @param mixed $value For `IN` and `NOT IN`, an array.
     *
     * @example
     * $search->where('CloseTime', '>', 0);
     * $search->where('TradeCmd', 'IN', [0, 1]);
     */
    public function where(string $column, string $op, mixed $value): static
    {
        return $this->andWhere($column, $op, $value);
    }

    /**
     * Adds a condition joined with AND.
     *
     * @example
     * $search->where('TradingAccountId', '=', 1)->andWhere('CloseTime', '=', 0);
     */
    public function andWhere(string $column, string $op, mixed $value): static
    {
        return $this->push(self::LOGIC_AND, ['condition' => [$column, $op, $value]]);
    }

    /**
     * Adds a condition joined with OR.
     *
     * @example
     * $search->where('Comment', 'LIKE', 'DP %')->orWhere('Comment', 'LIKE', 'WD %');
     */
    public function orWhere(string $column, string $op, mixed $value): static
    {
        return $this->push(self::LOGIC_OR, ['condition' => [$column, $op, $value]]);
    }

    /**
     * Opens a group joined with AND. Close it with whereClose().
     * Same as andWhereOpen().
     *
     * @example
     * $search->whereOpen()->where('Profit', '>', 0)->orWhere('Commission', '<', 0)->whereClose();
     */
    public function whereOpen(): static
    {
        return $this->andWhereOpen();
    }

    /**
     * Opens a group joined with AND.
     *
     * @example
     * $search->andWhereOpen()->where('SymbolId', '=', 1)->where('Volume', '>', 0)->whereClose();
     */
    public function andWhereOpen(): static
    {
        return $this->open(self::LOGIC_AND);
    }

    /**
     * Opens a group joined with OR.
     *
     * @example
     * $search->orWhereOpen()->where('TradeCmd', '=', 0)->where('TradeCmd', '=', 1)->whereClose();
     */
    public function orWhereOpen(): static
    {
        return $this->open(self::LOGIC_OR);
    }

    /**
     * Closes the group opened by whereOpen().
     *
     * @throws LogicException When no group is open.
     *
     * @example
     * $search->whereOpen()->where('Profit', '>', 0)->whereClose();
     */
    public function whereClose(): static
    {
        if (count($this->stack) === 1) {
            throw new LogicException('whereClose() without whereOpen()');
        }
        array_pop($this->stack);
        return $this;
    }

    /**
     * Groups rows by a column or a list of columns.
     *
     * @example
     * $api->search([BrokerApi::expr('COUNT(*)'), 'Count'])->from('Orders')->groupBy('SymbolId');
     */
    public function groupBy(string|array $column): static
    {
        $this->groupBy = $column;
        return $this;
    }

    /**
     * Sorts by a column. Repeated calls add levels, at most 3.
     * One level is sent as `SortBy` and `SortDir`, several levels as `Sort`.
     *
     * @param string $direction `ASC` or `DESC`.
     * @throws LogicException When more than 3 levels are added, or the direction is not ASC or DESC.
     *
     * @example
     * $search->orderBy('Ticket', 'DESC')->orderBy('OpenTime', 'ASC');
     */
    public function orderBy(string $column, string $direction = 'ASC'): static
    {
        if (count($this->sort) >= 3) {
            throw new LogicException('Search orderBy() supports at most 3 levels');
        }

        $dir = strtoupper($direction);

        if ($dir !== 'ASC' && $dir !== 'DESC') {
            throw new LogicException('Search orderBy() direction must be ASC or DESC');
        }

        $this->sort[] = ['By' => $column, 'Dir' => $dir];
        return $this;
    }

    /**
     * Maximum number of rows. `0` returns none.
     *
     * @example
     * $search->limit(10);
     */
    public function limit(int $number): static
    {
        $this->limit = $number;
        return $this;
    }

    /**
     * Number of rows to skip.
     *
     * @example
     * $search->orderBy('Id')->limit(20)->offset(40);
     */
    public function offset(int $number): static
    {
        $this->offset = $number;
        return $this;
    }

    /**
     * Returns prices, volumes and amounts as floats for this query only.
     * Overrides `floatMode` from the client config.
     *
     * @example
     * $search->floatMode()->execute();
     */
    public function floatMode(bool $value = true): static
    {
        $this->floatMode = $value;
        return $this;
    }

    /**
     * Builds the parameters of the Search API method without calling it.
     *
     * @throws LogicException When from() or the columns are missing, or a group is not closed.
     *
     * @example
     * $search->compile();
     * // ['Context' => 'Orders', 'Select' => ['Ticket'], 'Where' => ['CloseTime', '>', 0]]
     */
    public function compile(): array
    {
        if ($this->context === '') {
            throw new LogicException('Search context is required, call from()');
        }

        if (!$this->select) {
            throw new LogicException('Search columns are required');
        }

        if (count($this->stack) > 1) {
            throw new LogicException('whereOpen() without whereClose()');
        }

        $query = [
            'Context' => $this->context,
            'Select' => self::compileSelect($this->select),
            'Where' => self::compileGroup($this->root),
        ];

        if ($this->groupBy) {
            $query['GroupBy'] = $this->groupBy;
        }

        if (count($this->sort) === 1) {
            $query['SortBy'] = $this->sort[0]['By'];
            $query['SortDir'] = $this->sort[0]['Dir'];
        } elseif (count($this->sort) > 1) {
            $query['Sort'] = $this->sort;
        }

        if ($this->limit !== null) {
            $query['Limit'] = $this->limit;
        }

        if ($this->offset !== null) {
            $query['Offset'] = $this->offset;
        }

        if ($this->floatMode !== null) {
            $query['FloatMode'] = $this->floatMode;
        }

        return $query;
    }

    /**
     * Runs the query and wraps the rows.
     *
     * @throws BrokerApi_Exception
     *
     * @example
     * $rows = $search->execute()->asArray();
     */
    public function execute(): BrokerApi_SearchResult
    {
        $rows = $this->client->call('Search', $this->compile());

        if (!is_array($rows) || !array_is_list($rows)) {
            throw new BrokerApi_Exception('InvalidResponse', 'Search result must be an array');
        }

        return new BrokerApi_SearchResult($rows);
    }

    /**
     * Appends a condition or a group to the current group.
     */
    private function push(string $logic, array $item): static
    {
        $this->stack[count($this->stack) - 1][] = ['logic' => $logic] + $item;
        return $this;
    }

    /**
     * Opens a nested group and makes it the current one.
     */
    private function open(string $logic): static
    {
        $this->push($logic, ['group' => []]);
        $current = &$this->stack[count($this->stack) - 1];
        $this->stack[] = &$current[count($current) - 1]['group'];
        return $this;
    }

    /**
     * Turns `[expr, alias]` columns into `{Expr, As}`.
     */
    private static function compileSelect(array $columns): array
    {
        return array_map(
            fn ($column) => is_array($column)
                && array_is_list($column)
                && count($column) === 2
                && is_string($column[1])
                ? ['Expr' => $column[0], 'As' => $column[1]]
                : $column,
            $columns
        );
    }

    /**
     * Normalizes one condition: uppercases the operator and wraps IN values in an array.
     */
    private static function compileCondition(array $condition): array
    {
        [$column, $op, $value] = $condition;
        $operator = strtoupper($op);
        $isIn = $operator === 'IN' || $operator === 'NOT IN';

        return [$column, $operator, $isIn ? (array)$value : $value];
    }

    /**
     * A condition is a flat list of column, operator and value.
     */
    private static function isCondition(array $node): bool
    {
        return count($node) === 3 && !is_array($node[0]);
    }

    /**
     * Compiles a group into the Where format of the API.
     * The API applies a single logic operator per nesting level, so AND chains
     * are grouped and joined with OR, like SQL operator precedence.
     */
    private static function compileGroup(array $items): array
    {
        $chains = [];

        foreach ($items as $item) {
            $node = isset($item['group'])
                ? self::compileGroup($item['group'])
                : self::compileCondition($item['condition']);

            if (!$node) {
                continue;
            }

            if ($item['logic'] === self::LOGIC_OR || !$chains) {
                $chains[] = [$node];
            } else {
                $chains[count($chains) - 1][] = $node;
            }
        }

        if (count($chains) <= 1) {
            return $chains ? self::joinChain($chains[0]) : [];
        }

        $result = [];
        foreach ($chains as $index => $chain) {
            if ($index > 0) {
                $result[] = self::LOGIC_OR;
            }
            if (count($chain) === 1 && self::isCondition($chain[0])) {
                array_push($result, ...$chain[0]);
            } else {
                $result[] = self::joinChain($chain);
            }
        }

        return $result;
    }

    /**
     * Joins conditions of one AND chain.
     */
    private static function joinChain(array $chain): array
    {
        $result = [];
        foreach ($chain as $index => $node) {
            if ($index > 0) {
                $result[] = self::LOGIC_AND;
            }
            if (self::isCondition($node)) {
                array_push($result, ...$node);
            } else {
                $result[] = $node;
            }
        }
        return $result;
    }

    /**
     * Parses an expression starting at $start.
     *
     * @return array{0: int, 1: array} End offset and the parsed tokens.
     */
    private static function parseExpr(string $string, int $start): array
    {
        $result = [];
        $val = '';
        $len = strlen($string);

        for ($i = $start; $i < $len; $i++) {
            $char = $string[$i];

            if ($char === '(') {
                if ($val !== '') {
                    $result[] = $val;
                    $val = '';
                }
                [$i, $nested] = self::parseExpr($string, $i + 1);
                $result[] = $nested;
            } elseif ($char === ')') {
                break;
            } elseif (str_contains('+-*/', $char)) {
                if ($val !== '') {
                    $result[] = $val;
                    $val = '';
                }
                $result[] = $char;
            } elseif ($char !== ' ') {
                $val .= $char;
            }
        }

        if ($val !== '') {
            $result[] = $val;
        }

        return [$i, $result];
    }
}
