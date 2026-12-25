<?php

declare(strict_types=1);

namespace Iconshed\Core\Scanning;

use Closure;

/**
 * Reads a file only if it still lies in the project: a link to outside can take its place after it was found. S-114.
 *
 * @phpstan-type Status array{dev: int, ino: int, mode: int}
 */
final readonly class FilesystemSourceReader implements SourceReader
{
    private const FILE_TYPE_MASK = 0o170000;

    private const REGULAR_FILE = 0o100000;

    private const LINK = 0o120000;

    private const UNREADABLE = 'The file could not be read and was skipped. Check its permissions, or run the scan again if it changed meanwhile.';

    /** A harmless change, such as an editor saving the file, is over at the second attempt. */
    private const ATTEMPTS = 2;

    /**
     * @param  (Closure(ReadStep): void)|null  $beforeStep  A seam for tests that change the path at that moment.
     * @param  (Closure(Status, ReadStep): Status)|null  $changeStatus  A seam for tests of file systems without inodes.
     */
    public function __construct(
        private ?Closure $beforeStep = null,
        private ?Closure $changeStatus = null,
        private PathResolver $paths = new PathResolver,
    ) {}

    /**
     * A failure is a result here. Its warning must not stop the scan where warnings become exceptions, and "@" does
     * not keep it from an error handler.
     */
    public function read(string $root, string $path): SourceFile|ScanWarning
    {
        set_error_handler(static fn (): bool => true);

        try {
            return $this->readChecked($root, $path);
        } finally {
            restore_error_handler();
        }
    }

    private function readChecked(string $root, string $path): SourceFile|ScanWarning
    {
        $opened = null;

        for ($attempt = 1; $attempt <= self::ATTEMPTS; $attempt++) {
            if ($attempt > 1) {
                $this->beforeStep?->__invoke(ReadStep::Reopen);
            }

            // fopen() follows links as PHP remembers them, see PathResolver.
            clearstatcache(true);
            // Opened without waiting ("n"): a named pipe can take the place of the file after discovery,
            // and reading it would wait for a writer forever.
            $handle = fopen($root.'/'.$path, 'rbn');

            if ($handle === false) {
                // A file that could be opened before was there.
                $opened = $opened === null ? null : OpenedFile::Changed;

                break;
            }

            $opened = $this->identify($handle, $root, $path);
            $contents = $opened === OpenedFile::InProject ? $this->readContents($handle) : false;
            fclose($handle);

            if ($opened === OpenedFile::InProject) {
                return $this->createSourceFile($path, $contents);
            }
        }

        return new ScanWarning($path, match ($opened) {
            OpenedFile::Outside => 'The file is a symbolic link to outside the project and was not scanned. Replace it with a copy, or check its icons by hand.',
            OpenedFile::NotRegular => 'The file is not a regular file, such as a pipe, a device or a directory, and was skipped. Replace it with a PHP file, or leave its folder out of the scanned paths.',
            OpenedFile::Changed => 'The file changed during the scan and was skipped. Run the scan again.',
            default => self::UNREADABLE,
        });
    }

    /**
     * Compares the opened file with the one the path leads to: a check of the path alone could look at another file
     * than the one that was opened.
     *
     * @param  resource  $handle
     */
    private function identify($handle, string $root, string $path): OpenedFile
    {
        $this->beforeStep?->__invoke(ReadStep::IdentifyHandle);
        $status = fstat($handle);

        // If fstat fails on an open handle, the file counts as not regular: the safe side.
        if ($status === false || ! $this->hasType($status['mode'], self::REGULAR_FILE)) {
            return OpenedFile::NotRegular;
        }

        $status = $this->changeStatus?->__invoke($status, ReadStep::IdentifyHandle) ?? $status;
        $this->beforeStep?->__invoke(ReadStep::ResolveProject);
        $project = $this->paths->resolve($root);
        $this->beforeStep?->__invoke(ReadStep::ResolvePath);
        $target = $this->paths->resolve($root.'/'.$path);

        return match (true) {
            $project === false || $target === false => OpenedFile::Changed,
            ! $this->paths->isInside($project, $target) => OpenedFile::Outside,
            default => $this->compare($status, $project, $target),
        };
    }

    /**
     * @param  Status  $opened
     */
    private function compare(array $opened, string $project, string $target): OpenedFile
    {
        $this->beforeStep?->__invoke(ReadStep::CompareFile);
        clearstatcache(true);
        $found = lstat($target);

        if ($found === false || $this->hasType($found['mode'], self::LINK)) {
            return OpenedFile::Changed;
        }

        if (! $this->hasType($found['mode'], self::REGULAR_FILE)) {
            return OpenedFile::NotRegular;
        }

        $found = $this->changeStatus?->__invoke($found, ReadStep::CompareFile) ?? $found;
        // Without an inode, as on some network file systems, only the path can be checked: skipping every file
        // there would hide all icons. Accepted by the owner, see S-114.
        $isIdentified = $opened['ino'] !== 0 && $found['ino'] !== 0;

        if ($isIdentified && [$opened['dev'], $opened['ino']] !== [$found['dev'], $found['ino']]) {
            return OpenedFile::Changed;
        }

        // The directories above can have become links since the path was resolved.
        $this->beforeStep?->__invoke(ReadStep::ResolveAgain);
        $again = $this->paths->resolve($target);

        return match (true) {
            $again === $target => OpenedFile::InProject,
            $again === false || $this->paths->isInside($project, $again) => OpenedFile::Changed,
            default => OpenedFile::Outside,
        };
    }

    /**
     * @param  resource  $handle
     */
    private function readContents($handle): string|false
    {
        // Some network and FUSE file systems do not wait for a regular file without blocking either, and a
        // read that stops early would look like a whole file.
        stream_set_blocking($handle, true);

        $hasFailed = false;
        // After an error in the middle PHP gives what it has read so far, even "", and only a warning tells.
        set_error_handler(static function () use (&$hasFailed): bool {
            return $hasFailed = true;
        });

        try {
            // One byte more shows a file that is too large.
            $contents = stream_get_contents($handle, SourceFile::MAX_BYTES + 1);
        } finally {
            restore_error_handler();
        }

        return $hasFailed ? false : $contents;
    }

    private function createSourceFile(string $path, string|false $contents): SourceFile|ScanWarning
    {
        return match (true) {
            $contents === false => new ScanWarning($path, self::UNREADABLE),
            strlen($contents) > SourceFile::MAX_BYTES => new ScanWarning(
                $path,
                sprintf('The file is larger than %d KB and was not scanned. Split it, or check its icons by hand.', intdiv(SourceFile::MAX_BYTES, 1024)),
            ),
            default => new SourceFile($path, $contents),
        };
    }

    private function hasType(int $mode, int $type): bool
    {
        return ($mode & self::FILE_TYPE_MASK) === $type;
    }
}
