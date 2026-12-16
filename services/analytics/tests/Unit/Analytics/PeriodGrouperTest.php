<?php

declare(strict_types=1);

namespace Tests\Unit\Analytics;

use App\Analytics\Services\PeriodGrouper;
use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class PeriodGrouperTest extends TestCase
{
    #[Test]
    public function it_computes_bucket_starts_for_each_group_in_utc(): void
    {
        $wednesday = new DateTimeImmutable('2026-12-02T10:00:00Z');

        self::assertSame('2026-12-02', PeriodGrouper::bucketStart($wednesday, 'day')->format('Y-m-d'));
        self::assertSame('2026-11-30', PeriodGrouper::bucketStart($wednesday, 'week')->format('Y-m-d'));
        self::assertSame('2026-12-01', PeriodGrouper::bucketStart($wednesday, 'month')->format('Y-m-d'));
        self::assertSame('2026-12-02 00:00:00', PeriodGrouper::bucketStart($wednesday, 'day')->format('Y-m-d H:i:s'));
    }

    #[Test]
    public function it_returns_no_buckets_when_the_period_is_reversed(): void
    {
        self::assertSame([], PeriodGrouper::buckets(
            new DateTimeImmutable('2026-12-02T00:00:00Z'),
            new DateTimeImmutable('2026-12-01T23:59:59Z'),
            'day',
        ));
    }

    #[Test]
    public function it_clips_day_buckets_to_the_requested_range(): void
    {
        $buckets = PeriodGrouper::buckets(
            new DateTimeImmutable('2026-12-01T10:00:00Z'),
            new DateTimeImmutable('2026-12-03T12:00:00Z'),
            'day',
        );

        self::assertSame(['2026-12-01', '2026-12-02', '2026-12-03'], array_column($buckets, 'period'));
        self::assertSame('2026-12-01 10:00:00.000000', $buckets[0]['start']->format('Y-m-d H:i:s.u'));
        self::assertSame('2026-12-01 23:59:59.999999', $buckets[0]['end']->format('Y-m-d H:i:s.u'));
        self::assertSame('2026-12-02 00:00:00.000000', $buckets[1]['start']->format('Y-m-d H:i:s.u'));
        self::assertSame('2026-12-02 23:59:59.999999', $buckets[1]['end']->format('Y-m-d H:i:s.u'));
        self::assertSame('2026-12-03 00:00:00.000000', $buckets[2]['start']->format('Y-m-d H:i:s.u'));
        self::assertSame('2026-12-03 12:00:00.000000', $buckets[2]['end']->format('Y-m-d H:i:s.u'));
    }

    #[Test]
    public function it_creates_monday_based_week_buckets_with_clipped_edges(): void
    {
        $buckets = PeriodGrouper::buckets(
            new DateTimeImmutable('2026-12-02T10:00:00Z'),
            new DateTimeImmutable('2026-12-15T12:00:00Z'),
            'week',
        );

        self::assertSame(['2026-11-30', '2026-12-07', '2026-12-14'], array_column($buckets, 'period'));
        self::assertSame('2026-12-02 10:00:00.000000', $buckets[0]['start']->format('Y-m-d H:i:s.u'));
        self::assertSame('2026-12-06 23:59:59.999999', $buckets[0]['end']->format('Y-m-d H:i:s.u'));
        self::assertSame('2026-12-07 00:00:00.000000', $buckets[1]['start']->format('Y-m-d H:i:s.u'));
        self::assertSame('2026-12-13 23:59:59.999999', $buckets[1]['end']->format('Y-m-d H:i:s.u'));
        self::assertSame('2026-12-14 00:00:00.000000', $buckets[2]['start']->format('Y-m-d H:i:s.u'));
        self::assertSame('2026-12-15 12:00:00.000000', $buckets[2]['end']->format('Y-m-d H:i:s.u'));
    }

    #[Test]
    public function it_creates_month_buckets_with_clipped_edges(): void
    {
        $buckets = PeriodGrouper::buckets(
            new DateTimeImmutable('2027-01-31T10:00:00Z'),
            new DateTimeImmutable('2027-03-01T12:00:00Z'),
            'month',
        );

        self::assertSame(['2027-01-01', '2027-02-01', '2027-03-01'], array_column($buckets, 'period'));
        self::assertSame('2027-01-31 10:00:00.000000', $buckets[0]['start']->format('Y-m-d H:i:s.u'));
        self::assertSame('2027-01-31 23:59:59.999999', $buckets[0]['end']->format('Y-m-d H:i:s.u'));
        self::assertSame('2027-02-01 00:00:00.000000', $buckets[1]['start']->format('Y-m-d H:i:s.u'));
        self::assertSame('2027-02-28 23:59:59.999999', $buckets[1]['end']->format('Y-m-d H:i:s.u'));
        self::assertSame('2027-03-01 00:00:00.000000', $buckets[2]['start']->format('Y-m-d H:i:s.u'));
        self::assertSame('2027-03-01 12:00:00.000000', $buckets[2]['end']->format('Y-m-d H:i:s.u'));
    }

    #[Test]
    public function it_maps_days_to_their_period_keys(): void
    {
        self::assertSame('2026-12-02', PeriodGrouper::bucketKeyForDay('2026-12-02', 'day'));
        self::assertSame('2026-11-30', PeriodGrouper::bucketKeyForDay('2026-12-02', 'week'));
        self::assertSame('2026-12-01', PeriodGrouper::bucketKeyForDay('2026-12-02', 'month'));
    }

    #[Test]
    public function it_converts_timestamps_to_utc_before_grouping(): void
    {
        self::assertSame(
            '2026-11-30',
            PeriodGrouper::utc(new DateTimeImmutable('2026-12-01T00:30:00+02:00'))->format('Y-m-d'),
        );
        self::assertSame(
            '2026-11-30',
            PeriodGrouper::bucketStart(new DateTimeImmutable('2026-12-01T00:30:00+02:00'), 'day')->format('Y-m-d'),
        );
    }

    #[Test]
    public function it_rejects_unsupported_groups(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unsupported group "year"');

        PeriodGrouper::validateGroup('year');
    }

    #[Test]
    public function it_rejects_unsupported_groups_when_building_buckets(): void
    {
        $this->expectException(InvalidArgumentException::class);

        PeriodGrouper::buckets(
            new DateTimeImmutable('2026-12-01T00:00:00Z'),
            new DateTimeImmutable('2026-12-02T00:00:00Z'),
            'quarter',
        );
    }
}
