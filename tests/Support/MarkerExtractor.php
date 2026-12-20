<?php

declare(strict_types=1);

namespace Iconshed\Tests\Support;

use Iconshed\Core\Scanning\ExtractionResult;
use Iconshed\Core\Scanning\Extractor;
use Iconshed\Core\Scanning\IconUsage;
use Iconshed\Core\Scanning\ScanWarning;
use Iconshed\Core\Scanning\SourceFile;

/**
 * Finds "exact:name", "dynamic:expression" and "warn:message" markers in PHP files.
 */
final readonly class MarkerExtractor implements Extractor
{
    public function supports(string $path): bool
    {
        return str_ends_with($path, '.php');
    }

    public function extract(SourceFile $file): ExtractionResult
    {
        preg_match_all('/(exact|dynamic|warn):(\S+)/', $file->contents, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

        $usages = [];
        $warnings = [];

        foreach ($matches as $match) {
            $line = $file->lineAt($match[0][1]);
            $value = $match[2][0];

            match ($match[1][0]) {
                'exact' => $usages[] = IconUsage::exact($value, $file->path, $line),
                'dynamic' => $usages[] = IconUsage::dynamic($value, $file->path, $line),
                default => $warnings[] = new ScanWarning($file->path, $value, $line),
            };
        }

        return new ExtractionResult($usages, $warnings);
    }
}
