<?php

declare(strict_types=1);

namespace App\Infrastructure\Index;

use App\Recommendation\Contracts\ProductIndex;
use App\Recommendation\DTO\ProductMatch;
use App\Recommendation\DTO\ProductSnapshot;
use App\Recommendation\DTO\SearchQuery;
use DateTimeInterface;

final class StubProductIndex implements ProductIndex
{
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
        return [];
    }

    public function reindex(): void
    {
    }
}
