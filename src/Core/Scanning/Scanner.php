<?php

declare(strict_types=1);

namespace Iconshed\Core\Scanning;

final readonly class Scanner
{
    /**
     * @param  list<Extractor>  $extractors
     */
    public function __construct(
        private SourceFinder $finder,
        private SourceReader $reader,
        private array $extractors,
    ) {}

    /**
     * @param  string  $root  Absolute path of the project.
     * @param  list<string>  $paths  Files or directories relative to the root.
     */
    public function scan(string $root, array $paths): ScanResult
    {
        $found = $this->finder->find($root, $paths);
        $usages = [];
        $warnings = $found->warnings;

        foreach ($found->files as $path) {
            $result = $this->scanFile($root, $path);

            array_push($usages, ...$result->usages);
            array_push($warnings, ...$result->warnings);
        }

        usort($usages, static fn (IconUsage $a, IconUsage $b): int => strcmp($a->file, $b->file)
            ?: $a->line <=> $b->line
            ?: strcmp($a->name ?? $a->expression ?? '', $b->name ?? $b->expression ?? ''));

        usort($warnings, static fn (ScanWarning $a, ScanWarning $b): int => strcmp($a->file, $b->file)
            ?: ($a->line ?? 0) <=> ($b->line ?? 0)
            ?: strcmp($a->message, $b->message));

        return new ScanResult($usages, $warnings);
    }

    private function scanFile(string $root, string $path): ExtractionResult
    {
        $extractors = array_filter(
            $this->extractors,
            static fn (Extractor $extractor): bool => $extractor->supports($path),
        );

        if ($extractors === []) {
            return new ExtractionResult;
        }

        $file = $this->reader->read($root, $path);

        if ($file instanceof ScanWarning) {
            return new ExtractionResult([], [$file]);
        }

        $usages = [];
        $warnings = $file->hasValidEncoding()
            ? []
            : [new ScanWarning($path, 'The file is not valid UTF-8; it was scanned, but check its icons.')];

        foreach ($extractors as $extractor) {
            $result = $extractor->extract($file);

            array_push($usages, ...$result->usages);
            array_push($warnings, ...$result->warnings);
        }

        return new ExtractionResult($usages, $warnings);
    }
}
