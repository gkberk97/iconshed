<?php

declare(strict_types=1);

namespace Iconshed\Tests;

use Iconshed\Laravel\IconshedServiceProvider;

final class IconshedServiceProviderTest extends TestCase
{
    public function test_provider_is_loaded_and_config_is_merged(): void
    {
        $this->assertNotNull($this->app);
        $this->assertTrue($this->app->providerIsLoaded(IconshedServiceProvider::class));

        $this->assertSame(
            ['app', 'resources/views', 'routes', 'config'],
            config('iconshed.paths'),
        );
        $this->assertSame(['local'], config('iconshed.download.environments'));
    }

    public function test_config_can_be_published(): void
    {
        $paths = IconshedServiceProvider::pathsToPublish(IconshedServiceProvider::class, 'iconshed-config');

        $this->assertSame([config_path('iconshed.php')], array_values($paths));
        $this->assertFileEquals(__DIR__.'/../config/iconshed.php', (string) array_key_first($paths));
    }
}
