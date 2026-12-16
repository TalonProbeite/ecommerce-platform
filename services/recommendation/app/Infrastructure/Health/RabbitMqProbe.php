<?php

declare(strict_types=1);

namespace App\Infrastructure\Health;

interface RabbitMqProbe
{
    public function check(): void;
}
