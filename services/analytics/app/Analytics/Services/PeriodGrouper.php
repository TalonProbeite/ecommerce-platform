<?php

declare(strict_types=1);

namespace App\Analytics\Services;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use InvalidArgumentException;

final class PeriodGrouper
{
    public const array GROUPS = ['day', 'week', 'month'];

    public static function validateGroup(string $group): string
    {
        if (! in_array($group, self::GROUPS, true)) {
            throw new InvalidArgumentException(sprintf(
                'Unsupported group "%s". Allowed groups: %s.',
                $group,
                implode(', ', self::GROUPS),
            ));
        }

        return $group;
    }

    public static function bucketStart(DateTimeInterface $at, string $group): DateTimeImmutable
    {
        $group = self::validateGroup($group);
        $utc = self::utc($at)->setTime(0, 0);

        return match ($group) {
            'day' => $utc,
            'week' => $utc->modify('-' . ((int) $utc->format('N') - 1) . ' days'),
            'month' => $utc->modify('first day of this month'),
            default => throw new InvalidArgumentException(sprintf('Unsupported group "%s".', $group)),
        };
    }

    public static function bucketKeyForDay(string $day, string $group): string
    {
        $date = new DateTimeImmutable($day . ' 00:00:00', new DateTimeZone('UTC'));

        return self::bucketStart($date, $group)->format('Y-m-d');
    }

    /**
     * @return list<array{period: string, start: DateTimeImmutable, end: DateTimeImmutable}>
     */
    public static function buckets(
        DateTimeInterface $from,
        DateTimeInterface $to,
        string $group,
    ): array {
        $group = self::validateGroup($group);
        $fromUtc = self::utc($from);
        $toUtc = self::utc($to);

        if ($fromUtc > $toUtc) {
            return [];
        }

        $start = self::bucketStart($fromUtc, $group);
        $lastStart = self::bucketStart($toUtc, $group);
        $buckets = [];

        while ($start <= $lastStart) {
            $next = match ($group) {
                'day' => $start->modify('+1 day'),
                'week' => $start->modify('+7 days'),
                'month' => $start->modify('first day of next month'),
                default => throw new InvalidArgumentException(sprintf('Unsupported group "%s".', $group)),
            };

            $periodEnd = $next->modify('-1 microsecond');
            $bucket = [
                'period' => $start->format('Y-m-d'),
                'start' => $start < $fromUtc ? $fromUtc : $start,
                'end' => $periodEnd > $toUtc ? $toUtc : $periodEnd,
            ];

            if ($bucket['start'] <= $bucket['end']) {
                $buckets[] = $bucket;
            }

            $start = $next;
        }

        return $buckets;
    }

    public static function utc(DateTimeInterface $at): DateTimeImmutable
    {
        return DateTimeImmutable::createFromInterface($at)
            ->setTimezone(new DateTimeZone('UTC'));
    }
}
