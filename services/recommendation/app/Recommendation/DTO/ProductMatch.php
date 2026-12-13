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
        public ?string $link = null,
        public ?string $storeId = null,
        public ?string $description = null,
        public ?bool $available = null,
    ) {
    }

    public function withLink(string $link): self
    {
        return new self(
            productId: $this->productId,
            name: $this->name,
            pricePerHour: $this->pricePerHour,
            depositAmount: $this->depositAmount,
            similarity: $this->similarity,
            link: $link,
            storeId: $this->storeId,
            description: $this->description,
            available: $this->available,
        );
    }
}
