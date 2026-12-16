<?php

declare(strict_types=1);

namespace App\Infrastructure\ClickHouse;

use App\Analytics\Contracts\AnalyticsStore;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use JsonException;

final class ClickHouseStore implements AnalyticsStore
{
    public function insertUserRegistration(
        string $eventId,
        string $userId,
        DateTimeInterface $occurredAt,
    ): void {
        $this->insertRows('user_registrations', ['event_id', 'user_id', 'occurred_at'], [[
            'event_id' => $eventId,
            'user_id' => $userId,
            'occurred_at' => $this->formatDateTime($occurredAt),
        ]]);
    }

    public function insertOrderEvent(
        string $eventId,
        string $orderId,
        string $storeId,
        string $stage,
        int $amountMinorUnits,
        string $currency,
        DateTimeInterface $occurredAt,
    ): void {
        $this->insertRows('order_events', [
            'event_id',
            'order_id',
            'store_id',
            'stage',
            'amount',
            'currency',
            'occurred_at',
        ], [[
            'event_id' => $eventId,
            'order_id' => $orderId,
            'store_id' => $storeId,
            'stage' => $stage,
            'amount' => $this->decimalFromMinorUnits($amountMinorUnits),
            'currency' => $currency,
            'occurred_at' => $this->formatDateTime($occurredAt),
        ]]);
    }

    public function insertSearchEvent(
        string $eventId,
        ?string $storeId,
        string $query,
        string $filters,
        int $resultsCount,
        DateTimeInterface $occurredAt,
    ): void {
        if ($resultsCount < 0) {
            throw new InvalidArgumentException('Search results count cannot be negative.');
        }

        $this->insertRows('search_events', [
            'event_id',
            'store_id',
            'query',
            'filters',
            'results_count',
            'occurred_at',
        ], [[
            'event_id' => $eventId,
            'store_id' => $storeId,
            'query' => $query,
            'filters' => $filters,
            'results_count' => $resultsCount,
            'occurred_at' => $this->formatDateTime($occurredAt),
        ]]);
    }

    public function countUserRegistrations(
        DateTimeInterface $from,
        DateTimeInterface $to,
    ): int {
        $rows = $this->select(<<<'SQL'
            SELECT count() AS value
            FROM user_registrations FINAL
            WHERE occurred_at >= {from:DateTime64(3)}
              AND occurred_at <= {to:DateTime64(3)}
            FORMAT JSONEachRow
            SQL, [
            'from' => $this->formatDateTime($from),
            'to' => $this->formatDateTime($to),
        ]);

        return (int) ($rows[0]['value'] ?? 0);
    }

    public function registrationsByDay(
        DateTimeInterface $from,
        DateTimeInterface $to,
    ): array {
        $rows = $this->select(<<<'SQL'
            SELECT toDate(occurred_at, 'UTC') AS day, count() AS count
            FROM user_registrations FINAL
            WHERE occurred_at >= {from:DateTime64(3)}
              AND occurred_at <= {to:DateTime64(3)}
            GROUP BY day
            ORDER BY day ASC
            FORMAT JSONEachRow
            SQL, [
            'from' => $this->formatDateTime($from),
            'to' => $this->formatDateTime($to),
        ]);

        /** @var list<array{day: string, count: int}> $result */
        $result = array_map(
            static fn (array $row): array => [
                'day' => (string) $row['day'],
                'count' => (int) $row['count'],
            ],
            $rows,
        );

        return $result;
    }

    public function orderStageSummary(
        DateTimeInterface $from,
        DateTimeInterface $to,
        ?string $storeId = null,
    ): array {
        $sql = <<<'SQL'
            SELECT stage, uniqExact(order_id) AS count, toString(sum(amount)) AS amount
            FROM order_events FINAL
            WHERE occurred_at >= {from:DateTime64(3)}
              AND occurred_at <= {to:DateTime64(3)}
            SQL;

        $params = [
            'from' => $this->formatDateTime($from),
            'to' => $this->formatDateTime($to),
        ];

        if ($storeId !== null) {
            $sql .= "\n  AND store_id = {store_id:UUID}";
            $params['store_id'] = $storeId;
        }

        $sql .= "\nGROUP BY stage\nORDER BY stage ASC\nFORMAT JSONEachRow";

        $rows = $this->select($sql, $params);

        /** @var list<array{stage: string, count: int, amount: string}> $result */
        $result = array_map(
            fn (array $row): array => [
                'stage' => (string) $row['stage'],
                'count' => (int) $row['count'],
                'amount' => $this->formatDecimal((string) $row['amount']),
            ],
            $rows,
        );

        return $result;
    }

    public function searchSummary(
        DateTimeInterface $from,
        DateTimeInterface $to,
        ?string $storeId = null,
    ): array {
        $sql = <<<'SQL'
            SELECT
                count() AS total_searches,
                countIf(results_count = 0) AS zero_result_searches,
                sum(results_count) / greatest(count(), 1) AS average_results
            FROM search_events FINAL
            WHERE occurred_at >= {from:DateTime64(3)}
              AND occurred_at <= {to:DateTime64(3)}
            SQL;

        $params = [
            'from' => $this->formatDateTime($from),
            'to' => $this->formatDateTime($to),
        ];

        if ($storeId !== null) {
            $sql .= "\n  AND store_id = {store_id:UUID}";
            $params['store_id'] = $storeId;
        }

        $sql .= "\nFORMAT JSONEachRow";

        $rows = $this->select($sql, $params);
        $row = $rows[0] ?? [];

        return [
            'total_searches' => (int) ($row['total_searches'] ?? 0),
            'zero_result_searches' => (int) ($row['zero_result_searches'] ?? 0),
            'average_results' => (float) ($row['average_results'] ?? 0),
        ];
    }

    public function topSearchQueries(
        DateTimeInterface $from,
        DateTimeInterface $to,
        int $limit = 10,
        ?string $storeId = null,
    ): array {
        if ($limit < 1) {
            throw new InvalidArgumentException('Search queries limit must be positive.');
        }

        $sql = <<<'SQL'
            SELECT query, count() AS searches
            FROM search_events FINAL
            WHERE occurred_at >= {from:DateTime64(3)}
              AND occurred_at <= {to:DateTime64(3)}
            SQL;

        $params = [
            'from' => $this->formatDateTime($from),
            'to' => $this->formatDateTime($to),
            'limit' => (string) $limit,
        ];

        if ($storeId !== null) {
            $sql .= "\n  AND store_id = {store_id:UUID}";
            $params['store_id'] = $storeId;
        }

        $sql .= "\nGROUP BY query\nORDER BY searches DESC, query ASC\nLIMIT {limit:UInt32}\nFORMAT JSONEachRow";

        $rows = $this->select($sql, $params);

        /** @var list<array{query: string, searches: int}> $result */
        $result = array_map(
            static fn (array $row): array => [
                'query' => (string) $row['query'],
                'searches' => (int) $row['searches'],
            ],
            $rows,
        );

        return $result;
    }

    public function zeroResultQueries(
        DateTimeInterface $from,
        DateTimeInterface $to,
        int $limit = 10,
        ?string $storeId = null,
    ): array {
        if ($limit < 1) {
            throw new InvalidArgumentException('Search queries limit must be positive.');
        }

        $sql = <<<'SQL'
            SELECT query, count() AS searches
            FROM search_events FINAL
            WHERE occurred_at >= {from:DateTime64(3)}
              AND occurred_at <= {to:DateTime64(3)}
              AND results_count = 0
            SQL;

        $params = [
            'from' => $this->formatDateTime($from),
            'to' => $this->formatDateTime($to),
            'limit' => (string) $limit,
        ];

        if ($storeId !== null) {
            $sql .= "\n  AND store_id = {store_id:UUID}";
            $params['store_id'] = $storeId;
        }

        $sql .= "\nGROUP BY query\nORDER BY searches DESC, query ASC\nLIMIT {limit:UInt32}\nFORMAT JSONEachRow";

        $rows = $this->select($sql, $params);

        /** @var list<array{query: string, searches: int}> $result */
        $result = array_map(
            static fn (array $row): array => [
                'query' => (string) $row['query'],
                'searches' => (int) $row['searches'],
            ],
            $rows,
        );

        return $result;
    }

    /**
     * @param  list<string>  $columns
     * @param  list<array<string, mixed>>  $rows
     */
    private function insertRows(string $table, array $columns, array $rows): void
    {
        if ($rows === []) {
            return;
        }

        $settings = ClickHouseSettings::fromConfig();
        $sql = sprintf(
            'INSERT INTO %s (%s) FORMAT JSONEachRow',
            $table,
            implode(', ', $columns),
        );

        $lines = array_map(
            static fn (array $row): string => json_encode($row, JSON_THROW_ON_ERROR),
            $rows,
        );

        $response = Http::withBasicAuth($settings->username, $settings->password)
            ->timeout($settings->timeout)
            ->withBody(implode("\n", $lines) . "\n", 'application/x-ndjson')
            ->post($settings->url(['query' => $sql]));

        $this->assertSuccessful($response);
    }

    /**
     * @param  array<string, string>  $params
     * @return list<array<string, mixed>>
     */
    private function select(string $sql, array $params = []): array
    {
        $settings = ClickHouseSettings::fromConfig();
        $query = [];

        foreach ($params as $name => $value) {
            $query['param_' . $name] = $value;
        }

        $response = Http::withBasicAuth($settings->username, $settings->password)
            ->timeout($settings->timeout)
            ->withBody($sql, 'text/plain')
            ->post($settings->url($query));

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

    private function formatDateTime(DateTimeInterface $value): string
    {
        return DateTimeImmutable::createFromInterface($value)
            ->setTimezone(new DateTimeZone('UTC'))
            ->format('Y-m-d H:i:s.v');
    }

    private function decimalFromMinorUnits(int $amountMinorUnits): string
    {
        $sign = $amountMinorUnits < 0 ? '-' : '';
        $absolute = abs($amountMinorUnits);

        return sprintf('%s%d.%02d', $sign, intdiv($absolute, 100), $absolute % 100);
    }

    private function formatDecimal(string $value): string
    {
        $value = trim($value);

        if ($value === '') {
            return '0.00';
        }

        $negative = str_starts_with($value, '-');
        $absolute = ltrim($value, '-');

        if (str_contains($absolute, '.')) {
            [$integer, $fraction] = explode('.', $absolute, 2);
            $fraction = str_pad(substr($fraction, 0, 2), 2, '0');
        } else {
            $integer = $absolute;
            $fraction = '00';
        }

        $integer = ltrim($integer, '0');

        if ($integer === '') {
            $integer = '0';
        }

        $sign = $negative && ($integer !== '0' || $fraction !== '00') ? '-' : '';

        return $sign . $integer . '.' . $fraction;
    }
}
