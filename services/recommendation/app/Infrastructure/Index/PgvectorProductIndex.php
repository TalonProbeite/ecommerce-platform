<?php

declare(strict_types=1);

namespace App\Infrastructure\Index;

use App\Infrastructure\Ai\AiCallRunner;
use App\Models\ProductProjection;
use App\Recommendation\Contracts\ProductIndex;
use App\Recommendation\DTO\ProductMatch;
use App\Recommendation\DTO\ProductSnapshot;
use App\Recommendation\DTO\SearchQuery;
use DateTimeInterface;
use Illuminate\Support\Collection;
use Laravel\Ai\Embeddings;

final class PgvectorProductIndex implements ProductIndex
{
    public function __construct(
        private readonly AiCallRunner $calls,
    ) {
    }

    public function upsert(ProductSnapshot $product): void
    {
        $searchText = $this->searchText($product);
        $existing = ProductProjection::withTrashed()->find($product->productId);

        if ($existing !== null
            && $existing->source_updated_at->greaterThanOrEqualTo($product->sourceUpdatedAt)) {
            return;
        }

        /** @var array<string, mixed> $data */
        $data = [
            'store_id' => $product->storeId,
            'name' => $product->name,
            'description' => $product->description,
            'price_per_hour' => $product->pricePerHour,
            'deposit_amount' => $product->depositAmount,
            'is_active' => $product->isActive,
            'search_text' => $searchText,
            'source_updated_at' => $product->sourceUpdatedAt,
        ];

        $embeddingHash = hash('sha256', $searchText);

        $needsEmbedding = $existing === null
            || $existing->embedding_hash !== $embeddingHash
            || $existing->embedding === null;

        if ($needsEmbedding) {
            $response = $this->embed([$searchText]);

            $data['embedding'] = $response->embeddings[0];
            $data['embedding_hash'] = $embeddingHash;
            $data['embedding_model'] = $response->meta->model;
        }

        if ($existing === null) {
            ProductProjection::query()->create([
                'product_id' => $product->productId,
                ...$data,
            ]);

            return;
        }

        $existing->fill($data);

        // Restore only together with the new snapshot so a failed embedding
        // call cannot expose a deleted product with stale data.
        if ($existing->trashed()) {
            $existing->deleted_at = null;
        }

        $existing->save();
    }

    public function delete(string $productId, DateTimeInterface $at): void
    {
        $projection = ProductProjection::withTrashed()->find($productId);

        if ($projection === null || $projection->source_updated_at->greaterThanOrEqualTo($at)) {
            return;
        }

        $projection->forceFill(['source_updated_at' => $at])->save();

        if (! $projection->trashed()) {
            $projection->delete();
        }
    }

    public function setStock(string $productId, bool $available, DateTimeInterface $at): bool
    {
        $projection = ProductProjection::withTrashed()->find($productId);

        if ($projection === null) {
            return false;
        }

        if ($projection->source_updated_at->greaterThanOrEqualTo($at)) {
            return true;
        }

        $projection->fill([
            'available' => $available,
            'source_updated_at' => $at,
        ])->save();

        return true;
    }

    /**
     * @return list<ProductMatch>
     */
    public function search(SearchQuery $query): array
    {
        $embedding = $this->embed([$query->text])->embeddings[0];

        $builder = ProductProjection::query()
            ->select(['product_id', 'store_id', 'name', 'description', 'price_per_hour', 'deposit_amount', 'available'])
            ->where('store_id', $query->storeId)
            ->where('is_active', true)
            ->where('available', true);

        if ($query->priceMin !== null) {
            $builder->where('price_per_hour', '>=', $query->priceMin);
        }

        if ($query->priceMax !== null) {
            $builder->where('price_per_hour', '<=', $query->priceMax);
        }

        $builder->getQuery()
            ->selectVectorDistance('embedding', $embedding, 'vector_distance')
            ->whereVectorSimilarTo('embedding', $embedding, $query->minSimilarity)
            ->limit($query->limit);

        return array_values($builder->get()
            ->map(fn (ProductProjection $projection): ProductMatch => new ProductMatch(
                productId: (string) $projection->getKey(),
                name: (string) $projection->getAttribute('name'),
                pricePerHour: (int) $projection->getAttribute('price_per_hour'),
                depositAmount: (int) $projection->getAttribute('deposit_amount'),
                similarity: 1.0 - (float) $projection->getAttribute('vector_distance'),
                storeId: (string) $projection->getAttribute('store_id'),
                description: $projection->getAttribute('description') !== null
                    ? (string) $projection->getAttribute('description')
                    : null,
                available: (bool) $projection->getAttribute('available'),
            ))
            ->all());
    }

    public function reindex(): void
    {
        ProductProjection::query()
            ->select(['product_id', 'search_text'])
            ->chunkById(100, function (Collection $projections): void {
                /** @var list<string> $ids */
                $ids = [];
                /** @var list<string> $texts */
                $texts = [];

                foreach ($projections as $projection) {
                    $text = (string) $projection->getAttribute('search_text');

                    if (trim($text) === '') {
                        continue;
                    }

                    $ids[] = (string) $projection->getKey();
                    $texts[] = $text;
                }

                if ($texts === []) {
                    return;
                }

                $response = $this->embed($texts);
                $model = $response->meta->model;

                foreach ($response->embeddings as $index => $embedding) {
                    if (! isset($ids[$index])) {
                        continue;
                    }

                    ProductProjection::query()
                        ->whereKey($ids[$index])
                        ->update([
                            'embedding' => json_encode($embedding, JSON_THROW_ON_ERROR),
                            'embedding_hash' => hash('sha256', $texts[$index]),
                            'embedding_model' => $model,
                        ]);
                }
            });
    }

    private function searchText(ProductSnapshot $product): string
    {
        return trim($product->name . ' ' . ($product->description ?? ''));
    }

    /**
     * @param  list<string>  $inputs
     */
    private function embed(array $inputs): \Laravel\Ai\Responses\EmbeddingsResponse
    {
        return $this->calls->run(
            fn (): \Laravel\Ai\Responses\EmbeddingsResponse => Embeddings::for($inputs)
                ->dimensions($this->dimensions())
                ->timeout($this->timeout())
                ->generate(),
            'embed',
        );
    }

    private function timeout(): int
    {
        return max(1, (int) config('recommendation.embedding_timeout_seconds', 30));
    }

    private function dimensions(): int
    {
        return (int) config('recommendation.embedding_dimensions', 768);
    }
}
