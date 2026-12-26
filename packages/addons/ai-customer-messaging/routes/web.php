<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Universal\AiMessaging\Http\Controllers\InboxPageController;
use Universal\AiMessaging\Http\Controllers\ChannelManagementPageController;

Route::middleware(['web', 'auth', 'verified'])->group(function (): void {
    Route::get('/admin/ai-messaging/inbox', InboxPageController::class)->name('ai-messaging.inbox.page');
    Route::get('/admin/ai-messaging/channels', ChannelManagementPageController::class)->name('ai-messaging.channels.page');
});
