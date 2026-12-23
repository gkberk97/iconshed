<?php

declare(strict_types=1);

namespace Iconshed\Core\Scanning;

/**
 * Resolves paths as they are now and tells whether they lie in the project. Its warnings are the caller's to silence.
 */
// standards-exception(no early abstraction): the finder and the reader must apply the same security rule, S-114
final readonly class PathResolver
{
    private const IS_WINDOWS = PHP_OS_FAMILY === 'Windows';

    /**
     * PHP remembers resolved paths for two minutes and does not notice when another process changes a link on them,
     * so a link to outside could pass as inside.
     */
    public function resolve(string $path): string|false
    {
        clearstatcache(true);
        $resolved = realpath($path);

        // Windows resolves a link to its target as it was written, which can name a directory in another form than
        // its real path, such as a short 8.3 name.
        return self::IS_WINDOWS && $resolved !== false ? realpath($resolved) : $resolved;
    }

    /**
     * Both paths as resolve() gives them.
     */
    public function isInside(string $project, string $path): bool
    {
        // Trimmed, so that a project at the root of a drive does not end in two separators. Elsewhere than on
        // Windows a backslash is part of a name.
        return str_starts_with($path, rtrim($project, self::IS_WINDOWS ? '/\\' : '/').DIRECTORY_SEPARATOR);
    }
}
