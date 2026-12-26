<?php

declare(strict_types=1);

use Illuminate\\Support\\Facades\\Route;
use Universal\\AiMessaging\\Http\\Controllers\\InboxController;
use Universal\\AiMessaging\\Http\\Controllers\\InboundWebhookController;

Route::prefix('api/ai-messaging')->name('ai-messaging.')->group(function (): void {
    Route::post('/channels/{channel}/inbound', InboundWebhookController::class)
        ->whereNumber('channel')
        ->middleware('throttle:120,1')
        ->name('webhooks.inbound');

    Route::middleware(['auth:sanctum', 'throttle:120,1'])->prefix('inbox')->name('inbox.')->group(function (): void {
        Route::get('/conversations', [InboxController::class, 'index'])->name('conversations.index');
        Route::get('/conversations/{conversation}', [InboxController::class, 'show'])->whereNumber('conversation')->name('conversations.show');
        Route::post('/conversations/{conversation}/assignment', [InboxController::class, 'assign'])->whereNumber('conversation')->name('conversations.assign');
        Route::patch('/conversations/{conversation}/status', [InboxController::class, 'setStatus'])->whereNumber('conversation')->name('conversations.status');
        Route::post('/conversations/{conversation}/messages', [InboxController::class, 'reply'])->whereNumber('conversation')->name('conversations.reply');
    });
});
