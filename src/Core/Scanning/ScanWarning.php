<?php

declare(strict_types=1);

namespace Iconshed\Core\Scanning;

final readonly class ScanWarning
{
    /**
     * @param  string  $file  Path relative to the project root.
     */
    public function __construct(
        public string $file,
        public string $message,
        public ?int $line = null,
    ) {}
}
