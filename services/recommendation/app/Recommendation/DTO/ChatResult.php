<?php

declare(strict_types=1);

namespace App\Recommendation\DTO;

final readonly class ChatResult
{
    /**
     * @param  list<ProductMatch>  $products
     * @param  array<string, int>  $extractedFilters
     */
    public function __construct(
        public string $conversationId,
        public string $answer,
        public array $products,
        public array $extractedFilters = [],
    ) {
    }

    /**
     * @return list<string>
     */
    public function productIds(): array
    {
        return array_map(
            static fn (ProductMatch $product): string => $product->productId,
            $this->products,
        );
    }
}
