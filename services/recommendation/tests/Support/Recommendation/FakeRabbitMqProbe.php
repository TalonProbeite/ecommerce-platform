<?php

declare(strict_types=1);

namespace Tests\Support\Recommendation;

use App\Infrastructure\Health\RabbitMqProbe;
use RuntimeException;

final class FakeRabbitMqProbe implements RabbitMqProbe
{
    public int $calls = 0;

    public function __construct(
        public bool $fail = false,
    ) {
    }

    public function check(): void
    {
        $this->calls++;

        if ($this->fail) {
            throw new RuntimeException('RabbitMQ is unavailable.');
        }
    }
}
