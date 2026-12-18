<?php

declare(strict_types=1);

namespace Iconshed\Laravel;

use Illuminate\Support\ServiceProvider;

final class IconshedServiceProvider extends ServiceProvider
{
    private const CONFIG_PATH = __DIR__.'/../../config/iconshed.php';

    public function register(): void
    {
        $this->mergeConfigFrom(self::CONFIG_PATH, 'iconshed');
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                self::CONFIG_PATH => $this->app->configPath('iconshed.php'),
            ], 'iconshed-config');
        }
    }
}
