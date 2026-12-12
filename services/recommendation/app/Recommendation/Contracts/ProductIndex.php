<?php

declare(strict_types=1);

namespace App\Recommendation\Contracts;

use App\Recommendation\DTO\ProductMatch;
use App\Recommendation\DTO\ProductSnapshot;
use App\Recommendation\DTO\SearchQuery;
use DateTimeInterface;

interface ProductIndex
{
    public function upsert(ProductSnapshot $p): void;

    public function delete(string $productId): void;

    public function setStock(string $productId, bool $inStock, DateTimeInterface $at): void;

    /** @return list<ProductMatch> */
    public function search(SearchQuery $q): array;
}
