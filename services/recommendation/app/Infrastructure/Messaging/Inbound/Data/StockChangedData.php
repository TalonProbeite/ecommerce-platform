<?php

declare(strict_types=1);

namespace App\Infrastructure\Messaging\Inbound\Data;

use App\Infrastructure\Messaging\Inbound\Exceptions\InvalidMessageException;
use App\Infrastructure\Messaging\Inbound\InboundRules;
use App\Infrastructure\Messaging\Inbound\PayloadValidator;
use Carbon\CarbonImmutable;

final readonly class StockChangedData
{
    public function __construct(
        public string $eventId,
        public CarbonImmutable $occurredAt,
        public string $productId,
        public string $storeId,
        public int $quantity,
        public int $reserved,
        public int $available,
        public ?CarbonImmutable $sourceUpdatedAt,
    ) {
    }

    /**
     * @param array<array-key, mixed> $payload
     *
     * @throws InvalidMessageException
     */
    public static function fromPayload(array $payload): self
    {
        $data = PayloadValidator::validate(
            $payload,
            [
                'event_id' => InboundRules::EVENT_ID,
                'schema_version' => InboundRules::SCHEMA_VERSION,
                'occurred_at' => InboundRules::TIMESTAMP,
                'product_id' => InboundRules::PRODUCT_ID,
                'store_id' => InboundRules::STORE_ID,
                'quantity' => InboundRules::STOCK_COUNT,
                'reserved' => InboundRules::STOCK_COUNT,
                'available' => InboundRules::STOCK_COUNT,
                'source_updated_at' => InboundRules::OPTIONAL_TIMESTAMP,
            ],
        );

        if ((int) $data['available'] !== (int) $data['quantity'] - (int) $data['reserved']) {
            throw new InvalidMessageException([
                'available' => ['The available field must equal quantity minus reserved.'],
            ]);
        }

        $sourceUpdatedAt = isset($data['source_updated_at']) && is_string($data['source_updated_at'])
            ? CarbonImmutable::parse($data['source_updated_at'])
            : null;

        return new self(
            eventId: (string) $data['event_id'],
            occurredAt: CarbonImmutable::parse((string) $data['occurred_at']),
            productId: (string) $data['product_id'],
            storeId: (string) $data['store_id'],
            quantity: (int) $data['quantity'],
            reserved: (int) $data['reserved'],
            available: (int) $data['available'],
            sourceUpdatedAt: $sourceUpdatedAt,
        );
    }
}
