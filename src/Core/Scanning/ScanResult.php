<?php

declare(strict_types=1);

namespace Iconshed\Core\Scanning;

final readonly class ScanResult
{
    /**
     * @param  list<IconUsage>  $usages  Sorted by file, line and name.
     * @param  list<ScanWarning>  $warnings  Sorted by file and line.
     */
    public function __construct(
        public array $usages,
        public array $warnings,
    ) {}
}
