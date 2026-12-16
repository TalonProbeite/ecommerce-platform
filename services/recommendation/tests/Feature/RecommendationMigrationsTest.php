<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class RecommendationMigrationsTest extends TestCase
{
    use DatabaseMigrations;

    public function test_migrations_run_and_can_be_rolled_back(): void
    {
        $this->assertTrue(Schema::hasTable('product_projections'));
        $this->assertTrue(Schema::hasTable('conversations'));
        $this->assertTrue(Schema::hasTable('conversation_messages'));

        $this->artisan('migrate:rollback')->assertSuccessful();

        $this->assertFalse(Schema::hasTable('product_projections'));
        $this->assertFalse(Schema::hasTable('conversations'));
        $this->assertFalse(Schema::hasTable('conversation_messages'));

        $this->artisan('migrate')->assertSuccessful();

        $this->assertTrue(Schema::hasTable('product_projections'));
        $this->assertTrue(Schema::hasTable('conversations'));
        $this->assertTrue(Schema::hasTable('conversation_messages'));
    }
}
