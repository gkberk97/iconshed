<?php

declare(strict_types=1);

namespace Iconshed\Core\Scanning;

final readonly class ExtractionResult
{
    /**
     * @param  list<IconUsage>  $usages
     * @param  list<ScanWarning>  $warnings
     */
    public function __construct(
        public array $usages = [],
        public array $warnings = [],
    ) {}
}
