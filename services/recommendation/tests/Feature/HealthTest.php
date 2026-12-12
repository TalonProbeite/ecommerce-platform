<?php

namespace Tests\Feature;

use Tests\TestCase;

class HealthTest extends TestCase
{
    public function test_healthz_returns_ok_without_dependencies(): void
    {
        $this->get('/healthz')->assertOk();
    }
}
