<?php

declare(strict_types=1);

namespace App\Messaging\Dto;

use App\Messaging\Exceptions\InvalidMessageException;
use App\Messaging\PayloadValidator;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

final readonly class SearchPerformedData
{
    /**
     * @param  array<string, mixed>  $filters
     */
    public function __construct(
        public string $eventId,
        public ?string $storeId,
        public string $query,
        public array $filters,
        public string $filtersJson,
        public int $resultsCount,
        public CarbonImmutable $occurredAt,
    ) {
    }

    /**
     * @param  array<array-key, mixed>  $payload
     */
    public static function fromPayload(array $payload): self
    {
        $data = PayloadValidator::validate($payload, [
            'event_id' => ['sometimes', 'uuid'],
            'filters' => ['present', 'array'],
            'query' => ['required', 'string'],
            'timestamp' => ['required', 'integer', 'min:0', 'max:253402300799'],
            'results_count' => ['required', 'integer', 'min:0'],
        ]);

        $filters = $data['filters'] ?? [];
        $filters = is_array($filters) ? $filters : [];
        /** @var array<string, mixed> $filters */
        $storeId = null;

        if (array_key_exists('store_id', $filters) && $filters['store_id'] !== null && $filters['store_id'] !== '') {
            if (! is_string($filters['store_id']) || ! Str::isUuid($filters['store_id'])) {
                throw new InvalidMessageException([
                    'filters.store_id' => ['The filters.store_id must be a valid UUID.'],
                ]);
            }

            $storeId = $filters['store_id'];
        }

        $eventId = isset($data['event_id']) && is_string($data['event_id'])
            ? $data['event_id']
            : self::deterministicEventId($payload);

        try {
            $filtersJson = json_encode((object) $filters, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new InvalidMessageException([], 'Search filters cannot be encoded as JSON.', $exception);
        }

        $timestamp = (int) $data['timestamp'];

        try {
            $occurredAt = CarbonImmutable::createFromTimestampUTC($timestamp);
        } catch (\Throwable $exception) {
            throw new InvalidMessageException([
                'timestamp' => ['The timestamp is out of range.'],
            ], 'Search timestamp is out of range.', $exception);
        }

        return new self(
            eventId: $eventId,
            storeId: $storeId,
            query: (string) $data['query'],
            filters: $filters,
            filtersJson: $filtersJson,
            resultsCount: (int) $data['results_count'],
            occurredAt: $occurredAt,
        );
    }

    /**
     * Search.performed does not carry an event_id in the producer contract. Use a
     * deterministic UUID v7 so redelivery of the same payload is deduplicated.
     *
     * @param  array<array-key, mixed>  $payload
     */
    private static function deterministicEventId(array $payload): string
    {
        $canonical = self::canonicalize($payload);

        try {
            $encoded = json_encode($canonical, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new InvalidMessageException([], 'Search payload cannot be encoded as JSON.', $exception);
        }

        $hex = substr(sha1('analytics:search.performed:' . $encoded), 0, 32);
        $hex[12] = '7';
        $hex[16] = dechex((hexdec($hex[16]) & 0x3) | 0x8);

        return sprintf(
            '%s-%s-%s-%s-%s',
            substr($hex, 0, 8),
            substr($hex, 8, 4),
            substr($hex, 12, 4),
            substr($hex, 16, 4),
            substr($hex, 20, 12),
        );
    }

    private static function canonicalize(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (! array_is_list($value)) {
            ksort($value);
        }

        foreach ($value as $key => $item) {
            $value[$key] = self::canonicalize($item);
        }

        return $value;
    }
}
