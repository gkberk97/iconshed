<?php

declare(strict_types=1);

namespace Iconshed\Tests;

use Iconshed\Laravel\IconshedServiceProvider;
use Orchestra\Testbench\TestCase as Testbench;

abstract class TestCase extends Testbench
{
    /**
     * @return list<class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [IconshedServiceProvider::class];
    }
}
