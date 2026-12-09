<?php

declare(strict_types=1);


namespace App\Recommendation\Contracts;

interface LlmClient
{
    /** @param list<ChatMessage> $history */
    public function analyze(array $history, string $message): QueryIntent;

    /** @param list<ProductMatch> $products */
    public function explain(QueryIntent $intent, array $products): string;
}