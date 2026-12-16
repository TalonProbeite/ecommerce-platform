<?php

declare(strict_types=1);

namespace App\Recommendation\DTO;

final readonly class SearchQuery
{
    public function __construct(
        public string $storeId,
        public string $text,
        public int $limit,
        public float $minSimilarity,
        public ?int $priceMin = null,
        public ?int $priceMax = null,
    ) {
    }
}
