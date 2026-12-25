<?php

declare(strict_types=1);

namespace Universal\Newspaper;

use Illuminate\Support\ServiceProvider;
use Universal\Newspaper\Editorial\EditorialWorkflowManager;
use Universal\Newspaper\PublicSite\PublicNewsQuery;

final class NewspaperServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(EditorialWorkflowManager::class);
        $this->app->scoped(PublicNewsQuery::class);
    }
}
