<?php

declare(strict_types=1);

namespace App\Recommendation\DTO;

final readonly class ProductMatch
{
    public function __construct(
        public string $productId,
        public string $name,
        public int $pricePerHour,
        public int $depositAmount,
        public float $similarity,
    ) {
    }
}
