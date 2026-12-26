<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Universal\AiMessaging\Http\Controllers\InboxController;
use Universal\AiMessaging\Http\Controllers\ChannelManagementController;
use Universal\AiMessaging\Http\Controllers\InboundWebhookController;
use Universal\AiMessaging\Http\Controllers\WebsiteWidgetController;
use Universal\AiMessaging\Http\Controllers\ProviderWebhookController;
use Universal\AiMessaging\Http\Controllers\InboxAttachmentController;
use Universal\AiMessaging\Http\Controllers\LeadManagementController;

Route::prefix('api/ai-messaging')->name('ai-messaging.')->group(function (): void {
    Route::get('/channels/{channel}/provider-webhook', [ProviderWebhookController::class, 'verify'])
        ->whereNumber('channel')->middleware('throttle:60,1')->name('provider-webhooks.verify');
    Route::post('/channels/{channel}/provider-webhook', [ProviderWebhookController::class, 'handle'])
        ->whereNumber('channel')->middleware('throttle:120,1')->name('provider-webhooks.handle');
    Route::get('/channels/{channel}/verify-website', [ChannelManagementController::class, 'verifyWebsite'])
        ->whereNumber('channel')->middleware('throttle:10,1')->name('channels.verify-website');

    Route::post('/channels/{channel}/inbound', InboundWebhookController::class)
        ->whereNumber('channel')
        ->middleware('throttle:120,1')
        ->name('webhooks.inbound');

    Route::options('/widget/{channel}/{any?}', [WebsiteWidgetController::class, 'preflight'])
        ->whereNumber('channel')->where('any', '.*')->middleware('throttle:30,1')->name('widget.preflight');
    Route::get('/widget/{channel}/bootstrap', [WebsiteWidgetController::class, 'bootstrap'])
        ->whereNumber('channel')->middleware('throttle:30,1')->name('widget.bootstrap');
    Route::post('/widget/{channel}/messages', [WebsiteWidgetController::class, 'send'])
        ->whereNumber('channel')->middleware('throttle:30,1')->name('widget.messages.send');
    Route::get('/widget/{channel}/messages', [WebsiteWidgetController::class, 'messages'])
        ->whereNumber('channel')->middleware('throttle:30,1')->name('widget.messages.index');

    Route::middleware(['auth:sanctum', 'core.tenant', 'throttle:60,1'])->prefix('channels')->name('channels.')->group(function (): void {
        Route::get('/', [ChannelManagementController::class, 'index'])->name('index');
        Route::post('/', [ChannelManagementController::class, 'store'])->name('store');
        Route::post('/{channel}/verify-telegram', [ChannelManagementController::class, 'verifyTelegram'])->whereNumber('channel')->name('verify-telegram');
        Route::post('/{channel}/enable', [ChannelManagementController::class, 'enable'])->whereNumber('channel')->name('enable');
        Route::post('/{channel}/disable', [ChannelManagementController::class, 'disable'])->whereNumber('channel')->name('disable');
    });

    Route::middleware(['auth:sanctum', 'core.tenant', 'throttle:120,1'])->prefix('inbox')->name('inbox.')->group(function (): void {
        Route::get('/conversations', [InboxController::class, 'index'])->name('conversations.index');
        Route::get('/conversations/{conversation}', [InboxController::class, 'show'])->whereNumber('conversation')->name('conversations.show');
        Route::post('/conversations/{conversation}/assignment', [InboxController::class, 'assign'])->whereNumber('conversation')->name('conversations.assign');
        Route::patch('/conversations/{conversation}/status', [InboxController::class, 'setStatus'])->whereNumber('conversation')->name('conversations.status');
        Route::post('/conversations/{conversation}/messages', [InboxController::class, 'reply'])->whereNumber('conversation')->name('conversations.reply');
        Route::post('/conversations/{conversation}/attachments', [InboxAttachmentController::class, 'store'])->whereNumber('conversation')->name('conversations.attachments.store');
        Route::get('/attachments/{attachment}/download', [InboxAttachmentController::class, 'download'])->whereNumber('attachment')->name('attachments.download');
        Route::get('/leads', [LeadManagementController::class, 'index'])->name('leads.index');
        Route::get('/analytics', [LeadManagementController::class, 'analytics'])->name('analytics.index');
        Route::patch('/conversations/{conversation}/lead', [LeadManagementController::class, 'update'])->whereNumber('conversation')->name('leads.update');
        Route::get('/conversations/{conversation}/lead-activities', [LeadManagementController::class, 'activities'])->whereNumber('conversation')->name('leads.activities');
        Route::post('/conversations/{conversation}/lead-notes', [LeadManagementController::class, 'addNote'])->whereNumber('conversation')->name('leads.notes.store');
    });
});
