<?php

declare(strict_types=1);

namespace App\Recommendation\Contracts;

use App\Recommendation\DTO\ProductMatch;
use App\Recommendation\DTO\ProductSnapshot;
use App\Recommendation\DTO\SearchQuery;
use DateTimeInterface;

interface ProductIndex
{
    public function upsert(ProductSnapshot $product): void;

    public function delete(string $productId, DateTimeInterface $at): void;

    /**
     * @return bool True when the product is indexed, false when it is unknown.
     */
    public function setStock(string $productId, bool $available, DateTimeInterface $at): bool;

    /** @return list<ProductMatch> */
    public function search(SearchQuery $query): array;

    public function reindex(): void;
}
