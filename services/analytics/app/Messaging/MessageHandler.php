<?php

declare(strict_types=1);

namespace App\Messaging;

interface MessageHandler
{
    public function routingKey(): string;

    /**
     * @param  array<array-key, mixed>  $payload
     */
    public function handle(array $payload): void;
}
