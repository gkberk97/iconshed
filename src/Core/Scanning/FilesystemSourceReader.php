<?php

declare(strict_types=1);

namespace Iconshed\Core\Scanning;

final readonly class FilesystemSourceReader implements SourceReader
{
    private const FILE_TYPE_MASK = 0o170000;

    private const REGULAR_FILE = 0o100000;

    public function read(string $root, string $path): SourceFile|ScanWarning
    {
        // Opened without waiting ("n"): a named pipe can take the place of the file after discovery,
        // and reading it would wait for a writer forever. Silenced because a failed open is reported.
        $handle = @fopen($root.'/'.$path, 'rbn');

        if ($handle === false) {
            return new ScanWarning($path, 'The file could not be read and was skipped.');
        }

        // If fstat fails on an open handle, the file counts as not regular: the safe side.
        $isFile = ((fstat($handle)['mode'] ?? 0) & self::FILE_TYPE_MASK) === self::REGULAR_FILE;
        // Some network and FUSE file systems do not wait for a regular file without blocking either, and a
        // read that stops early would look like a whole file.
        if ($isFile) {
            stream_set_blocking($handle, true);
        }

        // One byte more shows a file that is too large.
        $contents = $isFile ? @stream_get_contents($handle, SourceFile::MAX_BYTES + 1) : false;
        fclose($handle);

        return match (true) {
            ! $isFile => new ScanWarning(
                $path,
                'The file is not a regular file, such as a pipe, a device or a directory, and was skipped. Replace it with a PHP file, or leave its folder out of the scanned paths.',
            ),
            $contents === false => new ScanWarning($path, 'The file could not be read and was skipped.'),
            strlen($contents) > SourceFile::MAX_BYTES => new ScanWarning(
                $path,
                sprintf('The file is larger than %d KB and was not scanned. Split it, or check its icons by hand.', intdiv(SourceFile::MAX_BYTES, 1024)),
            ),
            default => new SourceFile($path, $contents),
        };
    }
}
