<?php

namespace App\Providers;

use App\Analytics\Contracts\AnalyticsStore;
use App\Infrastructure\ClickHouse\ClickHouseStore;
use App\Messaging\AmqpConnectionFactory;
use App\Messaging\AmqpConnectionFactoryInterface;
use App\Messaging\HandlerRegistry;
use App\Messaging\Handlers\OrderCancelledHandler;
use App\Messaging\Handlers\OrderCreatedHandler;
use App\Messaging\Handlers\OrderPaidHandler;
use App\Messaging\Handlers\SearchPerformedHandler;
use App\Messaging\Handlers\UserRegisteredHandler;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(AnalyticsStore::class, ClickHouseStore::class);
        $this->app->bind(AmqpConnectionFactoryInterface::class, AmqpConnectionFactory::class);

        $this->app->tag([
            UserRegisteredHandler::class,
            OrderCreatedHandler::class,
            OrderPaidHandler::class,
            OrderCancelledHandler::class,
            SearchPerformedHandler::class,
        ], 'analytics.handlers');

        $this->app->singleton(HandlerRegistry::class, static function ($app): HandlerRegistry {
            return new HandlerRegistry($app->tagged('analytics.handlers'));
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
