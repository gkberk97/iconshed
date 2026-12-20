<?php

declare(strict_types=1);

namespace Iconshed\Core\Scanning;

final readonly class FilesystemSourceReader implements SourceReader
{
    public function read(string $root, string $path): SourceFile|ScanWarning
    {
        // Silenced because a failed read is reported as a scan warning.
        $contents = @file_get_contents($root.'/'.$path);

        return $contents === false
            ? new ScanWarning($path, 'The file could not be read and was skipped.')
            : new SourceFile($path, $contents);
    }
}
