<?php

declare(strict_types=1);

namespace App\Analytics\Services;

use App\Analytics\Contracts\AnalyticsStore;
use DateTimeInterface;

final readonly class UserGrowthAggregator
{
    public function __construct(private AnalyticsStore $store)
    {
    }

    /**
     * @return list<array{period: string, count: int}>
     */
    public function aggregate(
        DateTimeInterface $from,
        DateTimeInterface $to,
        string $group = 'day',
        ?string $storeId = null,
    ): array {
        $group = PeriodGrouper::validateGroup($group);
        unset($storeId);

        $buckets = PeriodGrouper::buckets($from, $to, $group);
        $counts = [];

        foreach ($buckets as $bucket) {
            $counts[$bucket['period']] = 0;
        }

        foreach ($this->store->registrationsByDay($from, $to) as $row) {
            $period = PeriodGrouper::bucketKeyForDay($row['day'], $group);

            if (array_key_exists($period, $counts)) {
                $counts[$period] += $row['count'];
            }
        }

        $result = [];

        foreach ($counts as $period => $count) {
            $result[] = [
                'period' => $period,
                'count' => $count,
            ];
        }

        return $result;
    }
}
