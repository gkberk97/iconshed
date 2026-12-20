<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

return (new Configuration)
    // Testbench installs laravel/framework, which replaces illuminate/support.
    ->ignoreErrorsOnPackage('laravel/framework', [ErrorType::SHADOW_DEPENDENCY])
    ->ignoreErrorsOnPackage('illuminate/support', [ErrorType::UNUSED_DEPENDENCY])
    // Part of orchestra/testbench, which pins its version.
    ->ignoreErrorsOnPackage('orchestra/testbench-core', [ErrorType::SHADOW_DEPENDENCY])
    // PHPStan brings its own copy, which its rules must use.
    ->ignoreErrorsOnPackage('nikic/php-parser', [ErrorType::SHADOW_DEPENDENCY])
    // Registering the icon sets is work for the commands phase. Remove this line then.
    ->ignoreErrorsOnPackage('blade-ui-kit/blade-icons', [ErrorType::UNUSED_DEPENDENCY])
    // Optional: the test that uses it is skipped where it is missing, as on Windows.
    ->ignoreErrorsOnExtension('ext-posix', [ErrorType::SHADOW_DEPENDENCY]);
