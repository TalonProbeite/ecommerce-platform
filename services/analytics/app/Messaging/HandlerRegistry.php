<?php

declare(strict_types=1);

namespace App\Messaging;

use App\Messaging\Exceptions\UnknownRoutingKeyException;
use InvalidArgumentException;
use LogicException;

final class HandlerRegistry
{
    /** @var array<string, MessageHandler> */
    private array $handlers = [];

    /**
     * @param  iterable<mixed>  $handlers
     */
    public function __construct(iterable $handlers = [])
    {
        foreach ($handlers as $key => $handler) {
            if (! $handler instanceof MessageHandler) {
                throw new InvalidArgumentException(sprintf(
                    'Handler must implement %s, %s given.',
                    MessageHandler::class,
                    get_debug_type($handler),
                ));
            }

            $routingKey = is_string($key) && $key !== '' ? $key : $handler->routingKey();

            if (isset($this->handlers[$routingKey])) {
                throw new LogicException(sprintf(
                    'Duplicate handler registered for routing key "%s".',
                    $routingKey,
                ));
            }

            $this->handlers[$routingKey] = $handler;
        }
    }

    public function get(string $routingKey): MessageHandler
    {
        return $this->handlers[$routingKey] ?? throw new UnknownRoutingKeyException($routingKey);
    }
}
