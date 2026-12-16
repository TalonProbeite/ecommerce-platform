<?php

declare(strict_types=1);

namespace App\Infrastructure\Messaging\Inbound\Handlers;

use App\Infrastructure\Messaging\Inbound\Data\ProductDeletedData;
use App\Infrastructure\Messaging\Inbound\InboundHandler;
use App\Infrastructure\Messaging\Inbound\InboundRoutingKeys;
use App\Recommendation\Contracts\ProductIndex;
use Carbon\CarbonImmutable;

/**
 * @implements InboundHandler<ProductDeletedData>
 */
final readonly class ProductDeletedHandler implements InboundHandler
{
    public function __construct(
        private ProductIndex $index,
    ) {
    }

    public function routingKey(): string
    {
        return InboundRoutingKeys::PRODUCT_DELETED;
    }

    /**
     * @return class-string<ProductDeletedData>
     */
    public function dtoClass(): string
    {
        return ProductDeletedData::class;
    }

    public function handle(object $dto, CarbonImmutable $now): void
    {
        $this->index->delete($dto->productId, $dto->occurredAt);
    }
}
