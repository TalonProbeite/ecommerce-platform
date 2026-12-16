<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\ChatController;
use App\Http\Controllers\Api\V1\ConversationController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\ReindexController;
use App\Http\Middleware\Authenticate;
use Illuminate\Support\Facades\Route;

$uuid = '[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}';

Route::pattern('id', $uuid);

Route::prefix('recommendations')->group(function (): void {
    Route::get('/health', HealthController::class)->name('recommendations.health');

    Route::middleware(Authenticate::class)->group(function (): void {
        Route::post('/chat', ChatController::class)
            ->middleware('throttle:recommendation-chat')
            ->name('recommendations.chat');

        Route::get('/conversations/{id}', [ConversationController::class, 'show'])
            ->name('recommendations.conversations.show');

        Route::delete('/conversations/{id}', [ConversationController::class, 'destroy'])
            ->name('recommendations.conversations.destroy');

        Route::post('/reindex', ReindexController::class)
            ->middleware('role:admin')
            ->name('recommendations.reindex');
    });
});
