<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Universal\AiMessaging\Http\Controllers\InboundWebhookController;

Route::prefix('api/ai-messaging')->name('ai-messaging.')->group(function (): void {
    Route::post('/channels/{channel}/inbound', InboundWebhookController::class)
        ->whereNumber('channel')
        ->middleware('throttle:120,1')
        ->name('webhooks.inbound');
});