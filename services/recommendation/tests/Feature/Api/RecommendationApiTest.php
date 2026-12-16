<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Enums\Role;
use App\Infrastructure\Health\RabbitMqProbe;
use App\Jobs\ReindexProductIndex;
use App\Models\Conversation;
use App\Models\ProductProjection;
use App\Recommendation\DTO\ProductMatch;
use App\Recommendation\DTO\QueryIntent;
use App\Recommendation\DTO\SearchQuery;
use App\Recommendation\Services\ConversationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\JwtAuth;
use Tests\Support\Recommendation\FakeLlmClient;
use Tests\Support\Recommendation\FakeProductIndex;
use Tests\Support\Recommendation\FakeRabbitMqProbe;
use Tests\TestCase;

final class RecommendationApiTest extends TestCase
{
    use JwtAuth;
    use RefreshDatabase;

    private const string USER_ID = '11111111-1111-4111-8111-111111111111';

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpJwtKeys();

        config([
            'recommendation.result_limit' => 5,
            'recommendation.min_similarity' => 0.4,
            'recommendation.product_url_template' => 'https://rentify.test/products/{product_id}',
        ]);
    }

    #[Test]
    public function chat_requires_a_token(): void
    {
        $this->postJson('/recommendations/chat', [
            'message' => 'Нужна дрель',
            'store_id' => (string) Str::uuid7(),
        ])->assertStatus(401);
    }

    #[Test]
    public function chat_returns_a_refusal_for_an_irrelevant_message(): void
    {
        $storeId = (string) Str::uuid7();

        $llm = new FakeLlmClient(new QueryIntent(
            isRelevant: false,
            refusal: 'Я помогаю только с подбором товаров для аренды.',
            searchQuery: null,
        ));
        $index = new FakeProductIndex();

        $this->app->instance(\App\Recommendation\Contracts\LlmClient::class, $llm);
        $this->app->instance(\App\Recommendation\Contracts\ProductIndex::class, $index);

        $this->postJson('/recommendations/chat', [
            'message' => 'Расскажи рецепт борща',
            'store_id' => $storeId,
        ], $this->headers($this->tokenFor(Role::CUSTOMER, userId: self::USER_ID)))
            ->assertOk()
            ->assertJsonPath('answer', 'Я помогаю только с подбором товаров для аренды.')
            ->assertJsonPath('products', [])
            ->assertJsonPath('extracted_filters', [])
            ->assertJsonStructure(['conversation_id', 'answer', 'extracted_filters', 'products']);

        self::assertSame([], $index->queries);
    }

    #[Test]
    public function chat_returns_products_from_the_index_with_db_fields_and_a_link(): void
    {
        $storeId = (string) Str::uuid7();

        $intent = new QueryIntent(
            isRelevant: true,
            refusal: null,
            searchQuery: new SearchQuery(
                storeId: $storeId,
                text: 'дрель',
                limit: 10,
                minSimilarity: 0.2,
                priceMin: 1000,
                priceMax: 5000,
            ),
        );

        $llm = new FakeLlmClient($intent, 'Подойдёт эта дрель.');
        $index = new FakeProductIndex([
            new ProductMatch(
                productId: '33333333-3333-4333-8333-333333333333',
                name: 'Дрель',
                pricePerHour: 1500,
                depositAmount: 5000,
                similarity: 0.91,
                storeId: $storeId,
                description: 'Аккумуляторная дрель',
                available: true,
            ),
        ]);

        $this->app->instance(\App\Recommendation\Contracts\LlmClient::class, $llm);
        $this->app->instance(\App\Recommendation\Contracts\ProductIndex::class, $index);

        $response = $this->postJson('/recommendations/chat', [
            'message' => 'Нужна дрель до 50 евро в час',
            'store_id' => $storeId,
            'limit' => 7,
        ], $this->headers($this->tokenFor(Role::CUSTOMER, userId: self::USER_ID)));

        $response->assertOk()
            ->assertJsonPath('answer', 'Подойдёт эта дрель.')
            ->assertJsonPath('extracted_filters.price_min', 1000)
            ->assertJsonPath('extracted_filters.price_max', 5000)
            ->assertJsonPath('products.0.product_id', '33333333-3333-4333-8333-333333333333')
            ->assertJsonPath('products.0.store_id', $storeId)
            ->assertJsonPath('products.0.name', 'Дрель')
            ->assertJsonPath('products.0.description', 'Аккумуляторная дрель')
            ->assertJsonPath('products.0.price_per_hour', 1500)
            ->assertJsonPath('products.0.deposit_amount', 5000)
            ->assertJsonPath('products.0.available', true)
            ->assertJsonPath(
                'products.0.link',
                'https://rentify.test/products/33333333-3333-4333-8333-333333333333',
            )
            ->assertJsonMissingPath('products.0.is_active');

        self::assertTrue(Str::isUuid((string) $response->json('conversation_id')));
        self::assertCount(1, $index->queries);
        self::assertSame(7, $index->queries[0]->limit);
        self::assertSame($storeId, $index->queries[0]->storeId);
    }

    #[Test]
    public function uppercase_uuid_values_are_normalized_across_follow_up_messages(): void
    {
        $storeId = strtoupper((string) Str::uuid7());
        $llm = new FakeLlmClient(new QueryIntent(
            isRelevant: true,
            refusal: null,
            searchQuery: new SearchQuery($storeId, 'дрель', 5, 0.4),
        ));
        $index = new FakeProductIndex();

        $this->app->instance(\App\Recommendation\Contracts\LlmClient::class, $llm);
        $this->app->instance(\App\Recommendation\Contracts\ProductIndex::class, $index);

        $headers = $this->headers($this->tokenFor(Role::CUSTOMER, userId: self::USER_ID));

        $first = $this->postJson('/recommendations/chat', [
            'message' => 'Нужна дрель',
            'store_id' => $storeId,
        ], $headers)->assertOk();

        $conversationId = (string) $first->json('conversation_id');

        $this->postJson('/recommendations/chat', [
            'message' => 'А подешевле?',
            'store_id' => $storeId,
            'conversation_id' => strtoupper($conversationId),
        ], $headers)
            ->assertOk()
            ->assertJsonPath('conversation_id', $conversationId);

        self::assertCount(2, $index->queries);
        self::assertSame(strtolower($storeId), $index->queries[0]->storeId);
        self::assertSame(strtolower($storeId), $index->queries[1]->storeId);
    }

    #[Test]
    public function chat_is_rate_limited_per_user(): void
    {
        config(['recommendation.chat_rate_limit' => 1]);

        $llm = new FakeLlmClient(new QueryIntent(
            isRelevant: false,
            refusal: 'Я помогаю только с подбором товаров для аренды.',
            searchQuery: null,
        ));
        $this->app->instance(\App\Recommendation\Contracts\LlmClient::class, $llm);
        $this->app->instance(\App\Recommendation\Contracts\ProductIndex::class, new FakeProductIndex());

        $payload = [
            'message' => 'Расскажи рецепт борща',
            'store_id' => (string) Str::uuid7(),
        ];
        $headers = $this->headers($this->tokenFor(Role::CUSTOMER, userId: self::USER_ID));

        $this->postJson('/recommendations/chat', $payload, $headers)->assertOk();
        $this->postJson('/recommendations/chat', $payload, $headers)->assertStatus(429);

        $otherHeaders = $this->headers($this->tokenFor(
            Role::CUSTOMER,
            userId: '22222222-2222-4222-8222-222222222222',
        ));

        $this->postJson('/recommendations/chat', $payload, $otherHeaders)->assertOk();
    }

    #[Test]
    public function conversation_history_is_visible_only_to_its_owner(): void
    {
        $conversations = $this->app->make(ConversationService::class);
        $conversation = $conversations->create(self::USER_ID, (string) Str::uuid7());
        $conversations->append($conversation, 'user', 'Нужна дрель');

        $this->getJson(
            '/recommendations/conversations/' . $conversation->id,
            $this->headers($this->tokenFor(Role::CUSTOMER, userId: self::USER_ID)),
        )
            ->assertOk()
            ->assertJsonPath('conversation_id', $conversation->id)
            ->assertJsonCount(1, 'messages')
            ->assertJsonPath('messages.0.content', 'Нужна дрель');
    }

    #[Test]
    public function another_users_conversation_returns_404_for_show_and_delete(): void
    {
        $conversations = $this->app->make(ConversationService::class);
        $conversation = $conversations->create((string) Str::uuid7(), (string) Str::uuid7());
        $conversations->append($conversation, 'user', 'Секрет');

        $headers = $this->headers($this->tokenFor(Role::CUSTOMER, userId: self::USER_ID));

        $this->getJson('/recommendations/conversations/' . $conversation->id, $headers)
            ->assertNotFound();

        $this->deleteJson('/recommendations/conversations/' . $conversation->id, [], $headers)
            ->assertNotFound();

        self::assertNotNull(Conversation::query()->find($conversation->id));
    }

    #[Test]
    public function an_owner_can_delete_a_conversation(): void
    {
        $conversations = $this->app->make(ConversationService::class);
        $conversation = $conversations->create(self::USER_ID, (string) Str::uuid7());
        $conversations->append($conversation, 'user', 'Нужна дрель');

        $this->deleteJson(
            '/recommendations/conversations/' . $conversation->id,
            [],
            $this->headers($this->tokenFor(Role::CUSTOMER, userId: self::USER_ID)),
        )->assertNoContent();

        self::assertNull(Conversation::query()->find($conversation->id));
    }

    #[Test]
    public function reindex_is_forbidden_for_non_admins(): void
    {
        Queue::fake();

        $this->postJson(
            '/recommendations/reindex',
            [],
            $this->headers($this->tokenFor(Role::CUSTOMER, userId: self::USER_ID)),
        )->assertForbidden();

        Queue::assertNothingPushed();
    }

    #[Test]
    public function an_admin_can_queue_a_reindex_job(): void
    {
        Queue::fake();

        $this->postJson(
            '/recommendations/reindex',
            [],
            $this->headers($this->tokenFor(Role::ADMIN, userId: self::USER_ID)),
        )
            ->assertStatus(202)
            ->assertJsonPath('status', 'queued');

        Queue::assertPushed(ReindexProductIndex::class);
    }

    #[Test]
    public function health_reports_database_index_count_and_rabbitmq(): void
    {
        $probe = new FakeRabbitMqProbe();
        $this->app->instance(RabbitMqProbe::class, $probe);

        ProductProjection::query()->create([
            'product_id' => (string) Str::uuid7(),
            'store_id' => (string) Str::uuid7(),
            'name' => 'Дрель',
            'description' => null,
            'price_per_hour' => 1500,
            'deposit_amount' => 5000,
            'is_active' => true,
            'available' => true,
            'search_text' => 'Дрель',
            'source_updated_at' => now(),
        ]);

        $this->getJson('/recommendations/health')
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('checks.database.ok', true)
            ->assertJsonPath('checks.index.ok', true)
            ->assertJsonPath('checks.index.count', 1)
            ->assertJsonPath('checks.rabbitmq.ok', true);

        self::assertSame(1, $probe->calls);
    }

    #[Test]
    public function health_returns_503_when_a_dependency_is_down(): void
    {
        $this->app->instance(RabbitMqProbe::class, new FakeRabbitMqProbe(fail: true));

        $this->getJson('/recommendations/health')
            ->assertStatus(503)
            ->assertJsonPath('status', 'degraded')
            ->assertJsonPath('checks.rabbitmq.ok', false);
    }
}
