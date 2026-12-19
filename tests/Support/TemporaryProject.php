<?php

declare(strict_types=1);

namespace Iconshed\Tests\Support;

use RuntimeException;

final readonly class TemporaryProject
{
    public string $root;

    public function __construct()
    {
        $this->root = sys_get_temp_dir().'/iconshed-'.bin2hex(random_bytes(8));
        $this->createDirectory($this->root);
    }

    public function write(string $path, string $contents = ''): void
    {
        $file = $this->root.'/'.$path;

        if (! is_dir(dirname($file))) {
            $this->createDirectory(dirname($file));
        }

        if (file_put_contents($file, $contents) === false) {
            throw new RuntimeException("Could not write {$file}.");
        }
    }

    public function link(string $target, string $link): void
    {
        if (! symlink($this->root.'/'.$target, $this->root.'/'.$link)) {
            throw new RuntimeException("Could not link {$link}.");
        }
    }

    public function delete(): void
    {
        $this->deleteDirectory($this->root);
    }

    private function createDirectory(string $directory): void
    {
        if (! mkdir($directory, recursive: true)) {
            throw new RuntimeException("Could not create {$directory}.");
        }
    }

    private function deleteDirectory(string $directory): void
    {
        foreach (array_diff(scandir($directory) ?: [], ['.', '..']) as $entry) {
            $path = $directory.'/'.$entry;

            if (is_link($path)) {
                // Windows removes links to directories with rmdir().
                PHP_OS_FAMILY === 'Windows' && is_dir($path) ? rmdir($path) : unlink($path);
            } elseif (is_dir($path)) {
                $this->deleteDirectory($path);
            } else {
                unlink($path);
            }
        }

        rmdir($directory);
    }
}
