<?php

declare(strict_types=1);

namespace App\Infrastructure\ClickHouse;

use InvalidArgumentException;

final readonly class ClickHouseSettings
{
    public function __construct(
        public string $host,
        public int $port,
        public string $database,
        public string $username,
        public string $password,
        public float $timeout,
    ) {
        if (! preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $this->database)) {
            throw new InvalidArgumentException('Invalid ClickHouse database identifier.');
        }

        if ($this->port < 1 || $this->port > 65535) {
            throw new InvalidArgumentException('Invalid ClickHouse port.');
        }

        if ($this->timeout <= 0) {
            throw new InvalidArgumentException('Invalid ClickHouse timeout.');
        }
    }

    public static function fromConfig(): self
    {
        $config = config('analytics.clickhouse', []);

        if (! is_array($config)) {
            $config = [];
        }

        return new self(
            host: is_string($config['host'] ?? null) && $config['host'] !== '' ? $config['host'] : 'clickhouse',
            port: is_int($config['port'] ?? null) ? $config['port'] : 8123,
            database: is_string($config['database'] ?? null) && $config['database'] !== '' ? $config['database'] : 'analytics',
            username: is_string($config['username'] ?? null) && $config['username'] !== '' ? $config['username'] : 'default',
            password: is_string($config['password'] ?? null) ? $config['password'] : '',
            timeout: is_numeric($config['timeout'] ?? null) ? (float) $config['timeout'] : 10.0,
        );
    }

    /**
     * @param  array<string, scalar>  $query
     */
    public function url(array $query = [], bool $includeDatabase = true): string
    {
        if ($includeDatabase) {
            $query = ['database' => $this->database, ...$query];
        }

        $queryString = http_build_query($query);

        return sprintf(
            'http://%s:%d/%s',
            $this->host,
            $this->port,
            $queryString !== '' ? '?' . $queryString : '',
        );
    }
}
