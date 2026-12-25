<?php

declare(strict_types=1);

namespace Iconshed\Tests\Support;

use ErrorException;
use Illuminate\Support\ServiceProvider;

/**
 * Turns a deprecation in "src/" into an exception. Laravel handles deprecations itself, so PHPUnit does not see them.
 */
final class DeprecationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $source = dirname(__DIR__, 2).DIRECTORY_SEPARATOR.'src'.DIRECTORY_SEPARATOR;
        $laravel = set_error_handler(null);
        restore_error_handler();

        set_error_handler(static function (int $level, string $message, string $file, int $line) use ($source, $laravel): bool {
            if (in_array($level, [E_DEPRECATED, E_USER_DEPRECATED], true) && str_starts_with($file, $source)) {
                throw new ErrorException($message, 0, $level, $file, $line);
            }

            return $laravel !== null && $laravel($level, $message, $file, $line) !== false;
        });
    }
}
