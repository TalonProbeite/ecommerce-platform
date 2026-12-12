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
    public function explain_uses_only_the_given_products_and_returns_the_agent_text(): void
    {
        ExplainAgent::fake(['Подойдут Drill за 15.00 EUR в час и Hammer Drill за 17.00 EUR в час.']);

        $answer = $this->client()->explain(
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

        self::assertSame('Подойдут Drill за 15.00 EUR в час и Hammer Drill за 17.00 EUR в час.', $answer);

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
