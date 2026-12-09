<?php

declare(strict_types=1);

namespace App\Recommendation\Contracts;


interface ProductIndex
{
    public function upsert(ProductSnapshot $p): void;
    public function delete(string $productId): void;
    public function setStock(string $productId, bool $inStock, \DateTimeInterface $at): void;
    /** @return list<ProductMatch> */
    public function search(SearchQuery $q): array;
}