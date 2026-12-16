<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\ProductProjection;
use App\Recommendation\Contracts\ProductIndex;
use App\Recommendation\DTO\ProductSnapshot;
use App\Recommendation\DTO\SearchQuery;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Ai\Embeddings;
use Laravel\Ai\Exceptions\ProviderConnectionException;
use Laravel\Ai\Prompts\EmbeddingsPrompt;
use RuntimeException;
use Tests\TestCase;

class PgvectorProductIndexTest extends TestCase
{
    use RefreshDatabase;

    private ProductIndex $index;

    private int $embeddingCalls = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->index = $this->app->make(ProductIndex::class);
    }

    public function test_search_is_isolated_by_store(): void
    {
        $this->fakeEmbeddings(['Sofa' => $this->vector(0)]);

        $storeA = (string) Str::uuid7();
        $storeB = (string) Str::uuid7();
        $productA = (string) Str::uuid7();
        $productB = (string) Str::uuid7();

        $this->index->upsert($this->snapshot($productA, $storeA, 'Sofa'));
        $this->index->upsert($this->snapshot($productB, $storeB, 'Sofa'));
        $this->index->setStock($productA, true, $this->time('+1 second'));
        $this->index->setStock($productB, true, $this->time('+1 second'));

        $matches = $this->index->search(
            new SearchQuery(storeId: $storeA, text: 'Sofa', limit: 10, minSimilarity: 0.5),
        );

        $this->assertCount(1, $matches);
        $this->assertSame($productA, $matches[0]->productId);
    }

    public function test_search_excludes_inactive_and_soft_deleted_products(): void
    {
        $this->fakeEmbeddings(['Sofa' => $this->vector(0)]);

        $store = (string) Str::uuid7();
        $active = (string) Str::uuid7();
        $inactive = (string) Str::uuid7();
        $deleted = (string) Str::uuid7();

        $this->index->upsert($this->snapshot($active, $store, 'Sofa'));
        $this->index->upsert($this->snapshot($inactive, $store, 'Sofa', isActive: false));
        $this->index->upsert($this->snapshot($deleted, $store, 'Sofa'));

        foreach ([$active, $inactive, $deleted] as $productId) {
            $this->index->setStock($productId, true, $this->time('+1 second'));
        }

        $this->index->delete($deleted, $this->time('+2 seconds'));

        $matches = $this->index->search(
            new SearchQuery(storeId: $store, text: 'Sofa', limit: 10, minSimilarity: 0.5),
        );

        $this->assertSame([$active], array_map(
            static fn ($match): string => $match->productId,
            $matches,
        ));
        $this->assertSoftDeleted('product_projections', ['product_id' => $deleted]);
    }

    public function test_search_applies_minimum_similarity_threshold(): void
    {
        $this->fakeEmbeddings([
            'Sofa' => $this->vector(0),
            'Chair' => $this->blendedVector(),
        ]);

        $store = (string) Str::uuid7();
        $sofa = (string) Str::uuid7();
        $chair = (string) Str::uuid7();

        $this->index->upsert($this->snapshot($sofa, $store, 'Sofa'));
        $this->index->upsert($this->snapshot($chair, $store, 'Chair'));

        foreach ([$sofa, $chair] as $productId) {
            $this->index->setStock($productId, true, $this->time('+1 second'));
        }

        $strict = $this->index->search(
            new SearchQuery(storeId: $store, text: 'Sofa', limit: 10, minSimilarity: 0.8),
        );
        $loose = $this->index->search(
            new SearchQuery(storeId: $store, text: 'Sofa', limit: 10, minSimilarity: 0.5),
        );

        $this->assertSame([$sofa], array_map(
            static fn ($match): string => $match->productId,
            $strict,
        ));
        $this->assertEqualsCanonicalizing(
            [$sofa, $chair],
            array_map(static fn ($match): string => $match->productId, $loose),
        );
        $this->assertGreaterThan(0.99, $strict[0]->similarity);
    }

    public function test_search_applies_inclusive_price_filters_in_euro_cents(): void
    {
        $this->fakeEmbeddings(['Sofa' => $this->vector(0)]);

        $store = (string) Str::uuid7();
        $cheap = (string) Str::uuid7();
        $middle = (string) Str::uuid7();
        $pricey = (string) Str::uuid7();

        $this->index->upsert($this->snapshot($cheap, $store, 'Sofa', pricePerHour: 1000));
        $this->index->upsert($this->snapshot($middle, $store, 'Sofa', pricePerHour: 3000));
        $this->index->upsert($this->snapshot($pricey, $store, 'Sofa', pricePerHour: 5000));

        foreach ([$cheap, $middle, $pricey] as $productId) {
            $this->index->setStock($productId, true, $this->time('+1 second'));
        }

        $range = $this->index->search(new SearchQuery(
            storeId: $store,
            text: 'Sofa',
            limit: 10,
            minSimilarity: 0.5,
            priceMin: 1000,
            priceMax: 3000,
        ));
        $minimum = $this->index->search(new SearchQuery(
            storeId: $store,
            text: 'Sofa',
            limit: 10,
            minSimilarity: 0.5,
            priceMin: 2000,
        ));
        $maximum = $this->index->search(new SearchQuery(
            storeId: $store,
            text: 'Sofa',
            limit: 10,
            minSimilarity: 0.5,
            priceMax: 2000,
        ));

        $this->assertEqualsCanonicalizing([$cheap, $middle], array_map(
            static fn ($match): string => $match->productId,
            $range,
        ));
        $this->assertEqualsCanonicalizing([$middle, $pricey], array_map(
            static fn ($match): string => $match->productId,
            $minimum,
        ));
        $this->assertSame([$cheap], array_map(
            static fn ($match): string => $match->productId,
            $maximum,
        ));
    }

    public function test_repeated_upsert_does_not_duplicate_rows_or_recompute_embedding(): void
    {
        $this->fakeEmbeddings(['Sofa' => $this->vector(0)]);

        $productId = (string) Str::uuid7();
        $storeId = (string) Str::uuid7();

        $this->index->upsert($this->snapshot($productId, $storeId, 'Sofa'));
        $this->index->upsert($this->snapshot(
            $productId,
            $storeId,
            'Sofa',
            sourceUpdatedAt: $this->time('+1 minute'),
        ));

        $this->assertSame(1, ProductProjection::withTrashed()->count());
        $this->assertSame(1, $this->embeddingCalls);
    }

    public function test_stale_event_is_ignored(): void
    {
        $this->fakeEmbeddings([
            'New name' => $this->vector(0),
            'Old name' => $this->vector(1),
        ]);

        $productId = (string) Str::uuid7();
        $storeId = (string) Str::uuid7();

        $this->index->upsert($this->snapshot(
            $productId,
            $storeId,
            'New name',
            sourceUpdatedAt: $this->time('+1 minute'),
        ));
        $this->index->upsert($this->snapshot(
            $productId,
            $storeId,
            'Old name',
            sourceUpdatedAt: $this->time(),
        ));

        $projection = ProductProjection::withTrashed()->findOrFail($productId);

        $this->assertSame('New name', $projection->name);
        $this->assertTrue($projection->is_active);
        $this->assertTrue($projection->source_updated_at->equalTo($this->time('+1 minute')));
        $this->assertSame(1, $this->embeddingCalls);
    }

    public function test_upsert_restores_soft_deleted_projection(): void
    {
        $this->fakeEmbeddings(['Sofa' => $this->vector(0)]);

        $productId = (string) Str::uuid7();
        $storeId = (string) Str::uuid7();

        $this->index->upsert($this->snapshot($productId, $storeId, 'Sofa'));
        $this->index->delete($productId, $this->time('+30 seconds'));

        $this->assertSoftDeleted('product_projections', ['product_id' => $productId]);

        $this->index->upsert($this->snapshot(
            $productId,
            $storeId,
            'Sofa',
            sourceUpdatedAt: $this->time('+1 minute'),
        ));

        $projection = ProductProjection::query()->findOrFail($productId);

        $this->assertFalse($projection->trashed());
        $this->assertSame(1, $this->embeddingCalls);
    }

    public function test_stale_delete_is_ignored_and_newer_delete_advances_the_timestamp(): void
    {
        $this->fakeEmbeddings(['Sofa' => $this->vector(0)]);

        $productId = (string) Str::uuid7();
        $storeId = (string) Str::uuid7();

        $this->index->upsert($this->snapshot(
            $productId,
            $storeId,
            'Sofa',
            sourceUpdatedAt: $this->time('+2 minutes'),
        ));

        $this->index->delete($productId, $this->time('+1 minute'));

        $this->assertNotSoftDeleted('product_projections', ['product_id' => $productId]);

        $this->index->delete($productId, $this->time('+3 minutes'));

        $this->assertSoftDeleted('product_projections', ['product_id' => $productId]);
        $this->assertTrue(
            ProductProjection::withTrashed()->findOrFail($productId)->source_updated_at->equalTo($this->time('+3 minutes')),
        );
    }

    public function test_stale_upsert_cannot_restore_a_newer_delete(): void
    {
        $this->fakeEmbeddings(['Sofa' => $this->vector(0)]);

        $productId = (string) Str::uuid7();
        $storeId = (string) Str::uuid7();

        $this->index->upsert($this->snapshot($productId, $storeId, 'Sofa'));
        $this->index->delete($productId, $this->time('+2 minutes'));
        $this->index->upsert($this->snapshot(
            $productId,
            $storeId,
            'Old Sofa',
            sourceUpdatedAt: $this->time('+1 minute'),
        ));

        $projection = ProductProjection::withTrashed()->findOrFail($productId);

        $this->assertTrue($projection->trashed());
        $this->assertSame('Sofa', $projection->name);
        $this->assertSame(1, $this->embeddingCalls);
    }

    public function test_failed_upsert_does_not_restore_a_soft_deleted_projection(): void
    {
        $this->fakeEmbeddings(['Old sofa' => $this->vector(0)]);

        $productId = (string) Str::uuid7();
        $storeId = (string) Str::uuid7();

        $this->index->upsert($this->snapshot($productId, $storeId, 'Old sofa'));
        $this->index->delete($productId, $this->time('+30 seconds'));

        Embeddings::fake(function (): never {
            throw new RuntimeException('Embedding provider is unavailable.');
        });

        try {
            $this->index->upsert($this->snapshot(
                $productId,
                $storeId,
                'New sofa',
                sourceUpdatedAt: $this->time('+1 minute'),
            ));
            self::fail('Expected the embedding failure to propagate.');
        } catch (RuntimeException $exception) {
            self::assertSame('Embedding provider is unavailable.', $exception->getMessage());
        }

        $projection = ProductProjection::withTrashed()->findOrFail($productId);

        $this->assertTrue($projection->trashed());
        $this->assertSame('Old sofa', $projection->name);
    }

    public function test_stock_updates_are_guarded_by_time(): void
    {
        $this->fakeEmbeddings(['Sofa' => $this->vector(0)]);

        $productId = (string) Str::uuid7();
        $storeId = (string) Str::uuid7();

        $this->index->upsert($this->snapshot($productId, $storeId, 'Sofa'));
        $this->index->setStock($productId, true, $this->time('+2 minutes'));

        $this->assertTrue(
            ProductProjection::query()->findOrFail($productId)->available,
        );

        $this->index->setStock($productId, false, $this->time('+1 minute'));

        $this->assertTrue(
            ProductProjection::query()->findOrFail($productId)->available,
        );

        $this->index->setStock($productId, false, $this->time('+3 minutes'));

        $this->assertFalse(
            ProductProjection::query()->findOrFail($productId)->available,
        );
    }

    public function test_embedding_calls_use_the_configured_timeout_and_retry_transient_failures(): void
    {
        config([
            'recommendation.embedding_timeout_seconds' => 7,
            'recommendation.ai_max_attempts' => 2,
            'recommendation.ai_retry_delay_ms' => 0,
        ]);

        $attempts = 0;

        Embeddings::fake(function (EmbeddingsPrompt $prompt) use (&$attempts): array {
            $attempts++;
            $this->assertSame(7, $prompt->timeout);

            if ($attempts === 1) {
                throw ProviderConnectionException::forProvider('gemini');
            }

            return array_map(
                fn (): array => $this->vector(0),
                $prompt->inputs,
            );
        });

        $matches = $this->index->search(
            new SearchQuery(storeId: (string) Str::uuid7(), text: 'Sofa', limit: 10, minSimilarity: 0.5),
        );

        $this->assertSame([], $matches);
        $this->assertSame(2, $attempts);
    }

    public function test_reindex_recomputes_embeddings_in_batches(): void
    {
        $this->fakeEmbeddings([
            'Sofa' => $this->vector(0),
            'Chair' => $this->vector(1),
        ]);

        $storeId = (string) Str::uuid7();
        $sofa = (string) Str::uuid7();
        $chair = (string) Str::uuid7();

        $this->createProjection($sofa, $storeId, 'Sofa', $this->vector(2));
        $this->createProjection($chair, $storeId, 'Chair', $this->vector(2));

        $this->index->reindex();

        $sofaProjection = ProductProjection::query()->findOrFail($sofa);
        $chairProjection = ProductProjection::query()->findOrFail($chair);

        $this->assertSame($this->vector(0), $sofaProjection->embedding);
        $this->assertSame($this->vector(1), $chairProjection->embedding);
        $this->assertSame(hash('sha256', 'Sofa'), $sofaProjection->embedding_hash);
        $this->assertSame(hash('sha256', 'Chair'), $chairProjection->embedding_hash);
        $this->assertNotNull($sofaProjection->embedding_model);
        $this->assertSame(1, $this->embeddingCalls);
    }

    /**
     * @param  array<string, array<int, float>>  $vectors
     */
    private function fakeEmbeddings(array $vectors): void
    {
        $this->embeddingCalls = 0;

        Embeddings::fake(function (EmbeddingsPrompt $prompt) use ($vectors): array {
            $this->embeddingCalls++;

            return array_map(
                fn (string $input): array => $vectors[$input] ?? $this->vector(2),
                $prompt->inputs,
            );
        });
    }

    /**
     * @return array<int, float>
     */
    private function vector(int $index): array
    {
        $vector = array_fill(0, 768, 0.0);
        $vector[$index] = 1.0;

        return $vector;
    }

    /**
     * @return array<int, float>
     */
    private function blendedVector(): array
    {
        $vector = array_fill(0, 768, 0.0);
        $vector[0] = 0.6;
        $vector[1] = 0.8;

        return $vector;
    }

    private function time(string $modifier = '+0 seconds'): DateTimeImmutable
    {
        return (new DateTimeImmutable('2026-01-01T00:00:00+00:00'))->modify($modifier);
    }

    private function snapshot(
        string $productId,
        string $storeId,
        string $name,
        ?string $description = null,
        bool $isActive = true,
        ?DateTimeImmutable $sourceUpdatedAt = null,
        int $pricePerHour = 1500,
    ): ProductSnapshot {
        return new ProductSnapshot(
            productId: $productId,
            storeId: $storeId,
            categoryId: (string) Str::uuid7(),
            name: $name,
            description: $description,
            pricePerHour: $pricePerHour,
            depositAmount: 5000,
            isActive: $isActive,
            sourceUpdatedAt: $sourceUpdatedAt ?? $this->time(),
        );
    }

    /**
     * @param  array<int, float>  $embedding
     */
    private function createProjection(
        string $productId,
        string $storeId,
        string $searchText,
        array $embedding,
    ): void {
        ProductProjection::query()->create([
            'product_id' => $productId,
            'store_id' => $storeId,
            'name' => $searchText,
            'description' => null,
            'price_per_hour' => 1500,
            'deposit_amount' => 5000,
            'is_active' => true,
            'available' => true,
            'search_text' => $searchText,
            'embedding_hash' => hash('sha256', 'stale'),
            'embedding_model' => 'stale-model',
            'embedding' => $embedding,
            'source_updated_at' => $this->time(),
        ]);
    }
}
