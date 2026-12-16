<?php

declare(strict_types=1);

namespace App\Messaging\Handlers;

use App\Analytics\Contracts\AnalyticsStore;
use App\Messaging\Dto\OrderCancelledData;
use App\Messaging\MessageHandler;
use App\Messaging\RoutingKeys;

final readonly class OrderCancelledHandler implements MessageHandler
{
    public function __construct(private AnalyticsStore $store)
    {
    }

    public function routingKey(): string
    {
        return RoutingKeys::ORDER_CANCELLED;
    }

    public function handle(array $payload): void
    {
        $dto = OrderCancelledData::fromPayload($payload);

        $this->store->insertOrderEvent(
            eventId: $dto->eventId,
            orderId: $dto->orderId,
            storeId: $dto->storeId,
            stage: 'cancelled',
            amountMinorUnits: 0,
            currency: 'EUR',
            occurredAt: $dto->occurredAt,
        );
    }
}
