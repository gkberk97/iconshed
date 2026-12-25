<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

return (new Configuration)
    // Testbench installs laravel/framework, which replaces illuminate/support.
    ->ignoreErrorsOnPackage('laravel/framework', [ErrorType::SHADOW_DEPENDENCY])
    ->ignoreErrorsOnPackage('illuminate/support', [ErrorType::UNUSED_DEPENDENCY])
    // Part of orchestra/testbench, which pins its version.
    ->ignoreErrorsOnPackageAndPath('orchestra/testbench-core', __DIR__.'/tests', [ErrorType::SHADOW_DEPENDENCY])
    // PHPStan brings its own copy, which its rules must use.
    ->ignoreErrorsOnPackageAndPath('nikic/php-parser', __DIR__.'/tests', [ErrorType::SHADOW_DEPENDENCY])
    // The commands will read the icon sets from it (S-121). Remove this line then.
    ->ignoreErrorsOnPackage('blade-ui-kit/blade-icons', [ErrorType::UNUSED_DEPENDENCY])
    // Optional: the test that uses it is skipped where it is missing, as on Windows.
    ->ignoreErrorsOnExtensionAndPath('ext-posix', __DIR__.'/tests', [ErrorType::SHADOW_DEPENDENCY]);
