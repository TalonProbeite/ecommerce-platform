<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Analytics\Contracts\AnalyticsStore;
use Carbon\CarbonImmutable;
use Database\Seeders\AnalyticsDemoSeeder;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\FakeAnalyticsStore;
use Tests\TestCase;

final class AnalyticsDemoSeederTest extends TestCase
{
    private const string STUDIO_STORE_ID = '4122d059-3fc9-5cef-b48a-763053376266';

    private const string DIGITAL_STORE_ID = 'b0825611-7e72-51d7-9c52-7c52b1202e70';

    private const string WORKSHOP_STORE_ID = 'e84265bc-b38c-55d9-8cfe-811e1e2cad00';

    private FakeAnalyticsStore $store;

    protected function setUp(): void
    {
        parent::setUp();

        $this->store = new FakeAnalyticsStore();
        $this->app->instance(AnalyticsStore::class, $this->store);
        $this->travelTo(CarbonImmutable::parse('2026-12-16T12:00:00Z'));
    }

    #[Test]
    public function it_seeds_a_populated_seven_day_dashboard_dataset(): void
    {
        $this->artisan('db:seed')->assertSuccessful();

        $from = new DateTimeImmutable('2026-12-09T12:00:00Z');
        $to = new DateTimeImmutable('2026-12-16T12:00:00Z');

        self::assertSame(28, $this->store->countUserRegistrations($from, $to));

        $stages = [];

        foreach ($this->store->orderStageSummary($from, $to) as $row) {
            $stages[$row['stage']] = $row;
        }

        self::assertSame(['cancelled', 'created', 'paid'], array_keys($stages));
        self::assertSame(36, $stages['created']['count']);
        self::assertSame(21, $stages['paid']['count']);
        self::assertSame(9, $stages['cancelled']['count']);
        self::assertSame('0.00', $stages['created']['amount']);
        self::assertSame('0.00', $stages['cancelled']['amount']);
        self::assertSame($this->formatMinorUnits($this->expectedRevenue()), $stages['paid']['amount']);

        $search = $this->store->searchSummary($from, $to);
        self::assertSame(56, $search['total_searches']);
        self::assertSame(15, $search['zero_result_searches']);
        self::assertGreaterThan(0.0, $search['average_results']);
        self::assertSame(
            [['query' => 'камера', 'searches' => 6]],
            $this->store->topSearchQueries($from, $to, 1),
        );

        $zeroResult = $this->store->zeroResultQueries($from, $to);

        self::assertCount(3, $zeroResult);
        self::assertSame([5, 5, 5], array_column($zeroResult, 'searches'));
    }

    #[Test]
    public function it_uses_catalog_demo_store_ids_for_store_breakdowns(): void
    {
        $this->artisan('db:seed', ['--class' => AnalyticsDemoSeeder::class])->assertSuccessful();

        $from = new DateTimeImmutable('2026-12-09T12:00:00Z');
        $to = new DateTimeImmutable('2026-12-16T12:00:00Z');
        $createdTotal = 0;
        $orderEventTotal = 0;
        $searchTotal = 0;

        foreach ([self::STUDIO_STORE_ID, self::DIGITAL_STORE_ID, self::WORKSHOP_STORE_ID] as $storeId) {
            $orders = $this->store->orderStageSummary($from, $to, $storeId);
            self::assertNotEmpty($orders);

            foreach ($orders as $row) {
                if ($row['stage'] === 'created') {
                    $createdTotal += $row['count'];
                }

                $orderEventTotal += $row['count'];
            }

            $searchTotal += $this->store->searchSummary($from, $to, $storeId)['total_searches'];
        }

        self::assertSame(36, $createdTotal);
        self::assertSame(66, $orderEventTotal);
        self::assertSame(42, $searchTotal);
    }

    #[Test]
    public function it_refuses_to_run_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->artisan('db:seed', ['--class' => AnalyticsDemoSeeder::class, '--force' => true])->assertSuccessful();

        $from = new DateTimeImmutable('2026-12-09T12:00:00Z');
        $to = new DateTimeImmutable('2026-12-16T12:00:00Z');

        self::assertSame(0, $this->store->countUserRegistrations($from, $to));
        self::assertSame([], $this->store->orderStageSummary($from, $to));
        self::assertSame(0, $this->store->searchSummary($from, $to)['total_searches']);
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
}
