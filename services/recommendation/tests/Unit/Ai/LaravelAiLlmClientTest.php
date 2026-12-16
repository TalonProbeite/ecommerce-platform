<?php

declare(strict_types=1);

namespace Tests\Unit\Ai;

use App\Infrastructure\Ai\Agents\ExplainAgent;
use App\Infrastructure\Ai\Agents\IntentAgent;
use App\Infrastructure\Ai\LaravelAiLlmClient;
use App\Recommendation\DTO\ChatMessage;
use App\Recommendation\DTO\ProductMatch;
use App\Recommendation\DTO\QueryIntent;
use App\Recommendation\DTO\SearchQuery;
use Illuminate\JsonSchema\JsonSchemaTypeFactory;
use Laravel\Ai\Exceptions\ProviderConnectionException;
use Laravel\Ai\Prompts\AgentPrompt;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

final class LaravelAiLlmClientTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'recommendation.llm_model' => 'test-chat-model',
            'recommendation.llm_timeout_seconds' => 12,
            'recommendation.result_limit' => 7,
            'recommendation.min_similarity' => 0.55,
        ]);
    }

    #[Test]
    public function a_relevant_message_is_mapped_to_a_search_query_with_filters(): void
    {
        IntentAgent::fake([[
            'is_relevant' => true,
            'refusal' => null,
            'search_query' => 'розовый тканевый диван в стиле минимализм',
            'filters' => [
                'price_min' => 10000,
                'price_max' => 50000,
            ],
        ]]);

        $intent = $this->client()->analyze(
            [
                new ChatMessage('user', 'Ищу диван'),
                new ChatMessage('assistant', 'Какой цвет и стиль вам нравятся?'),
            ],
            'Хочу розовый тканевый диван в стиле минимализм, до 500 евро в час',
            'store-1',
        );

        self::assertTrue($intent->isRelevant);
        self::assertNull($intent->refusal);
        self::assertNotNull($intent->searchQuery);
        self::assertSame('store-1', $intent->searchQuery->storeId);
        self::assertSame('розовый тканевый диван в стиле минимализм', $intent->searchQuery->text);
        self::assertSame(7, $intent->searchQuery->limit);
        self::assertSame(0.55, $intent->searchQuery->minSimilarity);
        self::assertSame(10000, $intent->searchQuery->priceMin);
        self::assertSame(50000, $intent->searchQuery->priceMax);

        IntentAgent::assertPrompted(function (AgentPrompt $prompt): bool {
            self::assertSame('test-chat-model', $prompt->model);
            self::assertSame(12, $prompt->timeout);
            self::assertNotNull($prompt->messages);
            self::assertCount(2, $prompt->messages);
            self::assertSame('user', $prompt->messages[0]->role->value);
            self::assertSame('Ищу диван', $prompt->messages[0]->content);

            return true;
        });
    }

    #[Test]
    public function an_irrelevant_message_returns_a_refusal_and_no_search_query(): void
    {
        IntentAgent::fake([[
            'is_relevant' => false,
            'refusal' => 'Я помогаю только с подбором товаров для аренды.',
            'search_query' => null,
            'filters' => null,
        ]]);

        $intent = $this->client()->analyze([], 'Напиши код для сортировки массива');

        self::assertFalse($intent->isRelevant);
        self::assertSame('Я помогаю только с подбором товаров для аренды.', $intent->refusal);
        self::assertNull($intent->searchQuery);
    }

    #[Test]
    public function an_irrelevant_message_without_refusal_gets_a_default_refusal(): void
    {
        IntentAgent::fake([[
            'is_relevant' => false,
            'refusal' => null,
            'search_query' => null,
            'filters' => null,
        ]]);

        $intent = $this->client()->analyze([], 'Расскажи рецепт борща');

        self::assertFalse($intent->isRelevant);
        self::assertNotNull($intent->refusal);
        self::assertNotSame('', $intent->refusal);
        self::assertNull($intent->searchQuery);
    }

    #[Test]
    public function an_empty_search_query_falls_back_to_the_user_message(): void
    {
        IntentAgent::fake([[
            'is_relevant' => true,
            'refusal' => null,
            'search_query' => '   ',
            'filters' => null,
        ]]);

        $intent = $this->client()->analyze([], '  нужна дрель  ');

        self::assertTrue($intent->isRelevant);
        self::assertNotNull($intent->searchQuery);
        self::assertSame('нужна дрель', $intent->searchQuery->text);
        self::assertNull($intent->searchQuery->priceMin);
        self::assertNull($intent->searchQuery->priceMax);
    }

    #[Test]
    public function negative_or_non_integer_price_filters_are_discarded(): void
    {
        IntentAgent::fake([[
            'is_relevant' => true,
            'refusal' => null,
            'search_query' => 'диван',
            'filters' => [
                'price_min' => -100,
                'price_max' => 'not-a-number',
            ],
        ]]);

        $intent = $this->client()->analyze([], 'Ищу диван');

        self::assertNotNull($intent->searchQuery);
        self::assertNull($intent->searchQuery->priceMin);
        self::assertNull($intent->searchQuery->priceMax);
    }

    #[Test]
    public function a_provider_exception_propagates_to_the_caller(): void
    {
        IntentAgent::fake(function (): never {
            throw new RuntimeException('Gemini is unavailable.');
        });

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Gemini is unavailable.');

        $this->client()->analyze([], 'Ищу диван');
    }

    #[Test]
    public function transient_provider_failures_are_retried_up_to_the_configured_limit(): void
    {
        config([
            'recommendation.ai_max_attempts' => 3,
            'recommendation.ai_retry_delay_ms' => 0,
        ]);

        $attempts = 0;

        IntentAgent::fake(function () use (&$attempts): array {
            $attempts++;

            if ($attempts < 3) {
                throw ProviderConnectionException::forProvider('gemini');
            }

            return [
                'is_relevant' => true,
                'refusal' => null,
                'search_query' => 'диван',
                'filters' => null,
            ];
        });

        $intent = $this->client()->analyze([], 'Ищу диван');

        self::assertTrue($intent->isRelevant);
        self::assertSame(3, $attempts);
        IntentAgent::assertPromptedTimes(3);
    }

    #[Test]
    public function retries_are_bounded_and_the_last_error_is_rethrown(): void
    {
        config([
            'recommendation.ai_max_attempts' => 2,
            'recommendation.ai_retry_delay_ms' => 0,
        ]);

        $attempts = 0;

        IntentAgent::fake(function () use (&$attempts): never {
            $attempts++;

            throw ProviderConnectionException::forProvider('gemini');
        });

        try {
            $this->client()->analyze([], 'Ищу диван');
            self::fail('Expected the provider exception to be rethrown.');
        } catch (ProviderConnectionException) {
            self::assertSame(2, $attempts);
            IntentAgent::assertPromptedTimes(2);
        }
    }

    #[Test]
    public function non_transient_failures_are_not_retried(): void
    {
        config([
            'recommendation.ai_max_attempts' => 3,
            'recommendation.ai_retry_delay_ms' => 0,
        ]);

        $attempts = 0;

        IntentAgent::fake(function () use (&$attempts): never {
            $attempts++;

            throw new RuntimeException('Invalid request.');
        });

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Invalid request.');

        try {
            $this->client()->analyze([], 'Ищу диван');
        } finally {
            self::assertSame(1, $attempts);
            IntentAgent::assertPromptedTimes(1);
        }
    }

    #[Test]
    public function conversation_history_does_not_leak_between_calls(): void
    {
        IntentAgent::fake([
            [
                'is_relevant' => true,
                'refusal' => null,
                'search_query' => 'диван',
                'filters' => null,
            ],
            [
                'is_relevant' => true,
                'refusal' => null,
                'search_query' => 'дрель',
                'filters' => null,
            ],
        ]);

        $client = $this->client();

        $client->analyze([new ChatMessage('user', 'Ищу диван')], 'Второе сообщение');
        $client->analyze([], 'Третий запрос');

        IntentAgent::assertPrompted(function (AgentPrompt $prompt): bool {
            if ($prompt->prompt !== 'Второе сообщение') {
                return false;
            }

            self::assertCount(1, $prompt->messages);

            return true;
        });

        IntentAgent::assertPrompted(function (AgentPrompt $prompt): bool {
            if ($prompt->prompt !== 'Третий запрос') {
                return false;
            }

            self::assertNull($prompt->messages);

            return true;
        });
    }

    #[Test]
    public function explain_uses_only_the_given_products_and_returns_the_agent_text(): void
    {
        ExplainAgent::fake([[
            'relevant_items' => [1, 2],
            'answer' => 'Подойдут Drill за 15.00 EUR в час и Hammer Drill за 17.00 EUR в час.',
        ]]);

        $explanation = $this->client()->explain(
            new QueryIntent(
                isRelevant: true,
                refusal: null,
                searchQuery: new SearchQuery('store-1', 'дрель', 5, 0.4),
            ),
            [
                new ProductMatch('product-1', 'Drill', 1500, 5000, 0.87),
                new ProductMatch('product-2', 'Hammer Drill', 1700, 5500, 0.82),
            ],
        );

        self::assertSame('Подойдут Drill за 15.00 EUR в час и Hammer Drill за 17.00 EUR в час.', $explanation->answer);
        self::assertSame(['product-1', 'product-2'], $explanation->productIds);

        ExplainAgent::assertPrompted(function (AgentPrompt $prompt): bool {
            self::assertStringContainsString('Drill', $prompt->prompt);
            self::assertStringContainsString('Hammer Drill', $prompt->prompt);
            self::assertStringContainsString('15.00 EUR', $prompt->prompt);
            self::assertStringContainsString('17.00 EUR', $prompt->prompt);
            self::assertStringNotContainsString('5000', $prompt->prompt);
            self::assertStringNotContainsString('0.87', $prompt->prompt);

            return true;
        });
    }

    #[Test]
    public function explain_ignores_positions_outside_the_candidate_list_and_duplicates(): void
    {
        ExplainAgent::fake([[
            'relevant_items' => [0, 2, 2, 9, '3', 'x', -1],
            'answer' => 'Подойдут вторая и третья модели.',
        ]]);

        $explanation = $this->client()->explain(
            new QueryIntent(
                isRelevant: true,
                refusal: null,
                searchQuery: new SearchQuery('store-1', 'дрель', 5, 0.4),
            ),
            [
                new ProductMatch('product-1', 'Drill', 1500, 5000, 0.87),
                new ProductMatch('product-2', 'Hammer Drill', 1700, 5500, 0.82),
                new ProductMatch('product-3', 'Rotary Hammer', 1900, 6000, 0.8),
            ],
        );

        self::assertSame(['product-2', 'product-3'], $explanation->productIds);
    }

    #[Test]
    public function explain_returns_no_products_when_the_agent_selects_none(): void
    {
        ExplainAgent::fake([[
            'relevant_items' => [],
            'answer' => 'Подходящих товаров не найдено.',
        ]]);

        $explanation = $this->client()->explain(
            new QueryIntent(
                isRelevant: true,
                refusal: null,
                searchQuery: new SearchQuery('store-1', 'микрофон', 5, 0.4),
            ),
            [
                new ProductMatch('product-1', 'Screwdriver', 1500, 5000, 0.58),
            ],
        );

        self::assertSame('Подходящих товаров не найдено.', $explanation->answer);
        self::assertSame([], $explanation->productIds);
    }

    #[Test]
    public function the_explain_schema_requires_positions_and_an_answer(): void
    {
        $factory = new JsonSchemaTypeFactory();
        $serialized = $factory->object((new ExplainAgent())->schema($factory))->toArray();

        self::assertSame(
            ['relevant_items', 'answer'],
            array_keys($serialized['properties']),
        );
        self::assertSame(['relevant_items', 'answer'], $serialized['required']);
        self::assertSame('array', $serialized['properties']['relevant_items']['type']);
        self::assertSame('integer', $serialized['properties']['relevant_items']['items']['type']);
    }

    #[Test]
    public function the_intent_schema_has_no_category_and_optional_price_filters(): void
    {
        $agent = new IntentAgent();
        $factory = new JsonSchemaTypeFactory();
        $schema = $agent->schema($factory);
        $serialized = $factory->object($schema)->toArray();

        self::assertSame(
            ['is_relevant', 'refusal', 'search_query', 'filters'],
            array_keys($serialized['properties']),
        );
        self::assertSame(['is_relevant'], $serialized['required']);
        self::assertSame(
            ['price_min', 'price_max'],
            array_keys($serialized['properties']['filters']['properties']),
        );
        self::assertArrayNotHasKey('category', $serialized['properties']['filters']['properties']);
    }

    private function client(): LaravelAiLlmClient
    {
        return $this->app->make(LaravelAiLlmClient::class);
    }
}
