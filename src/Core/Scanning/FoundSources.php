<?php

declare(strict_types=1);

namespace Iconshed\Core\Scanning;

final readonly class FoundSources
{
    /**
     * @param  list<string>  $files  Sorted paths relative to the project root, with forward slashes.
     * @param  list<ScanWarning>  $warnings
     */
    public function __construct(
        public array $files,
        public array $warnings,
    ) {}
}
