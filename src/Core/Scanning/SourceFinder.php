<?php

declare(strict_types=1);

namespace Iconshed\Core\Scanning;

/**
 * Lists the files below the configured paths. Excluded directories: ADR-0002.
 */
final readonly class SourceFinder
{
    /**
     * @param  list<string>  $paths  Files or directories relative to the root.
     */
    public function find(string $root, array $paths): FoundSources
    {
        $files = [];
        $warnings = [];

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

        if (preg_match('~^(/|[A-Za-z]:)~', $path) === 1 || in_array('..', $segments, true)) {
            return $this->warn($configuredPath, 'The configured path must be relative and inside the project.');
        }

        $current = '';

        foreach ($segments as $segment) {
            $current = $this->join($current, $segment);

            if ($this->isLinkedDirectory($root, $current)) {
                return $this->warnAboutLink($current);
            }

            if ($this->isExcluded($root, $current)) {
                return $this->warn($current, 'The configured path is in an excluded directory.');
            }
        }

        return match (true) {
            is_file($root.'/'.$current) => new FoundSources([$current], []),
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

            if (is_file($root.'/'.$path)) {
                $files[] = $path;

                continue;
            }

            if ($this->isExcluded($root, $path)) {
                continue;
            }

            $found = match (true) {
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
