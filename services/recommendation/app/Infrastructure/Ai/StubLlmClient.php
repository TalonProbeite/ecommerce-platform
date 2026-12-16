<?php

declare(strict_types=1);

namespace App\Infrastructure\Ai;

use App\Recommendation\Contracts\LlmClient;
use App\Recommendation\DTO\ChatMessage;
use App\Recommendation\DTO\Explanation;
use App\Recommendation\DTO\ProductMatch;
use App\Recommendation\DTO\QueryIntent;

final class StubLlmClient implements LlmClient
{
    /**
     * @param  list<ChatMessage>  $history
     */
    public function analyze(array $history, string $message, string $storeId = ''): QueryIntent
    {
        return new QueryIntent(
            isRelevant: false,
            refusal: 'Recommendation assistant is not configured yet.',
            searchQuery: null,
        );
    }

    /**
     * @param  list<ProductMatch>  $products
     */
    public function explain(QueryIntent $intent, array $products): Explanation
    {
        return new Explanation(answer: '', productIds: []);
    }
}
