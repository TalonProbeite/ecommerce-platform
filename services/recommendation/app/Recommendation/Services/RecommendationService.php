<?php

declare(strict_types=1);

namespace App\Recommendation\Services;

use App\Models\Conversation;
use App\Recommendation\Contracts\LlmClient;
use App\Recommendation\Contracts\ProductIndex;
use App\Recommendation\DTO\ChatResult;
use App\Recommendation\DTO\Explanation;
use App\Recommendation\DTO\ProductMatch;
use App\Recommendation\DTO\QueryIntent;
use App\Recommendation\DTO\SearchQuery;
use App\Recommendation\Exceptions\ConversationStoreMismatchException;
use Illuminate\Support\Str;
use Psr\Log\LoggerInterface;
use Throwable;

final class RecommendationService
{
    public const EMPTY_RESULT_ANSWER = 'Точного совпадения не найдено, попробуйте уточнить запрос';

    private const MAX_RESULT_LIMIT = 20;

    public function __construct(
        private readonly ConversationService $conversations,
        private readonly LlmClient $llm,
        private readonly ProductIndex $index,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function chat(
        string $userId,
        string $storeId,
        string $message,
        ?string $conversationId = null,
        ?int $limit = null,
    ): ChatResult {
        $storeId = Str::lower($storeId);
        $conversationId = $conversationId === null ? null : Str::lower($conversationId);

        $conversation = $conversationId === null
            ? null
            : $this->conversations->findActive($userId, $conversationId);

        if ($conversation !== null && $conversation->store_id !== $storeId) {
            throw new ConversationStoreMismatchException(
                conversationId: $conversation->id,
                requestedStoreId: $storeId,
                conversationStoreId: $conversation->store_id,
            );
        }

        $history = $conversation === null
            ? []
            : $this->conversations->recentHistory($conversation);
        $intent = $this->llm->analyze($history, $message, $storeId);

        if (! $intent->isRelevant) {
            $answer = $intent->refusal ?? '';

            return $this->complete($conversation, $userId, $storeId, $message, $answer, [], []);
        }

        $matches = $this->index->search(
            $this->searchQuery($storeId, $intent, $message, $limit),
        );

        $filters = $this->extractedFilters($intent);

        if ($matches === []) {
            return $this->complete(
                $conversation,
                $userId,
                $storeId,
                $message,
                self::EMPTY_RESULT_ANSWER,
                [],
                $filters,
            );
        }

        $explanation = $this->explain($intent, $matches);

        if ($explanation === null) {
            return $this->complete(
                $conversation,
                $userId,
                $storeId,
                $message,
                sprintf('Найдено вариантов: %d', count($matches)),
                $this->withProductLinks($matches),
                $filters,
            );
        }

        $matches = $this->selectRelevant($matches, $explanation);

        if ($matches === []) {
            return $this->complete(
                $conversation,
                $userId,
                $storeId,
                $message,
                self::EMPTY_RESULT_ANSWER,
                [],
                $filters,
            );
        }

        return $this->complete(
            $conversation,
            $userId,
            $storeId,
            $message,
            $explanation->answer,
            $this->withProductLinks($matches),
            $filters,
        );
    }

    private function searchQuery(
        string $storeId,
        QueryIntent $intent,
        string $message,
        ?int $limit,
    ): SearchQuery {
        $query = $intent->searchQuery;
        $text = $query?->text;

        if ($text === null || trim($text) === '') {
            $text = trim($message);
        }

        $effectiveLimit = $limit ?? (int) config('recommendation.result_limit', 5);

        return new SearchQuery(
            storeId: $storeId,
            text: $text,
            limit: max(1, min(self::MAX_RESULT_LIMIT, $effectiveLimit)),
            minSimilarity: (float) config('recommendation.min_similarity', 0.4),
            priceMin: $query?->priceMin,
            priceMax: $query?->priceMax,
        );
    }

    /**
     * @return array{price_min?: int, price_max?: int}
     */
    private function extractedFilters(QueryIntent $intent): array
    {
        $filters = [];
        $query = $intent->searchQuery;

        if ($query?->priceMin !== null) {
            $filters['price_min'] = $query->priceMin;
        }

        if ($query?->priceMax !== null) {
            $filters['price_max'] = $query->priceMax;
        }

        return $filters;
    }

    /**
     * @param  list<ProductMatch>  $matches
     */
    private function explain(QueryIntent $intent, array $matches): ?Explanation
    {
        try {
            return $this->llm->explain($intent, $matches);
        } catch (Throwable $exception) {
            $this->logger->warning('Recommendation explanation failed.', [
                'exception_class' => $exception::class,
                'products_count' => count($matches),
            ]);

            return null;
        }
    }

    /**
     * Keeps only the candidates the LLM confirmed and preserves the index order.
     *
     * @param  list<ProductMatch>  $matches
     * @return list<ProductMatch>
     */
    private function selectRelevant(array $matches, Explanation $explanation): array
    {
        if ($explanation->productIds === []) {
            return [];
        }

        $selected = array_fill_keys($explanation->productIds, true);

        return array_values(array_filter(
            $matches,
            static fn (ProductMatch $match): bool => isset($selected[$match->productId]),
        ));
    }

    /**
     * @param  list<ProductMatch>  $matches
     * @return list<ProductMatch>
     */
    private function withProductLinks(array $matches): array
    {
        $template = (string) config('recommendation.product_url_template', '');

        return array_map(
            static fn (ProductMatch $match): ProductMatch => $match->withLink(
                str_replace('{product_id}', rawurlencode($match->productId), $template),
            ),
            $matches,
        );
    }

    /**
     * @param  list<ProductMatch>  $products
     * @param  array<string, int>  $extractedFilters
     */
    private function complete(
        ?Conversation $conversation,
        string $userId,
        string $storeId,
        string $message,
        string $answer,
        array $products,
        array $extractedFilters,
    ): ChatResult {
        $conversation ??= $this->conversations->create($userId, $storeId);

        $productIds = array_map(
            static fn (ProductMatch $product): string => $product->productId,
            $products,
        );

        $this->conversations->append($conversation, 'user', $message);
        $this->conversations->append($conversation, 'assistant', $answer, [
            'product_ids' => $productIds,
        ]);

        $this->logger->info('Recommendation chat completed.', [
            'conversation_id' => $conversation->id,
            'store_id' => $conversation->store_id,
            'message_length' => mb_strlen($message),
            'products_count' => count($products),
            'has_filters' => $extractedFilters !== [],
        ]);

        return new ChatResult(
            conversationId: $conversation->id,
            answer: $answer,
            products: $products,
            extractedFilters: $extractedFilters,
        );
    }
}
