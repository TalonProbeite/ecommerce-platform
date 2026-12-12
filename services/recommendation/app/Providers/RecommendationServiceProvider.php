<?php

declare(strict_types=1);

namespace App\Providers;

use App\Infrastructure\Ai\LaravelAiLlmClient;
use App\Infrastructure\Index\PgvectorProductIndex;
use App\Recommendation\Contracts\LlmClient;
use App\Recommendation\Contracts\ProductIndex;
use Illuminate\Support\ServiceProvider;

final class RecommendationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(LlmClient::class, LaravelAiLlmClient::class);
        $this->app->bind(ProductIndex::class, PgvectorProductIndex::class);
    }
}
