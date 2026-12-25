<?php

declare(strict_types=1);

namespace Universal\\Core;

use Illuminate\\Support\\ServiceProvider;

final class CoreServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/universal-core.php', 'universal-core');
    }

    public function boot(): void
    {
        $this->publishes([
            __DIR__.'/../config/universal-core.php' => config_path('universal-core.php'),
        ], 'universal-core-config');
    }
}
