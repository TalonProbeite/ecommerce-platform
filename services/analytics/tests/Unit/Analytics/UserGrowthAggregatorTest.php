<?php

declare(strict_types=1);

namespace Tests\Unit\Analytics;

use App\Analytics\Services\UserGrowthAggregator;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakeAnalyticsStore;

final class UserGrowthAggregatorTest extends TestCase
{
    #[Test]
    public function aggregates_registrations_by_day_and_includes_zero_periods(): void
    {
        $store = new FakeAnalyticsStore();
        $store->seedRegistration('2026-12-01', 2);
        $store->seedRegistration('2026-12-03', 1);

        $aggregator = new UserGrowthAggregator($store);

        $result = $aggregator->aggregate(
            new DateTimeImmutable('2026-12-01T00:00:00Z'),
            new DateTimeImmutable('2026-12-03T23:59:59Z'),
            'day',
        );

        self::assertSame([
            ['period' => '2026-12-01', 'count' => 2],
            ['period' => '2026-12-02', 'count' => 0],
            ['period' => '2026-12-03', 'count' => 1],
        ], $result);
    }

    #[Test]
    public function aggregates_registrations_by_week_and_includes_zero_periods(): void
    {
        $store = new FakeAnalyticsStore();
        $store->seedRegistration('2026-12-01', 2);
        $store->seedRegistration('2026-12-08', 3);

        $aggregator = new UserGrowthAggregator($store);

        $result = $aggregator->aggregate(
            new DateTimeImmutable('2026-11-30T00:00:00Z'),
            new DateTimeImmutable('2026-12-20T23:59:59Z'),
            'week',
        );

        self::assertSame([
            ['period' => '2026-11-30', 'count' => 2],
            ['period' => '2026-12-07', 'count' => 3],
            ['period' => '2026-12-14', 'count' => 0],
        ], $result);
    }

    #[Test]
    public function rejects_an_unsupported_group(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new UserGrowthAggregator(new FakeAnalyticsStore()))->aggregate(
            new DateTimeImmutable('2026-12-01T00:00:00Z'),
            new DateTimeImmutable('2026-12-01T23:59:59Z'),
            'quarter',
        );
    }

    #[Test]
    public function aggregates_registrations_by_month_and_includes_zero_periods(): void
    {
        $store = new FakeAnalyticsStore();
        $store->seedRegistration('2026-11-20', 1);
        $store->seedRegistration('2026-12-10', 4);

        $aggregator = new UserGrowthAggregator($store);

        $result = $aggregator->aggregate(
            new DateTimeImmutable('2026-11-15T00:00:00Z'),
            new DateTimeImmutable('2027-01-10T23:59:59Z'),
            'month',
        );

        self::assertSame([
            ['period' => '2026-11-01', 'count' => 1],
            ['period' => '2026-12-01', 'count' => 4],
            ['period' => '2027-01-01', 'count' => 0],
        ], $result);
    }
}
