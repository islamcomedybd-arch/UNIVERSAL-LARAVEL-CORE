<?php

declare(strict_types=1);

namespace Universal\\Core;

use Illuminate\\Support\\ServiceProvider;
use Universal\\Core\\Authorization\\CoreAccess;
use Universal\\Core\\Tenancy\\EnsureBranch;
use Universal\\Core\\Tenancy\\EnsureTenant;
use Universal\\Core\\Tenancy\\TenantContext;

final class CoreServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/universal-core.php', 'universal-core');

        $this->app->scoped(TenantContext::class);
        $this->app->singleton(CoreAccess::class);
    }

    public function boot(): void
    {
        $this->publishes([
            __DIR__.'/../config/universal-core.php' => config_path('universal-core.php'),
        ], 'universal-core-config');

        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');

        $this->app['router']->aliasMiddleware('core.tenant', EnsureTenant::class);
        $this->app['router']->aliasMiddleware('core.branch', EnsureBranch::class);
    }
}