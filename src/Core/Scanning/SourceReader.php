<?php

declare(strict_types=1);

namespace Iconshed\Core\Scanning;

interface SourceReader
{
    public function read(string $root, string $path): SourceFile|ScanWarning;
}
