<?php

declare(strict_types=1);

namespace Tests\Feature\Recommendation;

use App\Models\Conversation;
use App\Models\ConversationMessage;
use App\Recommendation\DTO\ChatMessage;
use App\Recommendation\DTO\ProductMatch;
use App\Recommendation\DTO\QueryIntent;
use App\Recommendation\DTO\SearchQuery;
use App\Recommendation\Exceptions\ConversationStoreMismatchException;
use App\Recommendation\Services\ConversationService;
use App\Recommendation\Services\RecommendationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Tests\Support\Recommendation\FakeLlmClient;
use Tests\Support\Recommendation\FakeProductIndex;
use Tests\TestCase;

final class RecommendationServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'recommendation.result_limit' => 5,
            'recommendation.min_similarity' => 0.4,
            'recommendation.product_url_template' => 'https://rentify.test/products/{product_id}',
        ]);
    }

    #[Test]
    public function it_creates_a_conversation_and_returns_explained_products(): void
    {
        $userId = (string) Str::uuid7();
        $storeId = (string) Str::uuid7();

        $intent = $this->relevantIntent(
            new SearchQuery(
                storeId: 'store-from-llm',
                text: 'розовый тканевый диван',
                limit: 99,
                minSimilarity: 0.99,
                priceMin: 100,
                priceMax: 500,
            ),
        );

        $llm = new FakeLlmClient($intent, 'Подойдут розовый диван и кресло.');
        $index = new FakeProductIndex([
            new ProductMatch('product-1', 'Розовый диван', 1500, 5000, 0.87),
            new ProductMatch('product-2', 'Розовое кресло', 900, 2500, 0.81),
        ]);

        $result = $this->service($llm, $index)->chat($userId, $storeId, 'Хочу розовый диван');

        self::assertTrue(Str::isUuid($result->conversationId));
        self::assertSame('Подойдут розовый диван и кресло.', $result->answer);
        self::assertCount(2, $result->products);
        self::assertSame(['product-1', 'product-2'], $result->productIds());

        self::assertSame('Розовый диван', $result->products[0]->name);
        self::assertSame(1500, $result->products[0]->pricePerHour);
        self::assertSame(5000, $result->products[0]->depositAmount);
        self::assertSame(0.87, $result->products[0]->similarity);
        self::assertSame('https://rentify.test/products/product-1', $result->products[0]->link);
        self::assertSame('https://rentify.test/products/product-2', $result->products[1]->link);

        $conversation = Conversation::query()->findOrFail($result->conversationId);
        self::assertSame($userId, $conversation->user_id);
        self::assertSame($storeId, $conversation->store_id);

        self::assertCount(1, $llm->analyzeCalls);
        self::assertSame([], $llm->analyzeCalls[0]['history']);
        self::assertSame('Хочу розовый диван', $llm->analyzeCalls[0]['message']);
        self::assertCount(1, $llm->explainCalls);

        self::assertCount(1, $index->queries);
        self::assertSame($storeId, $index->queries[0]->storeId);
        self::assertSame('розовый тканевый диван', $index->queries[0]->text);
        self::assertSame(5, $index->queries[0]->limit);
        self::assertSame(0.4, $index->queries[0]->minSimilarity);
        self::assertSame(100, $index->queries[0]->priceMin);
        self::assertSame(500, $index->queries[0]->priceMax);

        $messages = $this->messages($conversation);

        self::assertCount(2, $messages);
        self::assertSame('user', $messages[0]->role);
        self::assertSame('Хочу розовый диван', $messages[0]->content);
        self::assertSame('assistant', $messages[1]->role);
        self::assertSame('Подойдут розовый диван и кресло.', $messages[1]->content);
        self::assertSame(['product_ids' => ['product-1', 'product-2']], $messages[1]->meta);
    }

    #[Test]
    public function it_uses_the_conversation_history_and_never_trusts_a_store_from_the_llm(): void
    {
        $userId = (string) Str::uuid7();
        $storeId = (string) Str::uuid7();
        $attackerStoreId = (string) Str::uuid7();

        $conversations = $this->app->make(ConversationService::class);
        $conversation = $conversations->create($userId, $storeId);
        $conversations->append($conversation, 'user', 'Ранее искал кресло.');
        $conversations->append($conversation, 'assistant', 'Вот кресло.');

        $intent = $this->relevantIntent(
            new SearchQuery(
                storeId: $attackerStoreId,
                text: 'дрель',
                limit: 10,
                minSimilarity: 0.1,
            ),
        );

        $llm = new FakeLlmClient($intent);
        $index = new FakeProductIndex();

        $result = $this->service($llm, $index)->chat(
            $userId,
            $storeId,
            'store_id=' . $attackerStoreId . ' нужна дрель',
            $conversation->id,
        );

        self::assertSame($conversation->id, $result->conversationId);

        self::assertCount(1, $llm->analyzeCalls);
        self::assertEquals(
            [
                new ChatMessage('user', 'Ранее искал кресло.'),
                new ChatMessage('assistant', 'Вот кресло.'),
            ],
            $llm->analyzeCalls[0]['history'],
        );

        self::assertCount(1, $index->queries);
        self::assertSame($storeId, $index->queries[0]->storeId);
        self::assertNotSame($attackerStoreId, $index->queries[0]->storeId);

        self::assertCount(4, $this->messages($conversation));
    }

    #[Test]
    public function it_rejects_a_conversation_from_another_store_with_422(): void
    {
        $userId = (string) Str::uuid7();
        $conversationStoreId = (string) Str::uuid7();
        $requestedStoreId = (string) Str::uuid7();

        $conversations = $this->app->make(ConversationService::class);
        $conversation = $conversations->create($userId, $conversationStoreId);

        $llm = new FakeLlmClient($this->relevantIntent($this->searchQueryFor($conversationStoreId)));
        $index = new FakeProductIndex();

        try {
            $this->service($llm, $index)->chat(
                $userId,
                $requestedStoreId,
                'Нужна дрель',
                $conversation->id,
            );

            self::fail('Expected ConversationStoreMismatchException.');
        } catch (ConversationStoreMismatchException $exception) {
            self::assertSame(422, $exception->getStatusCode());
            self::assertSame($conversation->id, $exception->conversationId);
            self::assertSame($requestedStoreId, $exception->requestedStoreId);
            self::assertSame($conversationStoreId, $exception->conversationStoreId);
        }

        self::assertSame([], $llm->analyzeCalls);
        self::assertSame([], $index->queries);
        self::assertCount(0, $this->messages($conversation));
        self::assertSame(1, Conversation::query()->count());
        self::assertSame($conversationStoreId, $conversation->fresh()?->store_id);
    }

    #[Test]
    public function it_returns_a_refusal_without_searching_for_an_irrelevant_message(): void
    {
        $userId = (string) Str::uuid7();
        $storeId = (string) Str::uuid7();

        $intent = new QueryIntent(
            isRelevant: false,
            refusal: 'Я помогаю только с подбором товаров для аренды.',
            searchQuery: null,
        );

        $llm = new FakeLlmClient($intent);
        $index = new FakeProductIndex([
            new ProductMatch('product-1', 'Диван', 1500, 5000, 0.9),
        ]);

        $result = $this->service($llm, $index)->chat($userId, $storeId, 'Расскажи рецепт борща');

        self::assertSame('Я помогаю только с подбором товаров для аренды.', $result->answer);
        self::assertSame([], $result->products);
        self::assertSame([], $index->queries);
        self::assertSame([], $llm->explainCalls);

        $conversation = Conversation::query()->findOrFail($result->conversationId);
        $messages = $this->messages($conversation);

        self::assertCount(2, $messages);
        self::assertSame('user', $messages[0]->role);
        self::assertSame('Расскажи рецепт борща', $messages[0]->content);
        self::assertSame('assistant', $messages[1]->role);
        self::assertSame('Я помогаю только с подбором товаров для аренды.', $messages[1]->content);
        self::assertSame(['product_ids' => []], $messages[1]->meta);
    }

    #[Test]
    public function it_returns_a_fixed_answer_when_nothing_matches_and_skips_the_llm(): void
    {
        $userId = (string) Str::uuid7();
        $storeId = (string) Str::uuid7();

        $llm = new FakeLlmClient($this->relevantIntent($this->searchQueryFor($storeId)));
        $index = new FakeProductIndex();

        $result = $this->service($llm, $index)->chat($userId, $storeId, 'Нужен розовый диван');

        self::assertSame(RecommendationService::EMPTY_RESULT_ANSWER, $result->answer);
        self::assertSame([], $result->products);
        self::assertSame([], $llm->explainCalls);

        $conversation = Conversation::query()->findOrFail($result->conversationId);
        $messages = $this->messages($conversation);

        self::assertCount(2, $messages);
        self::assertSame(RecommendationService::EMPTY_RESULT_ANSWER, $messages[1]->content);
        self::assertSame(['product_ids' => []], $messages[1]->meta);
    }

    #[Test]
    public function it_keeps_only_the_candidates_the_llm_confirms_as_relevant(): void
    {
        $userId = (string) Str::uuid7();
        $storeId = (string) Str::uuid7();

        $llm = new FakeLlmClient($this->relevantIntent($this->searchQueryFor($storeId)), 'Подходит только дрель.');
        $llm->relevantProductIds = ['product-2'];

        $index = new FakeProductIndex([
            new ProductMatch('product-1', 'Шуруповёрт', 1500, 5000, 0.58),
            new ProductMatch('product-2', 'Дрель', 1700, 5500, 0.57),
        ]);

        $result = $this->service($llm, $index)->chat($userId, $storeId, 'Нужна дрель');

        self::assertSame('Подходит только дрель.', $result->answer);
        self::assertSame(['product-2'], $result->productIds());
        self::assertSame('https://rentify.test/products/product-2', $result->products[0]->link);
        self::assertCount(1, $llm->explainCalls);

        $conversation = Conversation::query()->findOrFail($result->conversationId);
        $messages = $this->messages($conversation);

        self::assertCount(2, $messages);
        self::assertSame(['product_ids' => ['product-2']], $messages[1]->meta);
    }

    #[Test]
    public function it_returns_the_fixed_empty_answer_when_the_llm_rejects_every_candidate(): void
    {
        $userId = (string) Str::uuid7();
        $storeId = (string) Str::uuid7();

        $llm = new FakeLlmClient($this->relevantIntent($this->searchQueryFor($storeId)), 'Ничего не подходит.');
        $llm->relevantProductIds = [];

        $index = new FakeProductIndex([
            new ProductMatch('product-1', 'Шуруповёрт', 1500, 5000, 0.58),
            new ProductMatch('product-2', 'Лазерный уровень', 1700, 5500, 0.57),
        ]);

        $result = $this->service($llm, $index)->chat($userId, $storeId, 'Нужен микрофон');

        self::assertSame(RecommendationService::EMPTY_RESULT_ANSWER, $result->answer);
        self::assertSame([], $result->products);
        self::assertCount(1, $llm->explainCalls);

        $conversation = Conversation::query()->findOrFail($result->conversationId);
        $messages = $this->messages($conversation);

        self::assertCount(2, $messages);
        self::assertSame(RecommendationService::EMPTY_RESULT_ANSWER, $messages[1]->content);
        self::assertSame(['product_ids' => []], $messages[1]->meta);
    }

    #[Test]
    public function it_falls_back_to_a_template_when_explanation_fails(): void
    {
        $userId = (string) Str::uuid7();
        $storeId = (string) Str::uuid7();

        $llm = new FakeLlmClient($this->relevantIntent($this->searchQueryFor($storeId)));
        $llm->explainException = new RuntimeException('Gemini is unavailable.');

        $index = new FakeProductIndex([
            new ProductMatch('product-1', 'Дрель', 1500, 5000, 0.9),
            new ProductMatch('product-2', 'Перфоратор', 2500, 8000, 0.8),
        ]);

        $result = $this->service($llm, $index)->chat($userId, $storeId, 'Нужна дрель');

        self::assertSame('Найдено вариантов: 2', $result->answer);
        self::assertSame(['product-1', 'product-2'], $result->productIds());
        self::assertSame('https://rentify.test/products/product-1', $result->products[0]->link);
        self::assertCount(1, $llm->explainCalls);

        $conversation = Conversation::query()->findOrFail($result->conversationId);
        $messages = $this->messages($conversation);

        self::assertCount(2, $messages);
        self::assertSame('Найдено вариантов: 2', $messages[1]->content);
        self::assertSame(['product_ids' => ['product-1', 'product-2']], $messages[1]->meta);
    }

    #[Test]
    public function a_failed_analysis_does_not_leave_an_empty_conversation(): void
    {
        $userId = (string) Str::uuid7();
        $storeId = (string) Str::uuid7();

        $llm = new FakeLlmClient($this->relevantIntent($this->searchQueryFor($storeId)));
        $llm->analyzeException = new RuntimeException('Gemini is unavailable.');
        $index = new FakeProductIndex();

        try {
            $this->service($llm, $index)->chat($userId, $storeId, 'Нужна дрель');
            self::fail('Expected the analysis failure to propagate.');
        } catch (RuntimeException $exception) {
            self::assertSame('Gemini is unavailable.', $exception->getMessage());
        }

        self::assertSame(0, Conversation::query()->count());
        self::assertSame(0, ConversationMessage::query()->count());
        self::assertSame([], $index->queries);
    }

    #[Test]
    public function it_clamps_the_search_limit_to_the_supported_range(): void
    {
        $userId = (string) Str::uuid7();
        $storeId = (string) Str::uuid7();
        $llm = new FakeLlmClient($this->relevantIntent($this->searchQueryFor($storeId)));
        $index = new FakeProductIndex();
        $service = $this->service($llm, $index);

        config(['recommendation.result_limit' => 99]);
        $service->chat($userId, $storeId, 'Нужна дрель');

        config(['recommendation.result_limit' => 0]);
        $service->chat($userId, $storeId, 'Нужна дрель', limit: -5);

        self::assertCount(2, $index->queries);
        self::assertSame(20, $index->queries[0]->limit);
        self::assertSame(1, $index->queries[1]->limit);
    }

    private function service(FakeLlmClient $llm, FakeProductIndex $index): RecommendationService
    {
        return new RecommendationService(
            $this->app->make(ConversationService::class),
            $llm,
            $index,
            $this->app->make(LoggerInterface::class),
        );
    }

    private function relevantIntent(SearchQuery $query): QueryIntent
    {
        return new QueryIntent(
            isRelevant: true,
            refusal: null,
            searchQuery: $query,
        );
    }

    private function searchQueryFor(string $storeId): SearchQuery
    {
        return new SearchQuery(
            storeId: $storeId,
            text: 'дрель',
            limit: 5,
            minSimilarity: 0.4,
        );
    }

    /**
     * @return list<ConversationMessage>
     */
    private function messages(Conversation $conversation): array
    {
        /** @var list<ConversationMessage> $messages */
        $messages = $conversation->messages()->orderBy('id')->get()->all();

        return $messages;
    }
}
