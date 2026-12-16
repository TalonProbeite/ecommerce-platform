<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Analytics\Contracts\AnalyticsStore;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use InvalidArgumentException;

final class FakeAnalyticsStore implements AnalyticsStore
{
    /** @var array<string, int> */
    private array $registrationDays = [];

    /** @var list<array{order_id: string, store_id: string, stage: string, amount_minor: int, occurred_at: DateTimeImmutable}> */
    private array $orderEvents = [];

    /** @var list<array{query: string, store_id: ?string, results_count: int, occurred_at: DateTimeImmutable}> */
    private array $searchEvents = [];

    public function seedRegistration(string $day, int $count): void
    {
        $this->registrationDays[$day] = ($this->registrationDays[$day] ?? 0) + $count;
    }

    public function seedOrderEvent(
        string $orderId,
        string $storeId,
        string $stage,
        int $amountMinorUnits,
        string $occurredAt,
    ): void {
        $this->orderEvents[] = [
            'order_id' => $orderId,
            'store_id' => $storeId,
            'stage' => $stage,
            'amount_minor' => $amountMinorUnits,
            'occurred_at' => $this->utc($occurredAt),
        ];
    }

    public function seedSearchEvent(
        string $query,
        ?string $storeId,
        int $resultsCount,
        string $occurredAt,
    ): void {
        $this->searchEvents[] = [
            'query' => $query,
            'store_id' => $storeId,
            'results_count' => $resultsCount,
            'occurred_at' => $this->utc($occurredAt),
        ];
    }

    public function insertUserRegistration(
        string $eventId,
        string $userId,
        DateTimeInterface $occurredAt,
    ): void {
        unset($eventId, $userId);
        $this->seedRegistration($this->utcDate($occurredAt), 1);
    }

    public function insertOrderEvent(
        string $eventId,
        string $orderId,
        string $storeId,
        string $stage,
        int $amountMinorUnits,
        string $currency,
        DateTimeInterface $occurredAt,
    ): void {
        unset($eventId, $currency);
        $this->orderEvents[] = [
            'order_id' => $orderId,
            'store_id' => $storeId,
            'stage' => $stage,
            'amount_minor' => $amountMinorUnits,
            'occurred_at' => DateTimeImmutable::createFromInterface($occurredAt)->setTimezone(new DateTimeZone('UTC')),
        ];
    }

    public function insertSearchEvent(
        string $eventId,
        ?string $storeId,
        string $query,
        string $filters,
        int $resultsCount,
        DateTimeInterface $occurredAt,
    ): void {
        unset($eventId, $filters);
        $this->searchEvents[] = [
            'query' => $query,
            'store_id' => $storeId,
            'results_count' => $resultsCount,
            'occurred_at' => DateTimeImmutable::createFromInterface($occurredAt)->setTimezone(new DateTimeZone('UTC')),
        ];
    }

    public function countUserRegistrations(DateTimeInterface $from, DateTimeInterface $to): int
    {
        $total = 0;

        foreach ($this->registrationsByDay($from, $to) as $row) {
            $total += $row['count'];
        }

        return $total;
    }

    public function registrationsByDay(DateTimeInterface $from, DateTimeInterface $to): array
    {
        $fromDate = $this->utc($from)->setTime(0, 0);
        $toDate = $this->utc($to)->setTime(0, 0);
        $days = $this->registrationDays;
        ksort($days);

        $result = [];

        foreach ($days as $day => $count) {
            $date = new DateTimeImmutable($day . ' 00:00:00', new DateTimeZone('UTC'));

            if ($date >= $fromDate && $date <= $toDate) {
                $result[] = ['day' => $day, 'count' => $count];
            }
        }

        return $result;
    }

    public function orderStageSummary(
        DateTimeInterface $from,
        DateTimeInterface $to,
        ?string $storeId = null,
    ): array {
        $fromUtc = $this->utc($from);
        $toUtc = $this->utc($to);
        $orderIds = [];
        $amounts = [];

        foreach ($this->orderEvents as $event) {
            if ($event['occurred_at'] < $fromUtc || $event['occurred_at'] > $toUtc) {
                continue;
            }

            if ($storeId !== null && $event['store_id'] !== $storeId) {
                continue;
            }

            $stage = $event['stage'];
            $orderIds[$stage][$event['order_id']] = true;
            $amounts[$stage] = ($amounts[$stage] ?? 0) + $event['amount_minor'];
        }

        $stages = array_keys($orderIds);
        sort($stages, SORT_STRING);
        $result = [];

        foreach ($stages as $stage) {
            $result[] = [
                'stage' => $stage,
                'count' => count($orderIds[$stage]),
                'amount' => $this->formatMinorUnits($amounts[$stage] ?? 0),
            ];
        }

        return $result;
    }

    public function searchSummary(
        DateTimeInterface $from,
        DateTimeInterface $to,
        ?string $storeId = null,
    ): array {
        $events = $this->filteredSearchEvents($from, $to, $storeId);
        $total = count($events);
        $zeroResults = 0;
        $resultsCount = 0;

        foreach ($events as $event) {
            if ($event['results_count'] === 0) {
                $zeroResults++;
            }

            $resultsCount += $event['results_count'];
        }

        return [
            'total_searches' => $total,
            'zero_result_searches' => $zeroResults,
            'average_results' => $total > 0 ? $resultsCount / $total : 0.0,
        ];
    }

    public function topSearchQueries(
        DateTimeInterface $from,
        DateTimeInterface $to,
        int $limit = 10,
        ?string $storeId = null,
    ): array {
        return $this->groupedQueries(
            $this->filteredSearchEvents($from, $to, $storeId),
            $limit,
            false,
        );
    }

    public function zeroResultQueries(
        DateTimeInterface $from,
        DateTimeInterface $to,
        int $limit = 10,
        ?string $storeId = null,
    ): array {
        return $this->groupedQueries(
            $this->filteredSearchEvents($from, $to, $storeId),
            $limit,
            true,
        );
    }

    /**
     * @param  list<array{query: string, store_id: ?string, results_count: int, occurred_at: DateTimeImmutable}>  $events
     * @return list<array{query: string, searches: int}>
     */
    private function groupedQueries(array $events, int $limit, bool $onlyZeroResults): array
    {
        if ($limit < 1) {
            throw new InvalidArgumentException('Search queries limit must be positive.');
        }

        $counts = [];

        foreach ($events as $event) {
            if ($onlyZeroResults && $event['results_count'] !== 0) {
                continue;
            }

            $query = $event['query'];
            $counts[$query] = ($counts[$query] ?? 0) + 1;
        }

        $rows = [];

        foreach ($counts as $query => $searches) {
            $rows[] = ['query' => $query, 'searches' => $searches];
        }

        usort($rows, static function (array $left, array $right): int {
            return $right['searches'] <=> $left['searches']
                ?: strcmp($left['query'], $right['query']);
        });

        return array_slice($rows, 0, $limit);
    }

    /**
     * @return list<array{query: string, store_id: ?string, results_count: int, occurred_at: DateTimeImmutable}>
     */
    private function filteredSearchEvents(
        DateTimeInterface $from,
        DateTimeInterface $to,
        ?string $storeId,
    ): array {
        $fromUtc = $this->utc($from);
        $toUtc = $this->utc($to);
        $result = [];

        foreach ($this->searchEvents as $event) {
            if ($event['occurred_at'] < $fromUtc || $event['occurred_at'] > $toUtc) {
                continue;
            }

            if ($storeId !== null && $event['store_id'] !== $storeId) {
                continue;
            }

            $result[] = $event;
        }

        return $result;
    }

    private function utc(DateTimeInterface|string $value): DateTimeImmutable
    {
        $date = is_string($value) ? new DateTimeImmutable($value) : DateTimeImmutable::createFromInterface($value);

        return $date->setTimezone(new DateTimeZone('UTC'));
    }

    private function utcDate(DateTimeInterface $value): string
    {
        return $this->utc($value)->format('Y-m-d');
    }

    private function formatMinorUnits(int $minorUnits): string
    {
        $sign = $minorUnits < 0 ? '-' : '';
        $absolute = abs($minorUnits);

        return sprintf('%s%d.%02d', $sign, intdiv($absolute, 100), $absolute % 100);
    }
}
