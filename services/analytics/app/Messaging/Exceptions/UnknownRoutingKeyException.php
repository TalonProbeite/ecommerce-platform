<?php

declare(strict_types=1);

namespace App\Messaging\Exceptions;

use RuntimeException;

final class UnknownRoutingKeyException extends RuntimeException
{
    public function __construct(public readonly string $routingKey)
    {
        parent::__construct(sprintf('No handler is registered for routing key "%s".', $routingKey));
    }
}
