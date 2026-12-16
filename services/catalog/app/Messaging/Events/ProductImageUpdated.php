<?php

declare(strict_types=1);

namespace App\Messaging\Events;

use App\Domain\Contracts\EventInterface;
use App\Messaging\RoutingKeys;

final readonly class ProductImageUpdated implements EventInterface
{
    public function __construct(
        public string $productId,
        public string $storeId,
        public string $imageId,
        public ?string $url,
        public bool $isMain,
        public ?string $mainImageUrl,
    ) {
    }

    public function routingKey(): string
    {
        return RoutingKeys::PRODUCT_IMAGE_UPDATED;
    }

    /**
     * @return array{product_id: string, store_id: string, image_id: string, url: string|null, is_main: bool, main_image_url: string|null}
     */
    public function toArray(): array
    {
        return [
            'product_id' => $this->productId,
            'store_id' => $this->storeId,
            'image_id' => $this->imageId,
            'url' => $this->url,
            'is_main' => $this->isMain,
            'main_image_url' => $this->mainImageUrl,
        ];
    }
}
