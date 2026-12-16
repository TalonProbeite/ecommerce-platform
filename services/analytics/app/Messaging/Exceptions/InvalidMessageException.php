<?php

declare(strict_types=1);

namespace App\Messaging\Exceptions;

use RuntimeException;
use Throwable;

final class InvalidMessageException extends RuntimeException
{
    /**
     * @param  array<string, list<string>>  $errors
     */
    public function __construct(
        public readonly array $errors = [],
        string $message = 'Inbound message payload is invalid.',
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
