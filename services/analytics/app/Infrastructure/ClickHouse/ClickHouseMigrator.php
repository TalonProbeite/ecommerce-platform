<?php

declare(strict_types=1);

namespace App\Infrastructure\ClickHouse;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use JsonException;
use RuntimeException;

final class ClickHouseMigrator
{
    /**
     * @return list<string> Versions applied during this run
     */
    public function migrate(string $directory): array
    {
        if (! is_dir($directory)) {
            throw new RuntimeException(sprintf('ClickHouse migrations directory does not exist: %s', $directory));
        }

        $files = glob(rtrim($directory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . '*.sql');

        if ($files === false) {
            throw new RuntimeException(sprintf('Unable to read ClickHouse migrations directory: %s', $directory));
        }

        sort($files, SORT_STRING);

        $this->ensureDatabase();
        $this->ensureMigrationsTable();

        $appliedVersions = $this->appliedVersions();
        $appliedNow = [];

        foreach ($files as $file) {
            $version = basename($file);

            if (in_array($version, $appliedVersions, true)) {
                continue;
            }

            $sql = file_get_contents($file);

            if ($sql === false) {
                throw new RuntimeException(sprintf('Unable to read ClickHouse migration: %s', $file));
            }

            foreach ($this->splitStatements($sql) as $statement) {
                $this->execute($statement);
            }

            $this->recordMigration($version);
            $appliedVersions[] = $version;
            $appliedNow[] = $version;
        }

        return $appliedNow;
    }

    private function ensureDatabase(): void
    {
        $settings = ClickHouseSettings::fromConfig();

        // The configured database may not exist yet, so this query uses the default database.
        $this->execute(
            sprintf('CREATE DATABASE IF NOT EXISTS %s', $settings->database),
            false,
        );
    }

    private function ensureMigrationsTable(): void
    {
        $this->execute(<<<'SQL'
            CREATE TABLE IF NOT EXISTS schema_migrations
            (
                version String,
                applied_at DateTime64(3)
            )
            ENGINE = ReplacingMergeTree
            ORDER BY version
            SQL);
    }

    /**
     * @return list<string>
     */
    private function appliedVersions(): array
    {
        $rows = $this->select(<<<'SQL'
            SELECT DISTINCT version
            FROM schema_migrations FINAL
            FORMAT JSONEachRow
            SQL);

        $versions = [];

        foreach ($rows as $row) {
            if (isset($row['version']) && is_string($row['version'])) {
                $versions[] = $row['version'];
            }
        }

        return $versions;
    }

    private function recordMigration(string $version): void
    {
        $settings = ClickHouseSettings::fromConfig();
        $row = json_encode([
            'version' => $version,
            'applied_at' => DateTimeImmutable::createFromInterface(new DateTimeImmutable())
                ->setTimezone(new DateTimeZone('UTC'))
                ->format('Y-m-d H:i:s.v'),
        ], JSON_THROW_ON_ERROR);

        $response = Http::withBasicAuth($settings->username, $settings->password)
            ->timeout($settings->timeout)
            ->withBody($row . "\n", 'application/x-ndjson')
            ->post($settings->url([
                'query' => 'INSERT INTO schema_migrations (version, applied_at) FORMAT JSONEachRow',
            ]));

        $this->assertSuccessful($response);
    }

    private function execute(string $sql, bool $includeDatabase = true): void
    {
        $settings = ClickHouseSettings::fromConfig();

        $response = Http::withBasicAuth($settings->username, $settings->password)
            ->timeout($settings->timeout)
            ->withBody($sql, 'text/plain')
            ->post($settings->url([], $includeDatabase));

        $this->assertSuccessful($response);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function select(string $sql): array
    {
        $settings = ClickHouseSettings::fromConfig();

        $response = Http::withBasicAuth($settings->username, $settings->password)
            ->timeout($settings->timeout)
            ->withBody($sql, 'text/plain')
            ->post($settings->url());

        $this->assertSuccessful($response);

        $body = trim($response->body());

        if ($body === '') {
            return [];
        }

        $result = [];

        foreach (preg_split('/\r?\n/', $body) ?: [] as $line) {
            if (trim($line) === '') {
                continue;
            }

            try {
                $decoded = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
            } catch (JsonException $exception) {
                throw new ClickHouseException('ClickHouse returned invalid JSONEachRow output.', 0, $exception);
            }

            if (! is_array($decoded)) {
                throw new ClickHouseException('ClickHouse returned a non-object JSONEachRow item.');
            }

            /** @var array<string, mixed> $decoded */
            $result[] = $decoded;
        }

        return $result;
    }

    private function assertSuccessful(Response $response): void
    {
        if ($response->successful()) {
            return;
        }

        $body = trim($response->body());

        throw new ClickHouseException(sprintf(
            'ClickHouse request failed with status %d%s',
            $response->status(),
            $body !== '' ? ': ' . $body : '.',
        ));
    }

    /**
     * Split a migration file into individual SQL statements.
     *
     * @return list<string>
     */
    private function splitStatements(string $sql): array
    {
        $statements = [];
        $current = '';
        $length = strlen($sql);
        $inSingleQuote = false;
        $inDoubleQuote = false;
        $inBacktick = false;
        $inLineComment = false;

        for ($i = 0; $i < $length; $i++) {
            $char = $sql[$i];
            $next = $i + 1 < $length ? $sql[$i + 1] : '';

            if ($inLineComment) {
                $current .= $char;

                if ($char === "\n") {
                    $inLineComment = false;
                }

                continue;
            }

            if (! $inSingleQuote && ! $inDoubleQuote && ! $inBacktick && $char === '-' && $next === '-') {
                $inLineComment = true;
                $current .= $char;

                continue;
            }

            if ($char === "'" && ! $inDoubleQuote && ! $inBacktick) {
                $inSingleQuote = ! $inSingleQuote;
                $current .= $char;

                continue;
            }

            if ($char === '"' && ! $inSingleQuote && ! $inBacktick) {
                $inDoubleQuote = ! $inDoubleQuote;
                $current .= $char;

                continue;
            }

            if ($char === '`' && ! $inSingleQuote && ! $inDoubleQuote) {
                $inBacktick = ! $inBacktick;
                $current .= $char;

                continue;
            }

            if ($char === ';' && ! $inSingleQuote && ! $inDoubleQuote && ! $inBacktick) {
                $statement = trim($current);

                if ($statement !== '') {
                    $statements[] = $statement;
                }

                $current = '';

                continue;
            }

            $current .= $char;
        }

        $statement = trim($current);

        if ($statement !== '') {
            $statements[] = $statement;
        }

        return $statements;
    }
}
