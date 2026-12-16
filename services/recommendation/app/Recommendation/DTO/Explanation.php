<?php

declare(strict_types=1);

namespace App\Recommendation\DTO;

final readonly class Explanation
{
    /**
     * @param  list<string>  $productIds  Candidate product IDs the LLM considers relevant.
     */
    public function __construct(
        public string $answer,
        public array $productIds,
    ) {
    }
}
