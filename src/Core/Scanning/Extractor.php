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
     * Problems in the file are returned as warnings, not thrown: an exception stops
     * the whole scan. This includes input such as an empty icon name.
     *
     * The contents can be invalid UTF-8. The "u" regex modifier fails on such a
     * file, so an extractor must not depend on it.
     */
    public function extract(SourceFile $file): ExtractionResult;
}
