<?php

declare(strict_types=1);

namespace Tests\Unit\Http;

use App\Http\Requests\AnalyticsDateBoundary;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class AnalyticsDateBoundaryTest extends TestCase
{
    #[Test]
    public function it_expands_date_only_boundaries_to_the_full_utc_day(): void
    {
        self::assertSame(
            '2026-12-16 00:00:00.000000',
            AnalyticsDateBoundary::from('2026-12-16')->format('Y-m-d H:i:s.u'),
        );
        self::assertSame(
            '2026-12-16 23:59:59.999999',
            AnalyticsDateBoundary::to('2026-12-16')->format('Y-m-d H:i:s.u'),
        );
    }

    #[Test]
    public function it_preserves_explicit_timestamps_and_normalizes_them_to_utc(): void
    {
        self::assertSame(
            '2026-12-16 12:00:00.000000',
            AnalyticsDateBoundary::from('2026-12-16T12:00:00Z')->format('Y-m-d H:i:s.u'),
        );
        self::assertSame(
            '2026-12-16 10:00:00.000000',
            AnalyticsDateBoundary::to('2026-12-16T12:00:00+02:00')->format('Y-m-d H:i:s.u'),
        );
    }

    #[Test]
    public function it_trims_whitespace_around_boundaries(): void
    {
        self::assertSame(
            '2026-12-16 23:59:59.999999',
            AnalyticsDateBoundary::to('  2026-12-16  ')->format('Y-m-d H:i:s.u'),
        );
    }
}
