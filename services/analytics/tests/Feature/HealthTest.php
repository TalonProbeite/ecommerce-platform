<?php

declare(strict_types=1);

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class HealthTest extends TestCase
{
    #[Test]
    public function health_endpoint_is_public_and_does_not_require_dependencies(): void
    {
        $this->get('/healthz')
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-cache, private');
    }
}
