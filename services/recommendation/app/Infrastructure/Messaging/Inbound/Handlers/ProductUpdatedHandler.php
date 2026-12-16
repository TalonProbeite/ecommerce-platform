<?php

declare(strict_types=1);

namespace App\Infrastructure\Messaging\Inbound\Handlers;

use App\Infrastructure\Messaging\Inbound\Data\ProductUpsertData;
use App\Infrastructure\Messaging\Inbound\InboundHandler;
use App\Infrastructure\Messaging\Inbound\InboundRoutingKeys;
use App\Recommendation\Contracts\ProductIndex;
use App\Recommendation\DTO\ProductSnapshot;
use Carbon\CarbonImmutable;

/**
 * @implements InboundHandler<ProductUpsertData>
 */
final readonly class ProductUpdatedHandler implements InboundHandler
{
    public function __construct(
        private ProductIndex $index,
    ) {
    }

    public function routingKey(): string
    {
        return InboundRoutingKeys::PRODUCT_UPDATED;
    }

    /**
     * @return class-string<ProductUpsertData>
     */
    public function dtoClass(): string
    {
        return ProductUpsertData::class;
    }

    public function handle(object $dto, CarbonImmutable $now): void
    {
        $this->index->upsert(new ProductSnapshot(
            productId: $dto->productId,
            storeId: $dto->storeId,
            categoryId: $dto->categoryId,
            name: $dto->name,
            description: null,
            pricePerHour: $dto->pricePerHour,
            depositAmount: $dto->depositAmount,
            isActive: $dto->isActive,
            sourceUpdatedAt: $dto->sourceUpdatedAt ?? $dto->occurredAt,
        ));
    }
}
