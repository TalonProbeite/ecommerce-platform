<?php

declare(strict_types=1);

use App\Http\Controllers\AnalyticsController;
use App\Http\Middleware\Authenticate;
use Illuminate\Support\Facades\Route;

$registerAnalyticsRoutes = static function (bool $named): void {
    $routes = [
        '/users' => ['users', 'users'],
        '/orders' => ['orders', 'orders'],
        '/search' => ['search', 'search'],
    ];

    foreach ($routes as $uri => [$method, $name]) {
        $route = Route::get($uri, [AnalyticsController::class, $method]);

        if ($named) {
            $route->name('analytics.' . $name);
        }
    }
};

$configuredRoles = config('analytics.roles', ['analyst', 'admin']);
$roles = is_array($configuredRoles)
    ? array_values(array_filter(
        $configuredRoles,
        static fn (mixed $role): bool => is_string($role) && $role !== '',
    ))
    : [];

if ($roles === []) {
    $roles = ['analyst', 'admin'];
}

$middleware = [Authenticate::class, 'role:' . implode(',', $roles)];

Route::middleware($middleware)
    ->prefix('analytics')
    ->group(static function () use ($registerAnalyticsRoutes): void {
        $registerAnalyticsRoutes(true);
    });

Route::middleware($middleware)
    ->prefix('api/v1/analytics')
    ->group(static function () use ($registerAnalyticsRoutes): void {
        $registerAnalyticsRoutes(false);
    });
