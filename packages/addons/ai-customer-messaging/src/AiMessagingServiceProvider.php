<?php

declare(strict_types=1);

namespace Universal\AiMessaging;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\DB;
use Universal\Core\Authorization\CoreAccess;
use Universal\Core\Tenancy\TenantContext;
use Universal\AiMessaging\Adapters\InstagramAdapter;
use Universal\AiMessaging\Adapters\MessengerAdapter;
use Universal\AiMessaging\Adapters\TelegramAdapter;
use Universal\AiMessaging\Adapters\WebsiteChatAdapter;
use Universal\AiMessaging\Adapters\WhatsAppCloudAdapter;
use Universal\AiMessaging\Contracts\AiResponder;
use Universal\AiMessaging\Contracts\ChannelAdapterRegistry;
use Universal\AiMessaging\Contracts\ProductCatalog;
use Universal\AiMessaging\Console\DispatchDueFollowUps;
use Universal\AiMessaging\Services\ConfiguredChannelAdapterRegistry;
use Universal\AiMessaging\Services\CustomerMessageOrchestrator;
use Universal\AiMessaging\Services\ChannelConfigurationManager;
use Universal\AiMessaging\Services\ProductCatalogSynchronizer;
use Universal\AiMessaging\Services\FollowUpDispatcher;
use Universal\AiMessaging\Services\OpenAiCompatibleResponder;
use Universal\AiMessaging\Services\TenantProductCatalog;

final class AiMessagingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/ai-messaging.php', 'ai-messaging');
        $this->app->singleton(AiResponder::class, OpenAiCompatibleResponder::class);
        $this->app->singleton(ProductCatalog::class, TenantProductCatalog::class);
        $this->app->singleton(ChannelAdapterRegistry::class, ConfiguredChannelAdapterRegistry::class);
        $this->app->singleton(CustomerMessageOrchestrator::class);
        $this->app->singleton(FollowUpDispatcher::class);
        $this->app->singleton(ChannelConfigurationManager::class);
        $this->app->singleton(ProductCatalogSynchronizer::class);
    }

    public function boot(): void
    {
        Broadcast::channel('tenants.{tenantId}.ai-messaging.{conversationId}', function ($user, int $tenantId, int $conversationId): bool {
            $activeMember = DB::table('user_tenants')
                ->where('tenant_id', $tenantId)
                ->where('user_id', $user->getAuthIdentifier())
                ->where('status', 'active')
                ->exists();
            $activeTenant = DB::table('tenants')->where('id', $tenantId)->where('is_active', true)->exists();
            if (! $activeMember || ! $activeTenant) {
                return false;
            }

            app(TenantContext::class)->setTenant($tenantId, $user);

            return app(CoreAccess::class)->allows($user, 'ai-messaging.inbox.view')
                && DB::table('ai_messaging_conversations')
                    ->where('tenant_id', $tenantId)
                    ->where('id', $conversationId)
                    ->exists();
        });
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadRoutesFrom(__DIR__.'/../routes/api.php');
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'ai-messaging');
        $this->publishes([__DIR__.'/../config/ai-messaging.php' => config_path('ai-messaging.php')], 'ai-messaging-config');
        $this->publishes([__DIR__.'/../resources/widget/ai-messaging-widget.js' => public_path('vendor/ai-messaging/ai-messaging-widget.js')], 'ai-messaging-widget');
        $this->app['config']->set('ai-messaging.channel_adapters', array_merge(
            (array) config('ai-messaging.channel_adapters', []),
            [
                'messenger' => MessengerAdapter::class,
                'instagram' => InstagramAdapter::class,
                'whatsapp' => WhatsAppCloudAdapter::class,
                'telegram' => TelegramAdapter::class,
                'website' => WebsiteChatAdapter::class,
            ],
        ));

        if ($this->app->runningInConsole()) {
            $this->commands([DispatchDueFollowUps::class]);
        }
    }
}