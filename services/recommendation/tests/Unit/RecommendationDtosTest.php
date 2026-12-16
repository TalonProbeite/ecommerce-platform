<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Infrastructure\Ai\StubLlmClient;
use App\Infrastructure\Index\StubProductIndex;
use App\Recommendation\DTO\ChatMessage;
use App\Recommendation\DTO\ProductMatch;
use App\Recommendation\DTO\ProductSnapshot;
use App\Recommendation\DTO\QueryIntent;
use App\Recommendation\DTO\SearchQuery;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

class RecommendationDtosTest extends TestCase
{
    public function test_query_intent_exposes_analyze_result(): void
    {
        $query = new SearchQuery(
            storeId: 'store-1',
            text: 'pink sofa',
            limit: 5,
            minSimilarity: 0.4,
        );

        $intent = new QueryIntent(
            isRelevant: true,
            refusal: null,
            searchQuery: $query,
        );

        $this->assertTrue($intent->isRelevant);
        $this->assertNull($intent->refusal);
        $this->assertSame($query, $intent->searchQuery);
    }

    public function test_product_snapshot_carries_catalog_fields(): void
    {
        $occurredAt = new DateTimeImmutable('2026-12-12T10:00:00+00:00');

        $snapshot = new ProductSnapshot(
            productId: 'product-1',
            storeId: 'store-1',
            categoryId: 'category-1',
            name: 'Drill',
            description: 'Cordless drill',
            pricePerHour: 1500,
            depositAmount: 5000,
            isActive: true,
            sourceUpdatedAt: $occurredAt,
        );

        $this->assertSame('product-1', $snapshot->productId);
        $this->assertSame('store-1', $snapshot->storeId);
        $this->assertSame('category-1', $snapshot->categoryId);
        $this->assertSame('Drill', $snapshot->name);
        $this->assertSame('Cordless drill', $snapshot->description);
        $this->assertSame(1500, $snapshot->pricePerHour);
        $this->assertSame(5000, $snapshot->depositAmount);
        $this->assertTrue($snapshot->isActive);
        $this->assertSame($occurredAt, $snapshot->sourceUpdatedAt);
    }

    public function test_product_match_and_chat_message_carry_fields(): void
    {
        $match = new ProductMatch(
            productId: 'product-1',
            name: 'Drill',
            pricePerHour: 1500,
            depositAmount: 5000,
            similarity: 0.87,
        );

        $message = new ChatMessage(role: 'user', content: 'I need a drill.');

        $this->assertSame('product-1', $match->productId);
        $this->assertSame(0.87, $match->similarity);
        $this->assertSame('user', $message->role);
        $this->assertSame('I need a drill.', $message->content);
    }

    public function test_product_index_stub_returns_no_matches(): void
    {
        $index = new StubProductIndex();
        $index->upsert($this->snapshot());
        $index->setStock('product-1', true, new DateTimeImmutable());
        $index->delete('product-2', new DateTimeImmutable());
        $index->reindex();

        $this->assertSame([], $index->search(
            new SearchQuery(storeId: 'store-1', text: 'drill', limit: 5, minSimilarity: 0.4),
        ));
    }

    public function test_llm_client_stub_refuses_when_not_configured(): void
    {
        $llm = new StubLlmClient();

        $intent = $llm->analyze(
            [new ChatMessage(role: 'user', content: 'I need a drill.')],
            'I need a drill.',
        );

        $this->assertFalse($intent->isRelevant);
        $this->assertNotNull($intent->refusal);
        $this->assertNull($intent->searchQuery);

        $explanation = $llm->explain($intent, []);

        $this->assertSame('', $explanation->answer);
        $this->assertSame([], $explanation->productIds);
    }

    private function snapshot(): ProductSnapshot
    {
        return new ProductSnapshot(
            productId: 'product-1',
            storeId: 'store-1',
            categoryId: 'category-1',
            name: 'Drill',
            description: null,
            pricePerHour: 1500,
            depositAmount: 5000,
            isActive: true,
            sourceUpdatedAt: new DateTimeImmutable(),
        );
    }
}
