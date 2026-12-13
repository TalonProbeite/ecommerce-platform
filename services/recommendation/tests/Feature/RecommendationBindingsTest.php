<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Infrastructure\Ai\LaravelAiLlmClient;
use App\Infrastructure\Index\PgvectorProductIndex;
use App\Recommendation\Contracts\LlmClient;
use App\Recommendation\Contracts\ProductIndex;
use Tests\TestCase;

class RecommendationBindingsTest extends TestCase
{
    public function test_llm_client_resolves_to_laravel_ai_implementation(): void
    {
        $this->assertInstanceOf(LaravelAiLlmClient::class, $this->app->make(LlmClient::class));
    }

    public function test_product_index_resolves_to_pgvector_implementation(): void
    {
        $this->assertInstanceOf(PgvectorProductIndex::class, $this->app->make(ProductIndex::class));
    }

    public function test_request_scoped_services_are_not_singletons(): void
    {
        $this->assertNotSame(
            $this->app->make(LlmClient::class),
            $this->app->make(LlmClient::class),
        );

        $this->assertNotSame(
            $this->app->make(ProductIndex::class),
            $this->app->make(ProductIndex::class),
        );
    }
}
