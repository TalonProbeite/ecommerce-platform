<?php

declare(strict_types=1);

namespace Tests\Unit\Analytics;

use App\Analytics\Services\SearchAggregator;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakeAnalyticsStore;

final class SearchAggregatorTest extends TestCase
{
    #[Test]
    public function returns_top_queries_and_separate_zero_result_queries(): void
    {
        $store = new FakeAnalyticsStore();
        $store->seedSearchEvent('drill', 'store-a', 5, '2026-12-01T10:00:00Z');
        $store->seedSearchEvent('drill', 'store-a', 0, '2026-12-01T10:01:00Z');
        $store->seedSearchEvent('drill', 'store-b', 2, '2026-12-01T10:02:00Z');
        $store->seedSearchEvent('saw', 'store-a', 0, '2026-12-01T10:03:00Z');
        $store->seedSearchEvent('saw', 'store-a', 3, '2026-12-01T10:04:00Z');
        $store->seedSearchEvent('hammer', 'store-a', 1, '2026-12-01T10:05:00Z');
        $store->seedSearchEvent('vacuum', 'store-b', 0, '2026-12-01T10:06:00Z');

        $aggregator = new SearchAggregator($store);

        $result = $aggregator->aggregate(
            new DateTimeImmutable('2026-12-01T00:00:00Z'),
            new DateTimeImmutable('2026-12-01T23:59:59Z'),
            2,
        );

        self::assertSame([
            ['query' => 'drill', 'searches' => 3],
            ['query' => 'saw', 'searches' => 2],
        ], $result['top_queries']);
        self::assertSame([
            ['query' => 'drill', 'searches' => 1],
            ['query' => 'saw', 'searches' => 1],
        ], $result['zero_result_queries']);
    }

    #[Test]
    public function rejects_non_positive_limits(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new SearchAggregator(new FakeAnalyticsStore()))->aggregate(
            new DateTimeImmutable('2026-12-01T00:00:00Z'),
            new DateTimeImmutable('2026-12-01T23:59:59Z'),
            0,
        );
    }

    #[Test]
    public function filters_search_aggregations_by_store_id(): void
    {
        $store = new FakeAnalyticsStore();
        $store->seedSearchEvent('drill', 'store-a', 0, '2026-12-01T10:00:00Z');
        $store->seedSearchEvent('saw', 'store-a', 3, '2026-12-01T10:01:00Z');
        $store->seedSearchEvent('vacuum', 'store-b', 0, '2026-12-01T10:02:00Z');

        $aggregator = new SearchAggregator($store);

        $result = $aggregator->aggregate(
            new DateTimeImmutable('2026-12-01T00:00:00Z'),
            new DateTimeImmutable('2026-12-01T23:59:59Z'),
            10,
            'store-a',
        );

        self::assertSame([
            ['query' => 'drill', 'searches' => 1],
            ['query' => 'saw', 'searches' => 1],
        ], $result['top_queries']);
        self::assertSame([
            ['query' => 'drill', 'searches' => 1],
        ], $result['zero_result_queries']);
    }
}
