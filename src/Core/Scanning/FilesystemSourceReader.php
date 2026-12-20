<?php

declare(strict_types=1);

namespace Iconshed\Core\Scanning;

final readonly class FilesystemSourceReader implements SourceReader
{
    public function read(string $root, string $path): SourceFile|ScanWarning
    {
        // Silenced because a failed read is reported as a scan warning. One byte more shows a file that is too large.
        $contents = @file_get_contents($root.'/'.$path, length: SourceFile::MAX_BYTES + 1);

        return match (true) {
            $contents === false => new ScanWarning($path, 'The file could not be read and was skipped.'),
            strlen($contents) > SourceFile::MAX_BYTES => new ScanWarning(
                $path,
                sprintf('The file is larger than %d KB and was not scanned. Split it, or check its icons by hand.', intdiv(SourceFile::MAX_BYTES, 1024)),
            ),
            default => new SourceFile($path, $contents),
        };
    }
}
