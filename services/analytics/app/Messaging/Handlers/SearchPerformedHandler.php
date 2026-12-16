<?php

declare(strict_types=1);

namespace App\Messaging\Handlers;

use App\Analytics\Contracts\AnalyticsStore;
use App\Messaging\Dto\SearchPerformedData;
use App\Messaging\MessageHandler;
use App\Messaging\RoutingKeys;

final readonly class SearchPerformedHandler implements MessageHandler
{
    public function __construct(private AnalyticsStore $store)
    {
    }

    public function routingKey(): string
    {
        return RoutingKeys::SEARCH_PERFORMED;
    }

    public function handle(array $payload): void
    {
        $dto = SearchPerformedData::fromPayload($payload);

        $this->store->insertSearchEvent(
            eventId: $dto->eventId,
            storeId: $dto->storeId,
            query: $dto->query,
            filters: $dto->filtersJson,
            resultsCount: $dto->resultsCount,
            occurredAt: $dto->occurredAt,
        );
    }
}
