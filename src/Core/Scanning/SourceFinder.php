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
    public function __construct(
        private ?Closure $beforeReadingLink = null,
        private PathResolver $paths = new PathResolver,
    ) {}

    /**
     * @param  list<string>  $paths  Files or directories relative to the root.
     */
    public function find(string $root, array $paths): FoundSources
    {
        // A failure is a result here. Its warning must not stop the scan where warnings become exceptions, and "@"
        // does not keep it from an error handler.
        set_error_handler(static fn (): bool => true);

        try {
            return $this->findAll($root, $paths);
        } finally {
            restore_error_handler();
        }
    }

    /**
     * @param  list<string>  $paths
     */
    private function findAll(string $root, array $paths): FoundSources
    {
        $files = [];
        $warnings = [];
        // Thread-safe builds of PHP answer is_file() and the like from the realpath cache too; see PathResolver.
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
                return $this->warn($current, 'The configured path is in an excluded directory and was not scanned. Remove it from the scanned paths, or check its icons by hand.');
            }
        }

        return match (true) {
            is_file($root.'/'.$current) => $this->findFile($root, $current),
            is_dir($root.'/'.$current) => $this->walk($root, $current),
            default => $this->warn($current, 'The configured path does not exist or is not a regular file or directory. Check its spelling and permissions, or remove it from the scanned paths.'),
        };
    }

    private function walk(string $root, string $directory): FoundSources
    {
        $entries = scandir($root.'/'.$directory);

        if ($entries === false) {
            return $this->warn($directory, 'The directory could not be read and was skipped. Check its permissions, or run the scan again if it changed meanwhile.');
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
                default => $this->warn($path, 'This is not a readable file or directory and was skipped. Check its permissions and, for a link, its target, or leave its folder out of the scanned paths.'),
            };

            array_push($files, ...$found->files);
            array_push($warnings, ...$found->warnings);
        }

        return new FoundSources($files, $warnings);
    }

    private function findFile(string $root, string $path): FoundSources
    {
        $isOutside = is_link($root.'/'.$path) && $this->leadsOutside($root, $path);

        for ($check = 1; $isOutside && $check < self::LINK_CHECKS; $check++) {
            $isOutside = $this->leadsOutside($root, $path);
        }

        return $isOutside
            ? $this->warn($path, 'The file is a symbolic link to outside the project and was not scanned. Replace it with a copy, or check its icons by hand.')
            : new FoundSources([$path], []);
    }

    /**
     * A link inside the project is followed, also into an excluded directory: someone linked that file on purpose.
     * Links that form a loop, or are too many, count as outside. A target or project that is gone since the file was
     * found, as during a checkout, does not: it can be back when the reader opens the file, which checks the link again.
     */
    private function leadsOutside(string $root, string $path): bool
    {
        $project = $this->paths->resolve($root);
        $last = $this->lastLinkTarget($root.'/'.$path);
        $target = $this->paths->resolve($last);

        if ($project === false || $target === false) {
            return is_link($last);
        }

        return ! $this->paths->isInside($project, $target);
    }

    /**
     * Windows resolves a link to its target as it was written, which can name the project in another form than
     * the real path of the root, such as a short 8.3 name. The real path of the last target has the same form.
     */
    private function lastLinkTarget(string $link): string
    {
        for ($hops = 0; $hops < self::MAX_LINK_HOPS && is_link($link); $hops++) {
            $this->beforeReadingLink?->__invoke($link);
            // The link can have been replaced since is_link(); the path is then checked as it is now.
            $target = readlink($link);

            if ($target === false) {
                break;
            }

            $isAbsolute = self::IS_WINDOWS ? preg_match(self::ABSOLUTE_PATH, $target) === 1 : str_starts_with($target, '/');
            $link = $isAbsolute ? $target : dirname($link).'/'.$target;
        }

        return $link;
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
        return $this->warn($path, 'The directory is a symbolic link and was not scanned. Make sure that the scanned paths contain its target. If the target is outside the project or in an excluded directory, check its icons by hand.');
    }

    private function warn(string $path, string $message): FoundSources
    {
        return new FoundSources([], [new ScanWarning($path, $message)]);
    }
}
