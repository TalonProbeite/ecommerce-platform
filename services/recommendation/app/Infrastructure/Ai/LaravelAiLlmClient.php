<?php

declare(strict_types=1);

namespace App\Infrastructure\Ai;

use App\Infrastructure\Ai\Agents\ExplainAgent;
use App\Infrastructure\Ai\Agents\IntentAgent;
use App\Recommendation\Contracts\LlmClient;
use App\Recommendation\DTO\ChatMessage;
use App\Recommendation\DTO\ProductMatch;
use App\Recommendation\DTO\QueryIntent;
use App\Recommendation\DTO\SearchQuery;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Messages\MessageRole;

final class LaravelAiLlmClient implements LlmClient
{
    private const DEFAULT_REFUSAL = 'Извините, я помогаю только с подбором товаров для аренды из каталога. Опишите, какой товар вам нужен.';

    public function __construct(
        private readonly AiCallRunner $calls,
    ) {
    }

    /**
     * @param  list<ChatMessage>  $history
     */
    public function analyze(array $history, string $message, string $storeId = ''): QueryIntent
    {
        $response = $this->calls->run(function () use ($history, $message) {
            $agent = IntentAgent::make();

            if ($history !== []) {
                $agent = $agent->withMessages($this->toMessages($history));
            }

            return $agent->prompt($message);
        }, 'analyze');

        /** @var \Laravel\Ai\Responses\StructuredAgentResponse $response */
        return $this->toQueryIntent($response->structured, $message, $storeId);
    }

    /**
     * @param  list<ProductMatch>  $products
     */
    public function explain(QueryIntent $intent, array $products): string
    {
        $response = $this->calls->run(
            fn (): \Laravel\Ai\Responses\AgentResponse => ExplainAgent::make()->prompt(
                $this->explainPrompt($intent, $products),
            ),
            'explain',
        );

        return trim($response->text);
    }

    /**
     * @param  array<array-key, mixed>  $structured
     */
    private function toQueryIntent(array $structured, string $message, string $storeId): QueryIntent
    {
        $isRelevant = filter_var($structured['is_relevant'] ?? false, FILTER_VALIDATE_BOOLEAN);

        if (! $isRelevant) {
            return new QueryIntent(
                isRelevant: false,
                refusal: $this->nonEmptyString($structured['refusal'] ?? null) ?? self::DEFAULT_REFUSAL,
                searchQuery: null,
            );
        }

        $text = $this->nonEmptyString($structured['search_query'] ?? null) ?? trim($message);
        $filters = is_array($structured['filters'] ?? null) ? $structured['filters'] : [];

        return new QueryIntent(
            isRelevant: true,
            refusal: null,
            searchQuery: new SearchQuery(
                storeId: $storeId,
                text: $text,
                limit: (int) config('recommendation.result_limit', 5),
                minSimilarity: (float) config('recommendation.min_similarity', 0.4),
                priceMin: $this->nonNegativeInt($filters['price_min'] ?? null),
                priceMax: $this->nonNegativeInt($filters['price_max'] ?? null),
            ),
        );
    }

    /**
     * @param  list<ChatMessage>  $history
     * @return list<Message>
     */
    private function toMessages(array $history): array
    {
        $messages = [];

        foreach ($history as $entry) {
            $role = match ($entry->role) {
                'assistant' => MessageRole::Assistant,
                'user' => MessageRole::User,
                default => null,
            };

            if ($role === null) {
                continue;
            }

            $messages[] = new Message($role, $entry->content);
        }

        return $messages;
    }

    /**
     * @param  list<ProductMatch>  $products
     */
    private function explainPrompt(QueryIntent $intent, array $products): string
    {
        $lines = [];

        foreach ($products as $index => $product) {
            $lines[] = sprintf(
                '%d. %s — %s EUR/час',
                $index + 1,
                $this->singleLine($product->name),
                $this->formatPrice($product->pricePerHour),
            );
        }

        $parts = [];

        $query = $intent->searchQuery?->text;

        if (is_string($query) && trim($query) !== '') {
            $parts[] = 'Запрос пользователя: ' . trim($query);
        }

        $parts[] = $lines === []
            ? 'Найденные товары: нет.'
            : "Найденные товары:\n" . implode("\n", $lines);

        return implode("\n\n", $parts);
    }

    private function nonEmptyString(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }

    private function nonNegativeInt(mixed $value): ?int
    {
        if (! is_int($value) && ! (is_string($value) && is_numeric($value))) {
            return null;
        }

        return max(0, (int) $value);
    }

    private function singleLine(string $value): string
    {
        return trim((string) preg_replace('/\s+/', ' ', $value));
    }

    private function formatPrice(int $minorUnits): string
    {
        return number_format($minorUnits / 100, 2, '.', '');
    }
}
