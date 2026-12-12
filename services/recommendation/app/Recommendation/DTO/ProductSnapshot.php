<?php

declare(strict_types=1);

namespace App\Recommendation\DTO;

use DateTimeImmutable;

final readonly class ProductSnapshot
{
    public function __construct(
        public string $productId,
        public string $storeId,
        public string $categoryId,
        public string $name,
        public ?string $description,
        public int $pricePerHour,
        public int $depositAmount,
        public bool $isActive,
        public DateTimeImmutable $sourceUpdatedAt,
    ) {
    }
}
