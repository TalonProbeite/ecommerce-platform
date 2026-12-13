<?php

declare(strict_types=1);

namespace Tests\Support\Recommendation;

use App\Recommendation\Contracts\LlmClient;
use App\Recommendation\DTO\ChatMessage;
use App\Recommendation\DTO\ProductMatch;
use App\Recommendation\DTO\QueryIntent;
use Throwable;

final class FakeLlmClient implements LlmClient
{
    /**
     * @var list<array{history: list<ChatMessage>, message: string}>
     */
    public array $analyzeCalls = [];

    /**
     * @var list<array{intent: QueryIntent, products: list<ProductMatch>}>
     */
    public array $explainCalls = [];

    public ?Throwable $explainException = null;

    public function __construct(
        public QueryIntent $intent,
        public string $explanation = 'Подходящие товары найдены.',
    ) {
    }

    /**
     * @param  list<ChatMessage>  $history
     */
    public function analyze(array $history, string $message, string $storeId = ''): QueryIntent
    {
        $this->analyzeCalls[] = [
            'history' => $history,
            'message' => $message,
        ];

        return $this->intent;
    }

    /**
     * @param  list<ProductMatch>  $products
     */
    public function explain(QueryIntent $intent, array $products): string
    {
        $this->explainCalls[] = [
            'intent' => $intent,
            'products' => $products,
        ];

        if ($this->explainException !== null) {
            throw $this->explainException;
        }

        return $this->explanation;
    }
}
