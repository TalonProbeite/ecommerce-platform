<?php

declare(strict_types=1);

namespace App\Messaging\Handlers;

use App\Analytics\Contracts\AnalyticsStore;
use App\Messaging\Dto\UserRegisteredData;
use App\Messaging\MessageHandler;
use App\Messaging\RoutingKeys;

final readonly class UserRegisteredHandler implements MessageHandler
{
    public function __construct(private AnalyticsStore $store)
    {
    }

    public function routingKey(): string
    {
        return RoutingKeys::USER_REGISTERED;
    }

    public function handle(array $payload): void
    {
        $dto = UserRegisteredData::fromPayload($payload);

        $this->store->insertUserRegistration(
            eventId: $dto->eventId,
            userId: $dto->userId,
            occurredAt: $dto->occurredAt,
        );
    }
}
