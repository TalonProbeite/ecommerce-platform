<?php

declare(strict_types=1);

namespace App\Recommendation\DTO;

final readonly class QueryIntent
{
    public function __construct(
        public bool $isRelevant,
        public ?string $refusal,
        public ?SearchQuery $searchQuery,
    ) {
    }
}
