<?php

declare(strict_types=1);

namespace Tests\Feature\Http;

use App\Analytics\Contracts\AnalyticsStore;
use App\Enums\Role;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\FakeAnalyticsStore;
use Tests\Support\JwtAuth;
use Tests\TestCase;

final class AnalyticsApiTest extends TestCase
{
    use JwtAuth;

    private FakeAnalyticsStore $store;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpJwtKeys();

        $this->store = new FakeAnalyticsStore();
        $this->app->instance(AnalyticsStore::class, $this->store);
    }

    #[Test]
    public function it_requires_a_cookie_token_for_every_endpoint(): void
    {
        foreach ($this->endpoints() as $endpoint) {
            $this->getJson($endpoint . '?from=2026-12-01T00:00:00Z&to=2026-12-02T23:59:59Z')
                ->assertStatus(401)
                ->assertHeader('Content-Type', 'application/problem+json')
                ->assertJsonPath('status', 401);
        }
    }

    #[Test]
    public function it_rejects_an_invalid_token(): void
    {
        $this->getJson(
            $this->url('/analytics/users') . $this->range(),
            $this->headers('not-a-token'),
        )->assertStatus(401)
            ->assertHeader('Content-Type', 'application/problem+json');
    }

    #[Test]
    public function it_rejects_an_expired_token(): void
    {
        $token = $this->tokenForClaims([
            'user_id' => '11111111-1111-4111-8111-999999999999',
            'role' => Role::ANALYST->value,
        ], expiresAt: time() - 60);

        $this->getJson($this->url('/analytics/users') . $this->range(), $this->headers($token))
            ->assertStatus(401)
            ->assertHeader('Content-Type', 'application/problem+json');
    }

    /**
     * @return array<string, array{array<string, mixed>, bool}>
     */
    public static function malformedClaims(): array
    {
        return [
            'missing user_id' => [['role' => 'analyst'], true],
            'missing role' => [['user_id' => '11111111-1111-4111-8111-999999999999'], true],
            'non-uuid user_id' => [['user_id' => 'not-a-uuid', 'role' => 'analyst'], true],
            'unknown role' => [['user_id' => '11111111-1111-4111-8111-999999999999', 'role' => 'owner'], true],
            'missing exp' => [['user_id' => '11111111-1111-4111-8111-999999999999', 'role' => 'analyst'], false],
        ];
    }

    #[Test]
    #[DataProvider('malformedClaims')]
    public function it_rejects_tokens_with_missing_or_invalid_claims(array $claims, bool $includeExp): void
    {
        $token = $this->tokenForClaims($claims, includeExp: $includeExp);

        $this->getJson($this->url('/analytics/users') . $this->range(), $this->headers($token))
            ->assertStatus(401)
            ->assertHeader('Content-Type', 'application/problem+json');
    }

    #[Test]
    public function it_forbids_a_store_manager_token_without_store_id(): void
    {
        $this->getJson(
            $this->url('/analytics/users') . $this->range(),
            $this->headers($this->tokenFor(Role::STORE_MANAGER)),
        )->assertStatus(403)
            ->assertHeader('Content-Type', 'application/problem+json');
    }

    #[Test]
    public function it_forbids_customer_and_store_manager_roles(): void
    {
        $token = $this->tokenFor(Role::CUSTOMER);

        foreach ($this->endpoints() as $endpoint) {
            $this->getJson($this->url($endpoint) . $this->range(), $this->headers($token))
                ->assertStatus(403)
                ->assertHeader('Content-Type', 'application/problem+json')
                ->assertJsonPath('status', 403);
        }

        $managerToken = $this->tokenFor(Role::STORE_MANAGER, '22222222-2222-4222-8222-222222222222');

        $this->getJson($this->url('/analytics/users') . $this->range(), $this->headers($managerToken))
            ->assertStatus(403);
    }

    #[Test]
    public function it_allows_analyst_and_admin_roles(): void
    {
        foreach ([Role::ANALYST, Role::ADMIN] as $role) {
            $token = $this->tokenFor($role);

            foreach ($this->endpoints() as $endpoint) {
                $this->getJson($this->url($endpoint) . $this->range(), $this->headers($token))
                    ->assertStatus(200);
            }
        }
    }

    #[Test]
    public function it_also_serves_the_api_v1_prefix(): void
    {
        $this->getJson(
            $this->url('/api/v1/analytics/users') . $this->range(),
            $this->headers($this->tokenFor(Role::ANALYST)),
        )->assertStatus(200)
            ->assertJsonCount(2)
            ->assertJsonPath('0.period', '2026-12-01')
            ->assertJsonPath('0.count', 0);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidQueries(): array
    {
        return [
            'missing from' => ['to=2026-12-02T00:00:00Z'],
            'missing to' => ['from=2026-12-01T00:00:00Z'],
            'invalid from date' => ['from=not-a-date&to=2026-12-02T00:00:00Z'],
            'non ISO date' => ['from=12/01/2026&to=2026-12-02T00:00:00Z'],
            'from after to' => ['from=2026-12-02T00:00:00Z&to=2026-12-01T00:00:00Z'],
            'date-only from after to' => ['from=2026-12-02&to=2026-12-01'],
            'invalid timestamp format' => ['from=2026-12-01T25:00:00Z&to=2026-12-02T00:00:00Z'],
            'invalid group' => ['from=2026-12-01T00:00:00Z&to=2026-12-02T00:00:00Z&group=year'],
            'invalid store id' => ['from=2026-12-01T00:00:00Z&to=2026-12-02T00:00:00Z&store_id=nope'],
            'limit below minimum' => ['from=2026-12-01T00:00:00Z&to=2026-12-02T00:00:00Z&limit=0'],
            'limit above maximum' => ['from=2026-12-01T00:00:00Z&to=2026-12-02T00:00:00Z&limit=101'],
        ];
    }

    #[Test]
    #[DataProvider('invalidQueries')]
    public function it_rejects_invalid_query_parameters(string $query): void
    {
        $this->getJson(
            $this->url('/analytics/users') . '?' . $query,
            $this->headers($this->tokenFor(Role::ANALYST)),
        )->assertStatus(422)
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertJsonPath('status', 422)
            ->assertJsonPath('title', 'Unprocessable Entity');
    }

    #[Test]
    public function it_rejects_from_after_to_with_an_error_on_to(): void
    {
        $this->getJson(
            $this->url('/analytics/users') . '?from=2026-12-02T00:00:00Z&to=2026-12-01T00:00:00Z',
            $this->headers($this->tokenFor(Role::ANALYST)),
        )->assertStatus(422)
            ->assertJsonStructure(['errors' => ['to']]);
    }

    #[Test]
    public function it_returns_zeroes_for_an_empty_period(): void
    {
        $token = $this->tokenFor(Role::ANALYST);
        $range = 'from=2026-12-01T00:00:00Z&to=2026-12-03T23:59:59Z';

        $this->getJson($this->url('/analytics/users') . '?' . $range, $this->headers($token))
            ->assertStatus(200)
            ->assertJsonCount(3)
            ->assertJsonPath('0.period', '2026-12-01')
            ->assertJsonPath('0.count', 0)
            ->assertJsonPath('2.period', '2026-12-03')
            ->assertJsonPath('2.count', 0);

        $this->getJson($this->url('/analytics/orders') . '?' . $range, $this->headers($token))
            ->assertStatus(200)
            ->assertJsonPath('funnel.created', 0)
            ->assertJsonPath('funnel.paid', 0)
            ->assertJsonPath('funnel.cancelled', 0)
            ->assertJsonPath('conversion_rate', 0)
            ->assertJsonPath('revenue', 0)
            ->assertJsonPath('paid_orders', 0)
            ->assertJsonPath('average_order_value', 0)
            ->assertJsonPath('currency', 'EUR')
            ->assertJsonCount(3, 'revenue_by_period')
            ->assertJsonPath('revenue_by_period.0.revenue', 0)
            ->assertJsonPath('revenue_by_period.0.paid_orders', 0);

        $this->getJson($this->url('/analytics/search') . '?' . $range, $this->headers($token))
            ->assertStatus(200)
            ->assertExactJson([
                'top_queries' => [],
                'zero_result_queries' => [],
            ]);
    }

    #[Test]
    public function it_groups_user_registrations(): void
    {
        $this->store->seedRegistration('2026-12-01', 2);
        $this->store->seedRegistration('2026-12-02', 1);

        $this->getJson(
            $this->url('/analytics/users') . '?from=2026-12-01T00:00:00Z&to=2026-12-02T23:59:59Z',
            $this->headers($this->tokenFor(Role::ANALYST)),
        )->assertStatus(200)
            ->assertExactJson([
                ['period' => '2026-12-01', 'count' => 2],
                ['period' => '2026-12-02', 'count' => 1],
            ]);

        $this->getJson(
            $this->url('/analytics/users') . '?from=2026-12-01T00:00:00Z&to=2026-12-31T23:59:59Z&group=month',
            $this->headers($this->tokenFor(Role::ANALYST)),
        )->assertStatus(200)
            ->assertExactJson([
                ['period' => '2026-12-01', 'count' => 3],
            ]);
    }

    #[Test]
    public function it_returns_order_analytics_with_minor_units_currency_and_store_filter(): void
    {
        $storeId = '22222222-2222-4222-8222-222222222222';
        $otherStoreId = '22222222-2222-4222-8222-333333333333';

        $this->store->seedOrderEvent('order-1', $storeId, 'created', 14000, '2026-12-01T10:00:00Z');
        $this->store->seedOrderEvent('order-1', $storeId, 'paid', 14000, '2026-12-01T10:05:00Z');
        $this->store->seedOrderEvent('order-2', $otherStoreId, 'paid', 5000, '2026-12-02T10:00:00Z');

        $response = $this->getJson(
            $this->url('/analytics/orders')
                . '?from=2026-12-01T00:00:00Z&to=2026-12-01T23:59:59Z&store_id=' . $storeId,
            $this->headers($this->tokenFor(Role::ADMIN)),
        );

        $response->assertStatus(200)
            ->assertJsonPath('funnel.created', 1)
            ->assertJsonPath('funnel.paid', 1)
            ->assertJsonPath('funnel.cancelled', 0)
            ->assertJsonPath('conversion_rate', 100)
            ->assertJsonPath('revenue', 14000)
            ->assertJsonPath('paid_orders', 1)
            ->assertJsonPath('average_order_value', 14000)
            ->assertJsonPath('currency', 'EUR')
            ->assertJsonPath('revenue_by_period.0.period', '2026-12-01')
            ->assertJsonPath('revenue_by_period.0.revenue', 14000)
            ->assertJsonPath('revenue_by_period.0.paid_orders', 1);
    }

    #[Test]
    public function it_returns_search_analytics_with_limit_and_store_filter(): void
    {
        $storeId = '22222222-2222-4222-8222-222222222222';
        $otherStoreId = '22222222-2222-4222-8222-333333333333';

        $this->store->seedSearchEvent('drill', $storeId, 0, '2026-12-01T10:00:00Z');
        $this->store->seedSearchEvent('drill', $storeId, 0, '2026-12-01T11:00:00Z');
        $this->store->seedSearchEvent('saw', $storeId, 5, '2026-12-01T12:00:00Z');
        $this->store->seedSearchEvent('hammer', $otherStoreId, 0, '2026-12-01T13:00:00Z');

        $this->getJson(
            $this->url('/analytics/search')
                . '?from=2026-12-01T00:00:00Z&to=2026-12-01T23:59:59Z&limit=1&store_id=' . $storeId,
            $this->headers($this->tokenFor(Role::ANALYST)),
        )->assertStatus(200)
            ->assertExactJson([
                'top_queries' => [
                    ['query' => 'drill', 'searches' => 2],
                ],
                'zero_result_queries' => [
                    ['query' => 'drill', 'searches' => 2],
                ],
            ]);
    }

    #[Test]
    public function it_treats_date_only_to_as_inclusive_end_of_utc_day(): void
    {
        $storeId = '22222222-2222-4222-8222-222222222222';
        $token = $this->tokenFor(Role::ANALYST);
        $range = 'from=2026-12-16&to=2026-12-16';

        $this->store->seedRegistration('2026-12-16', 1);
        $this->store->seedOrderEvent('order-1', $storeId, 'paid', 14000, '2026-12-16T10:00:00Z');
        $this->store->seedSearchEvent('drill', $storeId, 0, '2026-12-16T12:00:00Z');

        $this->getJson($this->url('/analytics/users') . '?' . $range, $this->headers($token))
            ->assertStatus(200)
            ->assertExactJson([
                ['period' => '2026-12-16', 'count' => 1],
            ]);

        $this->getJson($this->url('/analytics/orders') . '?' . $range, $this->headers($token))
            ->assertStatus(200)
            ->assertJsonPath('funnel.paid', 1)
            ->assertJsonPath('revenue', 14000);

        $this->getJson($this->url('/analytics/search') . '?' . $range, $this->headers($token))
            ->assertStatus(200)
            ->assertJsonPath('top_queries.0.query', 'drill')
            ->assertJsonPath('zero_result_queries.0.query', 'drill');
    }

    #[Test]
    public function it_accepts_an_explicit_to_time_on_the_same_date_as_a_date_only_from(): void
    {
        $this->getJson(
            $this->url('/analytics/users') . '?from=2026-12-16&to=2026-12-16T12:00:00Z',
            $this->headers($this->tokenFor(Role::ANALYST)),
        )->assertStatus(200);
    }

    /**
     * @return list<string>
     */
    private function endpoints(): array
    {
        return [
            '/analytics/users',
            '/analytics/orders',
            '/analytics/search',
        ];
    }

    private function url(string $path): string
    {
        return $path;
    }

    private function range(): string
    {
        return '?from=2026-12-01T00:00:00Z&to=2026-12-02T23:59:59Z';
    }
}
