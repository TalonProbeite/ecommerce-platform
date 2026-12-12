<?php

declare(strict_types=1);

namespace App\Recommendation\Contracts;

use App\Recommendation\DTO\ChatMessage;
use App\Recommendation\DTO\ProductMatch;
use App\Recommendation\DTO\QueryIntent;

interface LlmClient
{
    /** @param list<ChatMessage> $history */
    public function analyze(array $history, string $message, string $storeId = ''): QueryIntent;

    /** @param list<ProductMatch> $products */
    public function explain(QueryIntent $intent, array $products): string;
}
