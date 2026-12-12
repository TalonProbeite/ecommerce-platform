<?php

namespace App\Providers;

use App\Infrastructure\Messaging\AmqpConnectionFactory;
use App\Infrastructure\Messaging\AmqpConnectionFactoryInterface;
use App\Infrastructure\Messaging\Inbound\Handlers\ProductCreatedHandler;
use App\Infrastructure\Messaging\Inbound\Handlers\ProductDeletedHandler;
use App\Infrastructure\Messaging\Inbound\Handlers\ProductUpdatedHandler;
use App\Infrastructure\Messaging\Inbound\Handlers\StockChangedHandler;
use App\Infrastructure\Messaging\Inbound\InboundHandlerRegistry;
use App\Infrastructure\Messaging\Inbound\InboundMessageRouter;
use App\Infrastructure\Messaging\Inbound\InboundMessageRouterInterface;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(AmqpConnectionFactoryInterface::class, AmqpConnectionFactory::class);

        $this->app->tag([
            ProductCreatedHandler::class,
            ProductUpdatedHandler::class,
            ProductDeletedHandler::class,
            StockChangedHandler::class,
        ], 'inbound.handlers');

        $this->app->singleton(InboundHandlerRegistry::class, static function ($app): InboundHandlerRegistry {
            return new InboundHandlerRegistry($app->tagged('inbound.handlers'));
        });
        $this->app->singleton(InboundMessageRouter::class);
        $this->app->alias(InboundMessageRouter::class, InboundMessageRouterInterface::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
