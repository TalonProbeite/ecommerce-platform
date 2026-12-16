<?php

declare(strict_types=1);

namespace App\Infrastructure\Health;

use App\Infrastructure\Messaging\AmqpConnectionFactoryInterface;

final class AmqpRabbitMqProbe implements RabbitMqProbe
{
    public function __construct(
        private readonly AmqpConnectionFactoryInterface $connections,
    ) {
    }

    public function check(): void
    {
        $connection = $this->connections->connect();

        try {
            // The factory completes the AMQP handshake, so no extra command is needed.
        } finally {
            $connection->close();
        }
    }
}
