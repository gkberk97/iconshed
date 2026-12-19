<?php

declare(strict_types=1);

namespace Iconshed\Core\Scanning;

final readonly class SourceFile
{
    /**
     * @param  string  $path  Path relative to the project root, with forward slashes.
     */
    public function __construct(
        public string $path,
        public string $contents,
    ) {}

    /**
     * @param  int  $offset  Byte offset in the contents.
     */
    public function lineAt(int $offset): int
    {
        return 1 + (int) preg_match_all('/\r\n|\n|\r/', substr($this->contents, 0, $offset));
    }

    public function hasValidEncoding(): bool
    {
        return preg_match('//u', $this->contents) === 1;
    }
}
