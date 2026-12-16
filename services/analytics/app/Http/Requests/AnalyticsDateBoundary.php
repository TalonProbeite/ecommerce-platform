<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Carbon\CarbonImmutable;

final class AnalyticsDateBoundary
{
    private const string DATE_ONLY_PATTERN = '/^\d{4}-\d{2}-\d{2}$/';

    public static function from(string $value): CarbonImmutable
    {
        return self::parse($value, false);
    }

    public static function to(string $value): CarbonImmutable
    {
        return self::parse($value, true);
    }

    private static function parse(string $value, bool $endOfDay): CarbonImmutable
    {
        $value = trim($value);
        $parsed = CarbonImmutable::parse($value, 'UTC')->utc();

        if (preg_match(self::DATE_ONLY_PATTERN, $value) !== 1) {
            return $parsed;
        }

        return $endOfDay ? $parsed->endOfDay() : $parsed->startOfDay();
    }
}
