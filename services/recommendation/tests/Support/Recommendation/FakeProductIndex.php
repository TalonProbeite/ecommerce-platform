<?php

declare(strict_types=1);

namespace Tests\Support\Recommendation;

use App\Recommendation\Contracts\ProductIndex;
use App\Recommendation\DTO\ProductMatch;
use App\Recommendation\DTO\ProductSnapshot;
use App\Recommendation\DTO\SearchQuery;
use DateTimeInterface;

final class FakeProductIndex implements ProductIndex
{
    /**
     * @var list<SearchQuery>
     */
    public array $queries = [];

    /**
     * @param  list<ProductMatch>  $matches
     */
    public function __construct(
        public array $matches = [],
    ) {
    }

    public function upsert(ProductSnapshot $product): void
    {
    }

    public function delete(string $productId, DateTimeInterface $at): void
    {
    }

    public function setStock(string $productId, bool $available, DateTimeInterface $at): bool
    {
        return true;
    }

    /**
     * @return list<ProductMatch>
     */
    public function search(SearchQuery $query): array
    {
        $this->queries[] = $query;

        return $this->matches;
    }

    public function reindex(): void
    {
    }
}
