<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Analytics\Services\OrderFunnelAggregator;
use App\Analytics\Services\SearchAggregator;
use App\Analytics\Services\UserGrowthAggregator;
use App\Http\Requests\AnalyticsDateBoundary;
use App\Http\Requests\AnalyticsQueryRequest;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;

final class AnalyticsController extends Controller
{
    private const string DEFAULT_GROUP = 'day';

    private const int DEFAULT_LIMIT = 10;

    private const string CURRENCY = 'EUR';

    public function __construct(
        private readonly UserGrowthAggregator $users,
        private readonly OrderFunnelAggregator $orders,
        private readonly SearchAggregator $search,
    ) {
    }

    public function users(AnalyticsQueryRequest $request): JsonResponse
    {
        $params = $this->params($request);

        return response()->json($this->users->aggregate(
            $params['from'],
            $params['to'],
            $params['group'],
            $params['store_id'],
        ));
    }

    public function orders(AnalyticsQueryRequest $request): JsonResponse
    {
        $params = $this->params($request);
        $result = $this->orders->aggregate(
            $params['from'],
            $params['to'],
            $params['group'],
            $params['store_id'],
        );

        $revenueByPeriod = array_map(
            fn (array $row): array => [
                'period' => $row['period'],
                'revenue' => $this->toMinorUnits($row['revenue']),
                'paid_orders' => $row['paid_orders'],
            ],
            $result['revenue_by_period'],
        );

        return response()->json([
            'funnel' => $result['funnel'],
            'conversion_rate' => $result['conversion_rate'],
            'revenue' => $this->toMinorUnits($result['revenue']),
            'paid_orders' => $result['paid_orders'],
            'average_order_value' => $this->toMinorUnits($result['average_order_value']),
            'revenue_by_period' => $revenueByPeriod,
            'currency' => self::CURRENCY,
        ]);
    }

    public function search(AnalyticsQueryRequest $request): JsonResponse
    {
        $params = $this->params($request);

        return response()->json($this->search->aggregate(
            $params['from'],
            $params['to'],
            $params['limit'],
            $params['store_id'],
        ));
    }

    /**
     * @return array{
     *     from: CarbonImmutable,
     *     to: CarbonImmutable,
     *     group: string,
     *     store_id: ?string,
     *     limit: int
     * }
     */
    private function params(AnalyticsQueryRequest $request): array
    {
        $validated = $request->validated();
        $group = $validated['group'] ?? null;
        $storeId = $validated['store_id'] ?? null;
        $limit = $validated['limit'] ?? null;

        return [
            'from' => AnalyticsDateBoundary::from((string) $validated['from']),
            'to' => AnalyticsDateBoundary::to((string) $validated['to']),
            'group' => is_string($group) && $group !== '' ? $group : self::DEFAULT_GROUP,
            'store_id' => is_string($storeId) && $storeId !== '' ? $storeId : null,
            'limit' => is_int($limit)
                ? $limit
                : (is_numeric($limit) ? (int) $limit : self::DEFAULT_LIMIT),
        ];
    }

    private function toMinorUnits(string $value): int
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
}
