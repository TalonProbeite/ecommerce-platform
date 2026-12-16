<?php

declare(strict_types=1);

namespace App\Analytics\Services;

use App\Analytics\Contracts\AnalyticsStore;
use DateTimeInterface;

final readonly class OrderFunnelAggregator
{
    public function __construct(private AnalyticsStore $store)
    {
    }

    /**
     * @return array{
     *     funnel: array{created: int, paid: int, cancelled: int},
     *     conversion_rate: float,
     *     revenue: string,
     *     paid_orders: int,
     *     average_order_value: string,
     *     revenue_by_period: list<array{period: string, revenue: string, paid_orders: int}>
     * }
     */
    public function aggregate(
        DateTimeInterface $from,
        DateTimeInterface $to,
        string $group = 'day',
        ?string $storeId = null,
    ): array {
        $group = PeriodGrouper::validateGroup($group);

        $created = 0;
        $paid = 0;
        $cancelled = 0;
        $revenueMinorUnits = 0;

        foreach ($this->store->orderStageSummary($from, $to, $storeId) as $row) {
            if ($row['stage'] === 'created') {
                $created = $row['count'];
            } elseif ($row['stage'] === 'paid') {
                $paid = $row['count'];
                $revenueMinorUnits += $this->minorUnitsFromDecimal($row['amount']);
            } elseif ($row['stage'] === 'cancelled') {
                $cancelled = $row['count'];
            }
        }

        $conversionRate = $created > 0
            ? round(($paid / $created) * 100, 2)
            : 0.0;

        $averageOrderValueMinorUnits = $paid > 0
            ? (int) round($revenueMinorUnits / $paid)
            : 0;

        $revenueByPeriod = [];

        foreach (PeriodGrouper::buckets($from, $to, $group) as $bucket) {
            $periodPaidOrders = 0;
            $periodRevenueMinorUnits = 0;

            foreach ($this->store->orderStageSummary($bucket['start'], $bucket['end'], $storeId) as $row) {
                if ($row['stage'] !== 'paid') {
                    continue;
                }

                $periodPaidOrders += $row['count'];
                $periodRevenueMinorUnits += $this->minorUnitsFromDecimal($row['amount']);
            }

            $revenueByPeriod[] = [
                'period' => $bucket['period'],
                'revenue' => $this->formatMinorUnits($periodRevenueMinorUnits),
                'paid_orders' => $periodPaidOrders,
            ];
        }

        return [
            'funnel' => [
                'created' => $created,
                'paid' => $paid,
                'cancelled' => $cancelled,
            ],
            'conversion_rate' => $conversionRate,
            'revenue' => $this->formatMinorUnits($revenueMinorUnits),
            'paid_orders' => $paid,
            'average_order_value' => $this->formatMinorUnits($averageOrderValueMinorUnits),
            'revenue_by_period' => $revenueByPeriod,
        ];
    }

    private function minorUnitsFromDecimal(string $value): int
    {
        $value = trim($value);

        if ($value === '') {
            return 0;
        }

        $negative = str_starts_with($value, '-');
        $absolute = ltrim($value, '-');
        $parts = explode('.', $absolute, 2);
        $integer = $parts[0] === '' ? '0' : $parts[0];
        $fraction = str_pad(substr($parts[1] ?? '', 0, 2), 2, '0');
        $minorUnits = ((int) $integer * 100) + (int) $fraction;

        return $negative ? -$minorUnits : $minorUnits;
    }

    private function formatMinorUnits(int $minorUnits): string
    {
        $sign = $minorUnits < 0 ? '-' : '';
        $absolute = abs($minorUnits);

        return sprintf('%s%d.%02d', $sign, intdiv($absolute, 100), $absolute % 100);
    }
}
