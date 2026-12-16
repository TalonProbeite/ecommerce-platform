<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Analytics\Contracts\AnalyticsStore;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use JsonException;

final class AnalyticsDemoSeeder extends Seeder
{
    private const string URL_NAMESPACE = '6ba7b811-9dad-11d1-80b4-00c04fd430c8';

    private const string CATALOG_SEED_NAMESPACE = 'https://rentify.example/demo/catalog/v1/';

    private const string ANALYTICS_SEED_NAMESPACE = 'https://rentify.example/demo/analytics/v1/';

    private const int USER_COUNT = 28;

    private const int ORDER_COUNT = 36;

    private const int SEARCH_COUNT = 56;

    /** @var list<string> */
    private const array STORE_KEYS = ['studio', 'digital', 'workshop'];

    /** @var list<array{query: string, results: int}> */
    private const array SEARCH_QUERIES = [
        ['query' => 'камера', 'results' => 12],
        ['query' => 'объектив', 'results' => 8],
        ['query' => 'микрофон', 'results' => 6],
        ['query' => 'дрель', 'results' => 5],
        ['query' => 'ноутбук', 'results' => 7],
        ['query' => 'проектор', 'results' => 4],
        ['query' => 'шуруповёрт', 'results' => 3],
        ['query' => 'наушники', 'results' => 9],
        ['query' => 'вертолёт', 'results' => 0],
        ['query' => 'гитара', 'results' => 0],
        ['query' => 'яхта', 'results' => 0],
    ];

    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command?->error('AnalyticsDemoSeeder contains DEMO data and must not run in production.');

            return;
        }

        $store = app(AnalyticsStore::class);
        $now = now('UTC')->toImmutable();
        $storeIds = array_map(
            fn (string $key): string => $this->uuid5(self::CATALOG_SEED_NAMESPACE, 'store/' . $key),
            self::STORE_KEYS,
        );

        $registrations = $this->seedUserRegistrations($store, $now);
        $orderEvents = $this->seedOrderEvents($store, $now, $storeIds);
        $searchEvents = $this->seedSearchEvents($store, $now, $storeIds);

        $this->command?->info(sprintf(
            'Seeded %d DEMO user registrations, %d order events, and %d search events for analytics.',
            $registrations,
            $orderEvents,
            $searchEvents,
        ));
    }

    private function seedUserRegistrations(AnalyticsStore $store, CarbonImmutable $now): int
    {
        for ($index = 0; $index < self::USER_COUNT; $index++) {
            $daysAgo = intdiv($index, 4);
            $slot = $index % 4;
            $occurredAt = $now
                ->subHours($daysAgo * 24 + 2 + $slot * 3)
                ->subMinutes(($index * 11) % 60);

            $store->insertUserRegistration(
                $this->uuid5(self::ANALYTICS_SEED_NAMESPACE, 'event/user/' . $index),
                $this->uuid5(self::ANALYTICS_SEED_NAMESPACE, 'user/' . $index),
                $occurredAt,
            );
        }

        return self::USER_COUNT;
    }

    /**
     * @param  list<string>  $storeIds
     */
    private function seedOrderEvents(AnalyticsStore $store, CarbonImmutable $now, array $storeIds): int
    {
        $events = 0;

        for ($index = 1; $index <= self::ORDER_COUNT; $index++) {
            $storeId = $storeIds[($index - 1) % count($storeIds)];
            $orderId = $this->uuid5(self::ANALYTICS_SEED_NAMESPACE, 'order/' . $index);
            $dayOffset = ($index - 1) % 7;
            $slot = intdiv($index - 1, 7);
            $createdAt = $now
                ->subHours($dayOffset * 24 + 1 + (($slot * 4) % 20))
                ->subMinutes(($index * 7) % 50);

            $store->insertOrderEvent(
                $this->uuid5(self::ANALYTICS_SEED_NAMESPACE, 'event/order/' . $index . '/created'),
                $orderId,
                $storeId,
                'created',
                0,
                'EUR',
                $createdAt,
            );
            $events++;

            if ($index % 4 === 0) {
                $store->insertOrderEvent(
                    $this->uuid5(self::ANALYTICS_SEED_NAMESPACE, 'event/order/' . $index . '/cancelled'),
                    $orderId,
                    $storeId,
                    'cancelled',
                    0,
                    'EUR',
                    $createdAt->addMinutes(10 + ($index % 3) * 5),
                );
                $events++;

                continue;
            }

            if ($index % 5 === 0) {
                continue;
            }

            $store->insertOrderEvent(
                $this->uuid5(self::ANALYTICS_SEED_NAMESPACE, 'event/order/' . $index . '/paid'),
                $orderId,
                $storeId,
                'paid',
                2500 + (($index * 1375) % 20000),
                'EUR',
                $createdAt->addMinutes(15 + ($index % 4) * 5),
            );
            $events++;
        }

        return $events;
    }

    /**
     * @param  list<string>  $storeIds
     *
     * @throws JsonException
     */
    private function seedSearchEvents(AnalyticsStore $store, CarbonImmutable $now, array $storeIds): int
    {
        $queryCount = count(self::SEARCH_QUERIES);

        for ($index = 0; $index < self::SEARCH_COUNT; $index++) {
            $dayOffset = $index % 7;
            $slot = intdiv($index, 7);
            $occurredAt = $now
                ->subHours($dayOffset * 24 + 1 + (($slot * 3) % 20))
                ->subMinutes(($index * 5) % 55);
            $query = self::SEARCH_QUERIES[$index % $queryCount];

            if ($index % 4 === 0) {
                $storeId = null;
                $filters = [];
            } else {
                $storeId = $storeIds[$index % count($storeIds)];
                $filters = ['store_id' => $storeId];
            }

            $store->insertSearchEvent(
                $this->uuid5(self::ANALYTICS_SEED_NAMESPACE, 'event/search/' . $index),
                $storeId,
                $query['query'],
                json_encode((object) $filters, JSON_THROW_ON_ERROR),
                $query['results'] === 0 ? 0 : $query['results'] + ($index % 5),
                $occurredAt,
            );
        }

        return self::SEARCH_COUNT;
    }

    private function uuid5(string $namespace, string $key): string
    {
        $hash = sha1(pack('H*', str_replace('-', '', self::URL_NAMESPACE)) . $namespace . $key, true);

        $hash[6] = chr((ord($hash[6]) & 0x0F) | 0x50);
        $hash[8] = chr((ord($hash[8]) & 0x3F) | 0x80);

        $hex = bin2hex($hash);

        return sprintf(
            '%s-%s-%s-%s-%s',
            substr($hex, 0, 8),
            substr($hex, 8, 4),
            substr($hex, 12, 4),
            substr($hex, 16, 4),
            substr($hex, 20, 12),
        );
    }
}
