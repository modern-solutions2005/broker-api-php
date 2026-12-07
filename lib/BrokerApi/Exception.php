<?php

declare(strict_types=1);

/**
 * Error thrown for a failed request or an invalid client config.
 * The exception message and getKey() hold the API error key, for example `ClientNotFound`.
 *
 * @example
 * try {
 *     $api->call('ClientGet', ['Id' => 123]);
 * } catch (BrokerApi_Exception $e) {
 *     echo $e->getKey() . ' ' . $e->getDescription();
 *     var_dump($e->getArgs());
 * }
 */
class BrokerApi_Exception extends Exception
{
    private string $key;
    private string $description;
    private array $args;

    /**
     * @param string $key Error key, e.g. ClientNotFound
     * @param string $description Human readable message from the API
     * @param array $args Error arguments from the API
     * @param int $code JSON-RPC or HTTP code
     */
    public function __construct(string $key, string $description = '', array $args = [], int $code = 0)
    {
        parent::__construct($key, $code);
        $this->key = $key;
        $this->description = $description;
        $this->args = $args;
    }

    /**
     * API error key, for example `ClientNotFound`. Same value as getMessage().
     */
    public function getKey(): string
    {
        return $this->key;
    }

    /**
     * Human readable message returned by the API.
     */
    public function getDescription(): string
    {
        return $this->description;
    }

    /**
     * Arguments returned with the API error, for example the invalid field.
     *
     * @return array<string, mixed>
     */
    public function getArgs(): array
    {
        return $this->args;
    }
}
