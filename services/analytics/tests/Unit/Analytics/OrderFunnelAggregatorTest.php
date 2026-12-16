<?php

declare(strict_types=1);

namespace Tests\Unit\Analytics;

use App\Analytics\Services\OrderFunnelAggregator;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakeAnalyticsStore;

final class OrderFunnelAggregatorTest extends TestCase
{
    #[Test]
    public function builds_funnel_conversion_revenue_and_average_order_value(): void
    {
        $store = new FakeAnalyticsStore();
        $store->seedOrderEvent('order-1', 'store-a', 'created', 0, '2026-12-01T10:00:00Z');
        $store->seedOrderEvent('order-2', 'store-a', 'created', 0, '2026-12-01T10:01:00Z');
        $store->seedOrderEvent('order-3', 'store-a', 'created', 0, '2026-12-01T10:02:00Z');
        $store->seedOrderEvent('order-4', 'store-a', 'created', 0, '2026-12-01T10:03:00Z');
        $store->seedOrderEvent('order-1', 'store-a', 'paid', 10000, '2026-12-01T11:00:00Z');
        $store->seedOrderEvent('order-4', 'store-a', 'cancelled', 0, '2026-12-01T12:00:00Z');
        $store->seedOrderEvent('order-5', 'store-a', 'completed', 99900, '2026-12-01T13:00:00Z');

        $aggregator = new OrderFunnelAggregator($store);

        $result = $aggregator->aggregate(
            new DateTimeImmutable('2026-12-01T00:00:00Z'),
            new DateTimeImmutable('2026-12-01T23:59:59Z'),
            'day',
        );

        self::assertSame(['created' => 4, 'paid' => 1, 'cancelled' => 1], $result['funnel']);
        self::assertSame(25.0, $result['conversion_rate']);
        self::assertSame('100.00', $result['revenue']);
        self::assertSame(1, $result['paid_orders']);
        self::assertSame('100.00', $result['average_order_value']);
        self::assertSame([
            ['period' => '2026-12-01', 'revenue' => '100.00', 'paid_orders' => 1],
        ], $result['revenue_by_period']);
    }

    #[Test]
    public function revenue_by_period_includes_zero_periods_and_ignores_completed(): void
    {
        $store = new FakeAnalyticsStore();
        $store->seedOrderEvent('order-1', 'store-a', 'paid', 10000, '2026-12-01T10:00:00Z');
        $store->seedOrderEvent('order-2', 'store-a', 'paid', 5000, '2026-12-03T10:00:00Z');
        $store->seedOrderEvent('order-3', 'store-a', 'completed', 99900, '2026-12-02T10:00:00Z');

        $aggregator = new OrderFunnelAggregator($store);

        $result = $aggregator->aggregate(
            new DateTimeImmutable('2026-12-01T00:00:00Z'),
            new DateTimeImmutable('2026-12-03T23:59:59Z'),
            'day',
        );

        self::assertSame(['created' => 0, 'paid' => 2, 'cancelled' => 0], $result['funnel']);
        self::assertSame('150.00', $result['revenue']);
        self::assertSame(2, $result['paid_orders']);
        self::assertSame('75.00', $result['average_order_value']);
        self::assertSame([
            ['period' => '2026-12-01', 'revenue' => '100.00', 'paid_orders' => 1],
            ['period' => '2026-12-02', 'revenue' => '0.00', 'paid_orders' => 0],
            ['period' => '2026-12-03', 'revenue' => '50.00', 'paid_orders' => 1],
        ], $result['revenue_by_period']);
    }

    #[Test]
    public function returns_zero_conversion_and_average_order_value_with_empty_denominator(): void
    {
        $store = new FakeAnalyticsStore();
        $aggregator = new OrderFunnelAggregator($store);

        $result = $aggregator->aggregate(
            new DateTimeImmutable('2026-12-01T00:00:00Z'),
            new DateTimeImmutable('2026-12-01T23:59:59Z'),
            'day',
        );

        self::assertSame(['created' => 0, 'paid' => 0, 'cancelled' => 0], $result['funnel']);
        self::assertSame(0.0, $result['conversion_rate']);
        self::assertSame('0.00', $result['revenue']);
        self::assertSame(0, $result['paid_orders']);
        self::assertSame('0.00', $result['average_order_value']);
        self::assertSame([
            ['period' => '2026-12-01', 'revenue' => '0.00', 'paid_orders' => 0],
        ], $result['revenue_by_period']);
    }

    #[Test]
    public function rounds_conversion_rate_and_average_order_value_and_builds_week_buckets(): void
    {
        $store = new FakeAnalyticsStore();
        $store->seedOrderEvent('order-1', 'store-a', 'created', 0, '2026-12-01T10:00:00Z');
        $store->seedOrderEvent('order-2', 'store-a', 'created', 0, '2026-12-01T10:01:00Z');
        $store->seedOrderEvent('order-3', 'store-a', 'created', 0, '2026-12-01T10:02:00Z');
        $store->seedOrderEvent('order-1', 'store-a', 'paid', 10000, '2026-12-01T11:00:00Z');
        $store->seedOrderEvent('order-2', 'store-a', 'paid', 5001, '2026-12-08T11:00:00Z');

        $aggregator = new OrderFunnelAggregator($store);

        $result = $aggregator->aggregate(
            new DateTimeImmutable('2026-12-01T00:00:00Z'),
            new DateTimeImmutable('2026-12-14T23:59:59Z'),
            'week',
        );

        self::assertSame(['created' => 3, 'paid' => 2, 'cancelled' => 0], $result['funnel']);
        self::assertSame(66.67, $result['conversion_rate']);
        self::assertSame('150.01', $result['revenue']);
        self::assertSame(2, $result['paid_orders']);
        self::assertSame('75.01', $result['average_order_value']);
        self::assertSame([
            ['period' => '2026-11-30', 'revenue' => '100.00', 'paid_orders' => 1],
            ['period' => '2026-12-07', 'revenue' => '50.01', 'paid_orders' => 1],
            ['period' => '2026-12-14', 'revenue' => '0.00', 'paid_orders' => 0],
        ], $result['revenue_by_period']);
    }

    #[Test]
    public function filters_funnel_and_revenue_by_store_id(): void
    {
        $store = new FakeAnalyticsStore();
        $store->seedOrderEvent('order-1', 'store-a', 'created', 0, '2026-12-01T10:00:00Z');
        $store->seedOrderEvent('order-1', 'store-a', 'paid', 10000, '2026-12-01T11:00:00Z');
        $store->seedOrderEvent('order-2', 'store-b', 'created', 0, '2026-12-01T10:00:00Z');
        $store->seedOrderEvent('order-2', 'store-b', 'paid', 20000, '2026-12-01T11:00:00Z');
        $store->seedOrderEvent('order-3', 'store-b', 'cancelled', 0, '2026-12-01T12:00:00Z');

        $aggregator = new OrderFunnelAggregator($store);
        $from = new DateTimeImmutable('2026-12-01T00:00:00Z');
        $to = new DateTimeImmutable('2026-12-01T23:59:59Z');

        $storeA = $aggregator->aggregate($from, $to, 'day', 'store-a');
        $storeB = $aggregator->aggregate($from, $to, 'day', 'store-b');

        self::assertSame(['created' => 1, 'paid' => 1, 'cancelled' => 0], $storeA['funnel']);
        self::assertSame('100.00', $storeA['revenue']);
        self::assertSame(['created' => 1, 'paid' => 1, 'cancelled' => 1], $storeB['funnel']);
        self::assertSame('200.00', $storeB['revenue']);
    }
}
