<?php

declare(strict_types=1);

/**
 * Rows returned by BrokerApi_Search::execute().
 *
 * @example
 * $result = $api->search('Ticket', 'Profit')->from('Orders')->execute();
 * $result->asArray();
 * $result->asMap('Ticket', 'Profit');
 * $result->get('Ticket');
 */
class BrokerApi_SearchResult
{
    private array $rows;

    /**
     * @param array<int, array<string, mixed>> $rows
     */
    public function __construct(array $rows)
    {
        $this->rows = $rows;
    }

    /**
     * All rows, or the values of one column.
     *
     * @example
     * $result->asArray();
     * $result->asArray('Ticket'); // [101, 102]
     */
    public function asArray(?string $column = null): array
    {
        return $column === null ? $this->rows : array_column($this->rows, $column);
    }

    /**
     * Array keyed by a column. Values are whole rows, or one column.
     * A repeated key keeps the last row.
     *
     * @example
     * $result->asMap('Ticket');
     * $result->asMap('Ticket', 'Profit'); // [101 => 12.5]
     */
    public function asMap(string $key, ?string $column = null): array
    {
        return array_column($this->rows, $column, $key);
    }

    /**
     * First row, or `null` when the result is empty.
     *
     * @example
     * $order = $result->first();
     */
    public function first(): ?array
    {
        return $this->rows[0] ?? null;
    }

    /**
     * Column of the first row, or $default when there is no row or no column.
     *
     * @example
     * $id = $result->get('Id');
     */
    public function get(string $column, mixed $default = null): mixed
    {
        return $this->first()[$column] ?? $default;
    }
}
