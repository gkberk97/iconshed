<?php

declare(strict_types=1);

namespace Iconshed\Tests;

use Iconshed\Laravel\IconshedServiceProvider;
use Iconshed\Tests\Support\DeprecationServiceProvider;
use Orchestra\Testbench\TestCase as Testbench;

abstract class TestCase extends Testbench
{
    /**
     * @return list<class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [DeprecationServiceProvider::class, IconshedServiceProvider::class];
    }
}
