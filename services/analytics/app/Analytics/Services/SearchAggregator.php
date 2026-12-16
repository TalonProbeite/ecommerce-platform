<?php

declare(strict_types=1);

namespace App\Analytics\Services;

use App\Analytics\Contracts\AnalyticsStore;
use DateTimeInterface;
use InvalidArgumentException;

final readonly class SearchAggregator
{
    public function __construct(private AnalyticsStore $store)
    {
    }

    /**
     * @return array{
     *     top_queries: list<array{query: string, searches: int}>,
     *     zero_result_queries: list<array{query: string, searches: int}>
     * }
     */
    public function aggregate(
        DateTimeInterface $from,
        DateTimeInterface $to,
        int $limit = 10,
        ?string $storeId = null,
    ): array {
        if ($limit < 1) {
            throw new InvalidArgumentException('Search queries limit must be positive.');
        }

        return [
            'top_queries' => $this->store->topSearchQueries($from, $to, $limit, $storeId),
            'zero_result_queries' => $this->store->zeroResultQueries($from, $to, $limit, $storeId),
        ];
    }
}
