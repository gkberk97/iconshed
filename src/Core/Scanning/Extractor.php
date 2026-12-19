<?php

declare(strict_types=1);

namespace Iconshed\Core\Scanning;

/**
 * Recognises one way of writing an icon.
 */
interface Extractor
{
    /**
     * @param  string  $path  Path relative to the project root, with forward slashes.
     */
    public function supports(string $path): bool;

    /**
     * Problems in the file are returned as warnings, not thrown.
     */
    public function extract(SourceFile $file): ExtractionResult;
}
