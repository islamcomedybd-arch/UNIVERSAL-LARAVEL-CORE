<?php

declare(strict_types=1);

namespace Universal\Newspaper;

use Illuminate\Support\ServiceProvider;
use Universal\Newspaper\Http\Middleware\EnsureNewspaperPermission;
use Universal\Newspaper\Http\Middleware\EnsureNewspaperTenant;
use Universal\Newspaper\Editorial\EditorialWorkflowManager;
use Universal\Newspaper\PublicSite\PublicNewsQuery;

final class NewspaperServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'newspaper');
        $this->app['router']->aliasMiddleware('newspaper.permission', EnsureNewspaperPermission::class);
        $this->app['router']->aliasMiddleware('newspaper.tenant', EnsureNewspaperTenant::class);
    }

    public function register(): void
    {
        $this->app->scoped(EditorialWorkflowManager::class);
        $this->app->scoped(PublicNewsQuery::class);
    }
}
