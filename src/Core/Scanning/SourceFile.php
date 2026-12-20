<?php

declare(strict_types=1);

namespace Iconshed\Core\Scanning;

use InvalidArgumentException;

final class SourceFile
{
    /**
     * Larger files are not scanned: running out of memory cannot be caught and would stop the whole run.
     * PHP tokens of the densest file of this size took 94 MB, see S-103.
     */
    public const MAX_BYTES = 512 * 1024;

    /** @var list<int>|null Byte offset of each line start, computed on first use. */
    private ?array $lineStarts = null;

    /**
     * @param  string  $path  Path relative to the project root, with forward slashes.
     */
    public function __construct(
        public readonly string $path,
        public readonly string $contents,
    ) {}

    /**
     * @param  int  $offset  Byte offset in the contents.
     */
    public function lineAt(int $offset): int
    {
        if ($offset < 0 || $offset > strlen($this->contents)) {
            throw new InvalidArgumentException("Offset {$offset} is outside {$this->path}.");
        }

        $starts = $this->lineStarts ??= $this->findLineStarts();
        $low = 0;
        $high = count($starts) - 1;

        while ($low < $high) {
            $middle = intdiv($low + $high + 1, 2);

            if ($starts[$middle] <= $offset) {
                $low = $middle;
            } else {
                $high = $middle - 1;
            }
        }

        return $low + 1;
    }

    public function hasValidEncoding(): bool
    {
        return preg_match('//u', $this->contents) === 1;
    }

    /**
     * @return list<int>
     */
    private function findLineStarts(): array
    {
        $starts = [0];
        $offset = 0;
        $length = strlen($this->contents);

        while (($offset += strcspn($this->contents, "\r\n", $offset)) < $length) {
            $offset += substr($this->contents, $offset, 2) === "\r\n" ? 2 : 1;
            $starts[] = $offset;
        }

        return $starts;
    }
}
