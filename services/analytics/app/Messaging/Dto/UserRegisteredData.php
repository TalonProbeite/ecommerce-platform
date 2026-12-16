<?php

declare(strict_types=1);

namespace App\Messaging\Dto;

use App\Messaging\InboundRules;
use App\Messaging\PayloadValidator;
use Carbon\CarbonImmutable;

final readonly class UserRegisteredData
{
    public function __construct(
        public string $eventId,
        public string $userId,
        public CarbonImmutable $occurredAt,
    ) {
    }

    /**
     * @param  array<array-key, mixed>  $payload
     */
    public static function fromPayload(array $payload): self
    {
        $data = PayloadValidator::validate($payload, [
            'event_id' => InboundRules::EVENT_ID,
            'schema_version' => ['sometimes', 'integer', 'in:1'],
            'occurred_at' => InboundRules::TIMESTAMP,
            'user_id' => InboundRules::UUID,
        ]);

        return new self(
            eventId: (string) $data['event_id'],
            userId: (string) $data['user_id'],
            occurredAt: CarbonImmutable::parse((string) $data['occurred_at'])->utc(),
        );
    }
}
