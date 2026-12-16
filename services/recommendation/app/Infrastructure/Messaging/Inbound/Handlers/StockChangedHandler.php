<?php

declare(strict_types=1);

namespace App\Infrastructure\Messaging\Inbound\Handlers;

use App\Infrastructure\Messaging\Inbound\Data\StockChangedData;
use App\Infrastructure\Messaging\Inbound\InboundHandler;
use App\Infrastructure\Messaging\Inbound\InboundRoutingKeys;
use App\Recommendation\Contracts\ProductIndex;
use Carbon\CarbonImmutable;
use Psr\Log\LoggerInterface;

/**
 * @implements InboundHandler<StockChangedData>
 */
final readonly class StockChangedHandler implements InboundHandler
{
    public function __construct(
        private ProductIndex $index,
        private LoggerInterface $logger,
    ) {
    }

    public function routingKey(): string
    {
        return InboundRoutingKeys::STOCK_CHANGED;
    }

    /**
     * @return class-string<StockChangedData>
     */
    public function dtoClass(): string
    {
        return StockChangedData::class;
    }

    public function handle(object $dto, CarbonImmutable $now): void
    {
        $found = $this->index->setStock(
            $dto->productId,
            $dto->available > 0,
            $dto->sourceUpdatedAt ?? $dto->occurredAt,
        );

        if (! $found) {
            $this->logger->warning(
                'Received stock.changed for a product that is not indexed; acknowledging.',
                [
                    'product_id' => $dto->productId,
                    'store_id' => $dto->storeId,
                    'event_id' => $dto->eventId,
                ],
            );
        }
    }
}
