<?php

declare(strict_types=1);

namespace App\Messaging\Handlers;

use App\Analytics\Contracts\AnalyticsStore;
use App\Messaging\Dto\OrderPaidData;
use App\Messaging\MessageHandler;
use App\Messaging\RoutingKeys;

final readonly class OrderPaidHandler implements MessageHandler
{
    public function __construct(private AnalyticsStore $store)
    {
    }

    public function routingKey(): string
    {
        return RoutingKeys::ORDER_PAID;
    }

    public function handle(array $payload): void
    {
        $dto = OrderPaidData::fromPayload($payload);

        $this->store->insertOrderEvent(
            eventId: $dto->eventId,
            orderId: $dto->orderId,
            storeId: $dto->storeId,
            stage: 'paid',
            amountMinorUnits: $dto->amountTotal,
            currency: $dto->currency,
            occurredAt: $dto->occurredAt,
        );
    }
}
