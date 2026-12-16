<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Analytics\Contracts\AnalyticsStore;
use Carbon\CarbonImmutable;
use Database\Seeders\AnalyticsDemoSeeder;
use DateTimeImmutable;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Throwable;

final class ClickHouseDemoSeederTest extends TestCase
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
        $this->database = 'analytics_seed_test_' . bin2hex(random_bytes(6));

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
    public function it_seeds_clickhouse_aggregates_and_is_idempotent_on_repeated_runs(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-16T12:00:00Z'));
        $this->artisan('analytics:clickhouse:migrate')->assertSuccessful();

        $this->artisan('db:seed', ['--class' => AnalyticsDemoSeeder::class])->assertSuccessful();
        $this->artisan('db:seed', ['--class' => AnalyticsDemoSeeder::class])->assertSuccessful();

        $this->optimize('user_registrations');
        $this->optimize('order_events');
        $this->optimize('search_events');

        self::assertSame('28', $this->rawScalar('SELECT count() FROM user_registrations'));
        self::assertSame('66', $this->rawScalar('SELECT count() FROM order_events'));
        self::assertSame('56', $this->rawScalar('SELECT count() FROM search_events'));

        $store = $this->app->make(AnalyticsStore::class);
        $from = new DateTimeImmutable('2026-12-09T12:00:00Z');
        $to = new DateTimeImmutable('2026-12-16T12:00:00Z');

        self::assertSame(28, $store->countUserRegistrations($from, $to));

        $stages = $store->orderStageSummary($from, $to);
        self::assertSame(['cancelled', 'created', 'paid'], array_column($stages, 'stage'));
        self::assertSame([9, 36, 21], array_column($stages, 'count'));
        self::assertSame('0.00', $stages[0]['amount']);
        self::assertSame('0.00', $stages[1]['amount']);
        self::assertSame($this->formatMinorUnits($this->expectedRevenue()), $stages[2]['amount']);

        $search = $store->searchSummary($from, $to);
        self::assertSame(56, $search['total_searches']);
        self::assertSame(15, $search['zero_result_searches']);
        self::assertGreaterThan(0.0, $search['average_results']);
        self::assertSame(
            [['query' => 'камера', 'searches' => 6]],
            $store->topSearchQueries($from, $to, 1),
        );

        $storeId = $this->rawScalar('SELECT toString(store_id) FROM order_events LIMIT 1');
        self::assertNotSame('', $storeId);
        self::assertNotEmpty($store->orderStageSummary($from, $to, $storeId));
        self::assertGreaterThan(0, $store->searchSummary($from, $to, $storeId)['total_searches']);
    }

    private function expectedRevenue(): int
    {
        $total = 0;

        for ($index = 1; $index <= 36; $index++) {
            if ($index % 4 !== 0 && $index % 5 !== 0) {
                $total += 2500 + (($index * 1375) % 20000);
            }
        }

        return $total;
    }

    private function formatMinorUnits(int $minorUnits): string
    {
        return sprintf('%d.%02d', intdiv($minorUnits, 100), $minorUnits % 100);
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
