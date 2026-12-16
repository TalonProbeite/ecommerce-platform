<?php

declare(strict_types=1);

namespace App\Messaging\Dto;

use App\Messaging\InboundRules;
use App\Messaging\PayloadValidator;
use Carbon\CarbonImmutable;

final readonly class OrderCancelledData
{
    /**
     * @param  list<array<string, mixed>>  $items
     */
    public function __construct(
        public string $eventId,
        public string $orderId,
        public string $storeId,
        public string $customerId,
        public CarbonImmutable $occurredAt,
        public array $items,
    ) {
    }

    /**
     * @param  array<array-key, mixed>  $payload
     */
    public static function fromPayload(array $payload): self
    {
        $data = PayloadValidator::validate($payload, [
            'event_id' => InboundRules::EVENT_ID,
            'schema_version' => InboundRules::SCHEMA_VERSION,
            'occurred_at' => InboundRules::TIMESTAMP,
            'order_id' => InboundRules::UUID,
            'store_id' => InboundRules::UUID,
            'customer_id' => InboundRules::UUID,
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.line_id' => InboundRules::UUID,
            'items.*.product_id' => InboundRules::UUID,
            'items.*.quantity' => ['required', 'integer', 'between:1,1000'],
        ]);

        $items = $data['items'] ?? [];
        $normalizedItems = [];

        if (is_array($items)) {
            foreach ($items as $item) {
                if (is_array($item)) {
                    $normalizedItems[] = $item;
                }
            }
        }

        return new self(
            eventId: (string) $data['event_id'],
            orderId: (string) $data['order_id'],
            storeId: (string) $data['store_id'],
            customerId: (string) $data['customer_id'],
            occurredAt: CarbonImmutable::parse((string) $data['occurred_at'])->utc(),
            items: $normalizedItems,
        );
    }
}
