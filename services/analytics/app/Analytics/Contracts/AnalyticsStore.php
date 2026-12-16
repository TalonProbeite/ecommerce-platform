<?php

declare(strict_types=1);

namespace App\Analytics\Contracts;

use DateTimeInterface;

interface AnalyticsStore
{
    public function insertUserRegistration(
        string $eventId,
        string $userId,
        DateTimeInterface $occurredAt,
    ): void;

    /**
     * @param  int  $amountMinorUnits  Amount in minor units (EUR cents)
     */
    public function insertOrderEvent(
        string $eventId,
        string $orderId,
        string $storeId,
        string $stage,
        int $amountMinorUnits,
        string $currency,
        DateTimeInterface $occurredAt,
    ): void;

    public function insertSearchEvent(
        string $eventId,
        ?string $storeId,
        string $query,
        string $filters,
        int $resultsCount,
        DateTimeInterface $occurredAt,
    ): void;

    public function countUserRegistrations(
        DateTimeInterface $from,
        DateTimeInterface $to,
    ): int;

    /**
     * @return list<array{day: string, count: int}>
     */
    public function registrationsByDay(
        DateTimeInterface $from,
        DateTimeInterface $to,
    ): array;

    /**
     * @return list<array{stage: string, count: int, amount: string}>
     */
    public function orderStageSummary(
        DateTimeInterface $from,
        DateTimeInterface $to,
        ?string $storeId = null,
    ): array;

    /**
     * @return array{total_searches: int, zero_result_searches: int, average_results: float}
     */
    public function searchSummary(
        DateTimeInterface $from,
        DateTimeInterface $to,
        ?string $storeId = null,
    ): array;

    /**
     * @return list<array{query: string, searches: int}>
     */
    public function topSearchQueries(
        DateTimeInterface $from,
        DateTimeInterface $to,
        int $limit = 10,
        ?string $storeId = null,
    ): array;

    /**
     * @return list<array{query: string, searches: int}>
     */
    public function zeroResultQueries(
        DateTimeInterface $from,
        DateTimeInterface $to,
        int $limit = 10,
        ?string $storeId = null,
    ): array;
}
