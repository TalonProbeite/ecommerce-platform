<?php

declare(strict_types=1);

namespace App\Messaging\Dto;

use App\Messaging\InboundRules;
use App\Messaging\PayloadValidator;
use Carbon\CarbonImmutable;

final readonly class OrderPaidData
{
    public function __construct(
        public string $eventId,
        public string $orderId,
        public string $storeId,
        public string $customerId,
        public int $amountTotal,
        public string $currency,
        public CarbonImmutable $occurredAt,
        public CarbonImmutable $paidAt,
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
            'amount_total' => ['required', 'integer', 'min:0'],
            'currency' => ['required', 'string', 'in:EUR'],
            'paid_at' => InboundRules::TIMESTAMP,
        ]);

        return new self(
            eventId: (string) $data['event_id'],
            orderId: (string) $data['order_id'],
            storeId: (string) $data['store_id'],
            customerId: (string) $data['customer_id'],
            amountTotal: (int) $data['amount_total'],
            currency: (string) $data['currency'],
            occurredAt: CarbonImmutable::parse((string) $data['occurred_at'])->utc(),
            paidAt: CarbonImmutable::parse((string) $data['paid_at'])->utc(),
        );
    }
}
