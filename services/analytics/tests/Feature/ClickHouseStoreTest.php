<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Analytics\Contracts\AnalyticsStore;
use DateTimeImmutable;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Throwable;

final class ClickHouseStoreTest extends TestCase
{
    private string $database;

    private string $host;

    private int $port;

    private string $username;

    private string $password;

    protected function setUp(): void
    {
        parent::setUp();

        $this->host = (string) env('CLICKHOUSE_HOST', '127.0.0.1');
        $this->port = (int) env('CLICKHOUSE_PORT', 8123);
        $this->username = (string) env('CLICKHOUSE_USER', 'analytics');
        $this->password = (string) env('CLICKHOUSE_PASSWORD', 'analytics_secret');
        $this->database = 'analytics_test_' . bin2hex(random_bytes(6));

        config([
            'analytics.clickhouse.host' => $this->host,
            'analytics.clickhouse.port' => $this->port,
            'analytics.clickhouse.database' => $this->database,
            'analytics.clickhouse.username' => $this->username,
            'analytics.clickhouse.password' => $this->password,
        ]);

        if (! $this->clickHouseAvailable()) {
            $this->markTestSkipped(sprintf(
                'ClickHouse is not available at %s:%d.',
                $this->host,
                $this->port,
            ));
        }
    }

    protected function tearDown(): void
    {
        if ($this->clickHouseAvailable()) {
            $this->rawQuery(sprintf('DROP DATABASE IF EXISTS %s', $this->database));
        }

        parent::tearDown();
    }

    #[Test]
    public function migrations_are_idempotent_on_an_empty_database(): void
    {
        $this->artisan('analytics:clickhouse:migrate')->assertSuccessful();
        $this->artisan('analytics:clickhouse:migrate')->assertSuccessful();

        self::assertSame('1', $this->rawScalar('SELECT count() FROM schema_migrations FINAL'));
    }

    #[Test]
    public function user_registrations_are_inserted_read_and_deduplicated_by_event_id(): void
    {
        $this->migrateDatabase();
        $store = $this->store();

        $from = new DateTimeImmutable('2026-12-01T00:00:00.000Z');
        $to = new DateTimeImmutable('2026-12-02T00:00:00.000Z');
        $occurredAt = new DateTimeImmutable('2026-12-01T10:15:30.123Z');

        $store->insertUserRegistration(
            '0190a1b2-c3d4-7e5f-8a9b-0c1d2e3f4a5b',
            '0190a1b2-c3d4-7e5f-8a9b-0c1d2e3f4a5c',
            $occurredAt,
        );
        $store->insertUserRegistration(
            '0190a1b2-c3d4-7e5f-8a9b-0c1d2e3f4a5b',
            '0190a1b2-c3d4-7e5f-8a9b-0c1d2e3f4a5c',
            $occurredAt,
        );

        $this->optimize('user_registrations');

        self::assertSame('1', $this->rawScalar('SELECT count() FROM user_registrations'));
        self::assertSame(1, $store->countUserRegistrations($from, $to));
        self::assertSame(
            [['day' => '2026-12-01', 'count' => 1]],
            $store->registrationsByDay($from, $to),
        );
    }

    #[Test]
    public function order_events_are_inserted_read_and_deduplicated_by_event_id(): void
    {
        $this->migrateDatabase();
        $store = $this->store();

        $from = new DateTimeImmutable('2026-12-01T00:00:00.000Z');
        $to = new DateTimeImmutable('2026-12-02T00:00:00.000Z');
        $occurredAt = new DateTimeImmutable('2026-12-01T10:15:30.123Z');
        $storeId = '0190a1b2-c3d4-7e5f-8a9b-0c1d2e3f4a5e';
        $otherStoreId = '0190a1b2-c3d4-7e5f-8a9b-0c1d2e3f4a5f';

        $store->insertOrderEvent(
            '0190a1b2-c3d4-7e5f-8a9b-0c1d2e3f4a60',
            '0190a1b2-c3d4-7e5f-8a9b-0c1d2e3f4a61',
            $storeId,
            'paid',
            14000,
            'EUR',
            $occurredAt,
        );
        $store->insertOrderEvent(
            '0190a1b2-c3d4-7e5f-8a9b-0c1d2e3f4a60',
            '0190a1b2-c3d4-7e5f-8a9b-0c1d2e3f4a61',
            $storeId,
            'paid',
            14000,
            'EUR',
            $occurredAt,
        );
        $store->insertOrderEvent(
            '0190a1b2-c3d4-7e5f-8a9b-0c1d2e3f4a62',
            '0190a1b2-c3d4-7e5f-8a9b-0c1d2e3f4a63',
            $otherStoreId,
            'cancelled',
            0,
            'EUR',
            $occurredAt,
        );

        $this->optimize('order_events');

        self::assertSame('2', $this->rawScalar('SELECT count() FROM order_events'));
        self::assertSame([
            ['stage' => 'cancelled', 'count' => 1, 'amount' => '0.00'],
            ['stage' => 'paid', 'count' => 1, 'amount' => '140.00'],
        ], $store->orderStageSummary($from, $to));
        self::assertSame([
            ['stage' => 'paid', 'count' => 1, 'amount' => '140.00'],
        ], $store->orderStageSummary($from, $to, $storeId));
    }

    #[Test]
    public function search_events_are_inserted_read_and_deduplicated_by_event_id(): void
    {
        $this->migrateDatabase();
        $store = $this->store();

        $from = new DateTimeImmutable('2026-12-01T00:00:00.000Z');
        $to = new DateTimeImmutable('2026-12-02T00:00:00.000Z');
        $occurredAt = new DateTimeImmutable('2026-12-01T10:15:30.123Z');
        $storeId = '0190a1b2-c3d4-7e5f-8a9b-0c1d2e3f4a5e';

        $store->insertSearchEvent(
            '0190a1b2-c3d4-7e5f-8a9b-0c1d2e3f4a70',
            $storeId,
            'drill',
            '{"store_id":"' . $storeId . '"}',
            5,
            $occurredAt,
        );
        $store->insertSearchEvent(
            '0190a1b2-c3d4-7e5f-8a9b-0c1d2e3f4a70',
            $storeId,
            'drill',
            '{"store_id":"' . $storeId . '"}',
            5,
            $occurredAt,
        );
        $store->insertSearchEvent(
            '0190a1b2-c3d4-7e5f-8a9b-0c1d2e3f4a71',
            $storeId,
            'drill',
            '{}',
            0,
            $occurredAt,
        );
        $store->insertSearchEvent(
            '0190a1b2-c3d4-7e5f-8a9b-0c1d2e3f4a72',
            null,
            'saw',
            '{}',
            3,
            $occurredAt,
        );

        $this->optimize('search_events');

        self::assertSame('3', $this->rawScalar('SELECT count() FROM search_events'));

        $summary = $store->searchSummary($from, $to);
        self::assertSame(3, $summary['total_searches']);
        self::assertSame(1, $summary['zero_result_searches']);
        self::assertEqualsWithDelta(8 / 3, $summary['average_results'], 0.0001);

        $storeSummary = $store->searchSummary($from, $to, $storeId);
        self::assertSame(2, $storeSummary['total_searches']);
        self::assertSame(1, $storeSummary['zero_result_searches']);
        self::assertEqualsWithDelta(2.5, $storeSummary['average_results'], 0.0001);

        self::assertSame([
            ['query' => 'drill', 'searches' => 2],
            ['query' => 'saw', 'searches' => 1],
        ], $store->topSearchQueries($from, $to, 2));
        self::assertSame([
            ['query' => 'drill', 'searches' => 2],
        ], $store->topSearchQueries($from, $to, 10, $storeId));
        self::assertSame([
            ['query' => 'drill', 'searches' => 1],
        ], $store->zeroResultQueries($from, $to, 10));
        self::assertSame([
            ['query' => 'drill', 'searches' => 1],
        ], $store->zeroResultQueries($from, $to, 10, $storeId));
    }

    private function migrateDatabase(): void
    {
        $this->artisan('analytics:clickhouse:migrate')->assertSuccessful();
    }

    private function store(): AnalyticsStore
    {
        $store = $this->app->make(AnalyticsStore::class);
        self::assertInstanceOf(AnalyticsStore::class, $store);

        return $store;
    }

    private function optimize(string $table): void
    {
        $this->rawQuery(sprintf('OPTIMIZE TABLE %s FINAL', $table));
    }

    private function rawScalar(string $sql): string
    {
        return trim($this->rawQuery($sql)->body());
    }

    private function rawQuery(string $sql): Response
    {
        $response = Http::withBasicAuth($this->username, $this->password)
            ->timeout(10)
            ->withBody($sql, 'text/plain')
            ->post(sprintf('http://%s:%d/?database=%s', $this->host, $this->port, $this->database));

        $response->throw();

        return $response;
    }

    private function clickHouseAvailable(): bool
    {
        try {
            return Http::timeout(2)
                ->get(sprintf('http://%s:%d/ping', $this->host, $this->port))
                ->successful();
        } catch (Throwable) {
            return false;
        }
    }
}
