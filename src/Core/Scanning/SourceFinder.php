<?php

declare(strict_types=1);

namespace Iconshed\Core\Scanning;

use Closure;

/**
 * Lists the files below the configured paths. Excluded directories: ADR-0002.
 */
final readonly class SourceFinder
{
    private const IS_WINDOWS = PHP_OS_FAMILY === 'Windows';

    /** Absolute on any system: a configured path must work everywhere. */
    private const ABSOLUTE_PATH = '~^([/\\\\]|[A-Za-z]:)~';

    /** As many links in a row as Linux follows. */
    private const MAX_LINK_HOPS = 40;

    /** A deploy can repoint the link that is the root after it was resolved and before the target is. */
    private const LINK_CHECKS = 2;

    /**
     * @param  (Closure(string): void)|null  $beforeReadingLink  Called with each link before it is read; a seam for
     *                                                           tests that change the link at that moment.
     */
    public function __construct(private ?Closure $beforeReadingLink = null) {}

    /**
     * @param  list<string>  $paths  Files or directories relative to the root.
     */
    public function find(string $root, array $paths): FoundSources
    {
        $files = [];
        $warnings = [];
        // Thread-safe builds of PHP answer is_file() and the like from the realpath cache too; see realPath().
        clearstatcache(true);

        foreach ($paths as $path) {
            $found = $this->findIn($root, $path);

            // Keyed, because configured paths can overlap.
            foreach ($found->files as $file) {
                $files[$file] = $file;
            }

            foreach ($found->warnings as $warning) {
                $warnings[$warning->file."\0".$warning->message] = $warning;
            }
        }

        sort($files, SORT_STRING);

        return new FoundSources($files, array_values($warnings));
    }

    private function findIn(string $root, string $configuredPath): FoundSources
    {
        $path = str_replace('\\', '/', $configuredPath);
        $segments = array_values(array_diff(explode('/', $path), ['', '.']));

        if (trim($path) === '') {
            return $this->warn($configuredPath, 'The configured path is empty; use "." for the project root.');
        }

        if (preg_match(self::ABSOLUTE_PATH, $path) === 1 || in_array('..', $segments, true)) {
            return $this->warn($configuredPath, 'The configured path must be relative and inside the project.');
        }

        $current = '';

        foreach ($segments as $segment) {
            $current = $this->join($current, $segment);

            if ($this->isLinkedDirectory($root, $current)) {
                return $this->warnAboutLink($current);
            }

            // Only directories are excluded: a file named "storage" is scanned, as it is when found by a walk.
            if (! is_file($root.'/'.$current) && $this->isExcluded($root, $current)) {
                return $this->warn($current, 'The configured path is in an excluded directory.');
            }
        }

        return match (true) {
            is_file($root.'/'.$current) => $this->findFile($root, $current),
            is_dir($root.'/'.$current) => $this->walk($root, $current),
            default => $this->warn($current, 'The configured path does not exist or is not a regular file or directory.'),
        };
    }

    private function walk(string $root, string $directory): FoundSources
    {
        // Silenced because an unreadable directory is reported as a scan warning.
        $entries = @scandir($root.'/'.$directory);

        if ($entries === false) {
            return $this->warn($directory, 'The directory could not be read and was skipped.');
        }

        $files = [];
        $warnings = [];

        foreach (array_diff($entries, ['.', '..']) as $entry) {
            $path = $this->join($directory, $entry);

            $isFile = is_file($root.'/'.$path);

            if (! $isFile && $this->isExcluded($root, $path)) {
                continue;
            }

            $found = match (true) {
                $isFile => $this->findFile($root, $path),
                $this->isLinkedDirectory($root, $path) => $this->warnAboutLink($path),
                is_dir($root.'/'.$path) => $this->walk($root, $path),
                // No access to the entry, a broken link, or a pipe that would block the scan.
                default => $this->warn($path, 'This is not a readable file or directory and was skipped.'),
            };

            array_push($files, ...$found->files);
            array_push($warnings, ...$found->warnings);
        }

        return new FoundSources($files, $warnings);
    }

    private function findFile(string $root, string $path): FoundSources
    {
        $target = is_link($root.'/'.$path) ? $this->targetOf($root, $path) : LinkTarget::Inside;

        for ($check = 1; $target !== LinkTarget::Inside && $check < self::LINK_CHECKS; $check++) {
            $target = $this->targetOf($root, $path);
        }

        return match ($target) {
            LinkTarget::Inside => new FoundSources([$path], []),
            LinkTarget::Outside => $this->warn($path, 'The file is a symbolic link to outside the project and was not scanned.'),
            LinkTarget::Missing => $this->warn($path, 'The file changed during the scan and was skipped. Run the scan again.'),
        };
    }

    /**
     * A link inside the project is followed, also into an excluded directory: someone linked that file on purpose.
     * Links that form a loop, or are too many, count as outside.
     */
    private function targetOf(string $root, string $path): LinkTarget
    {
        $project = $this->realPath($root);
        $last = $this->lastLinkTarget($root.'/'.$path);
        $target = $this->realPath($last);

        if ($project === false || $target === false) {
            return is_link($last) ? LinkTarget::Outside : LinkTarget::Missing;
        }

        // Trimmed, so that a project at the root of a drive does not end in two separators. Elsewhere than on
        // Windows a backslash is part of a name.
        $isInside = str_starts_with($target, rtrim($project, self::IS_WINDOWS ? '/\\' : '/').DIRECTORY_SEPARATOR);

        return $isInside ? LinkTarget::Inside : LinkTarget::Outside;
    }

    /**
     * PHP remembers resolved paths for two minutes and does not notice when another process changes a link on them,
     * so a link to outside could pass as inside.
     */
    private function realPath(string $path): string|false
    {
        clearstatcache(true);

        return realpath($path);
    }

    /**
     * Windows resolves a link to its target as it was written, which can name the project in another form than
     * the real path of the root, such as a short 8.3 name. The real path of the last target has the same form.
     */
    private function lastLinkTarget(string $link): string
    {
        for ($hops = 0; $hops < self::MAX_LINK_HOPS && is_link($link); $hops++) {
            $this->beforeReadingLink?->__invoke($link);
            $target = $this->readLink($link);

            if ($target === false) {
                break;
            }

            $isAbsolute = self::IS_WINDOWS ? preg_match(self::ABSOLUTE_PATH, $target) === 1 : str_starts_with($target, '/');
            $link = $isAbsolute ? $target : dirname($link).'/'.$target;
        }

        return $link;
    }

    /**
     * The link can have been replaced since is_link(); the loop then ends at that path, which is checked as it is
     * now. Its warning must not stop the scan where warnings become exceptions, and "@" does not keep it from an
     * error handler.
     */
    private function readLink(string $link): string|false
    {
        set_error_handler(static fn (): bool => true);

        try {
            return readlink($link);
        } finally {
            restore_error_handler();
        }
    }

    private function isExcluded(string $root, string $path): bool
    {
        return match (basename($path)) {
            'node_modules' => is_dir($root.'/'.$path),
            'storage' => $path === 'storage',
            'vendor' => $path === 'vendor' || is_file($root.'/'.$path.'/autoload.php'),
            default => false,
        };
    }

    private function isLinkedDirectory(string $root, string $path): bool
    {
        return is_link($root.'/'.$path) && is_dir($root.'/'.$path);
    }

    private function join(string $directory, string $entry): string
    {
        return $directory === '' ? $entry : $directory.'/'.$entry;
    }

    private function warnAboutLink(string $path): FoundSources
    {
        return $this->warn($path, 'The directory is a symbolic link and was not scanned.');
    }

    private function warn(string $path, string $message): FoundSources
    {
        return new FoundSources([], [new ScanWarning($path, $message)]);
    }
}
