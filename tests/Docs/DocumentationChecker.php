<?php

declare(strict_types=1);

namespace Iconshed\Tests\Docs;

use FilesystemIterator;
use JsonException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;

/**
 * Finds documents, cards, ADRs and version lists that do not agree with each other.
 */
final readonly class DocumentationChecker
{
    private const CARD_SECTIONS = ['Scope', 'Acceptance criteria', 'Tests', 'Dependencies', 'Open questions'];

    public function __construct(private string $root) {}

    /**
     * @return list<string>
     */
    public function problems(): array
    {
        return [
            ...$this->brokenLinks(),
            ...$this->unknownReferences(),
            ...$this->duplicateNumbers(),
            ...$this->cardProblems(),
            ...$this->adrProblems(),
            ...$this->invalidJson(),
            ...$this->versionProblems(),
        ];
    }

    /**
     * @return list<string>
     */
    private function brokenLinks(): array
    {
        $problems = [];

        foreach ($this->files(['*.md', 'docs', 'research'], 'md') as $path) {
            // Links in code are examples. An escaped backtick does not start code. The "x" keeps the text around them apart.
            $text = preg_replace('/^```.*?^```|\\\\[\\\\`]|`[^`\n]*`/ms', 'x', $this->read($path)) ?? '';
            preg_match_all('/\]\((?![a-z]+:)([^)#\s]+)/', $text, $matches);

            foreach ($matches[1] as $target) {
                if (! file_exists(dirname($this->root.'/'.$path).'/'.$target)) {
                    $problems[] = "{$path}: the link to {$target} is broken.";
                }
            }
        }

        return $problems;
    }

    /**
     * Cards and ADRs named anywhere, also in a "TODO(S-101)" in the code, must exist.
     *
     * @return list<string>
     */
    private function unknownReferences(): array
    {
        $known = [...array_keys($this->cards()), ...array_map(static fn (int|string $number): string => "ADR-{$number}", array_keys($this->adrs()))];
        $places = ['*.md', '*.php', '.coderabbit.yaml', '.github', 'config', 'docs', 'research', 'spec', 'src', 'tests'];
        $problems = [];

        foreach ($this->files($places) as $path) {
            // The tests of this class name cards that do not exist.
            if (str_starts_with($path, 'tests/Docs/')) {
                continue;
            }

            preg_match_all('/\b(?:S-\d{3}|ADR-\d{4})\b/', $this->read($path), $matches);

            foreach (array_diff(array_unique($matches[0]), $known) as $reference) {
                $problems[] = "{$path}: {$reference} does not exist.";
            }
        }

        return $problems;
    }

    /**
     * @return list<string>
     */
    private function duplicateNumbers(): array
    {
        $known = [...array_values($this->cards()), ...array_values($this->adrs())];
        $numbered = array_filter(
            $this->files(['docs/sprints', 'docs/adr'], 'md'),
            static fn (string $path): bool => preg_match('/\/(?:S-\d{3}|\d{4}-)[^\/]*$/', $path) === 1,
        );

        return array_values(array_map(
            static fn (string $path): string => "{$path}: another file has the same number.",
            array_diff($numbered, $known),
        ));
    }

    /**
     * @return list<string>
     */
    private function cardProblems(): array
    {
        preg_match_all('/^\| \[(S-\d{3})\]\(([^)]+)\) \| (.+?) \|/m', $this->read('docs/sprints/README.md'), $rows, PREG_SET_ORDER);
        $listed = [];
        $problems = [];

        foreach ($rows as [, $card, $file, $title]) {
            $listed[$card] = [$file, "# {$card}: {$title}"];
        }

        foreach ($this->cards() as $card => $path) {
            $contents = $this->read($path);
            [$file, $heading] = $listed[$card] ?? [null, null];

            if ($file !== basename($path)) {
                $problems[] = "{$path}: the sprint README does not list this card.";
            } elseif (strtok($contents, "\n") !== $heading) {
                $problems[] = "{$path}: the title differs from the sprint README.";
            }

            foreach (self::CARD_SECTIONS as $section) {
                if (! str_contains($contents, "\n## {$section}\n")) {
                    $problems[] = "{$path}: the section \"{$section}\" is missing.";
                }
            }
        }

        return $problems;
    }

    /**
     * @return list<string>
     */
    private function adrProblems(): array
    {
        $adrs = $this->adrs();
        $problems = [];

        foreach ($adrs as $number => $path) {
            $contents = $this->read($path);

            if (! str_starts_with($contents, "# ADR-{$number}: ")) {
                $problems[] = "{$path}: the heading must start with \"# ADR-{$number}: \".";
            }

            if (preg_match('/^- \*\*Status:\*\* (?:proposed|accepted|rejected|deprecated|superseded by \[ADR-(\d{4})\].*)$/m', $contents, $status) !== 1) {
                $problems[] = "{$path}: the status is missing or unknown.";
            }

            if (preg_match('/^- \*\*Date:\*\* \d{4}-\d{2}-\d{2}$/m', $contents) !== 1) {
                $problems[] = "{$path}: the date is missing.";
            }

            $successor = $status[1] ?? null;

            if ($successor !== null && ! in_array((string) $number, $this->supersededBy($adrs[$successor] ?? null), true)) {
                $problems[] = "{$path}: ADR-{$successor} does not name ADR-{$number} under \"Supersedes\".";
            }

            foreach ($this->supersededBy($path) as $old) {
                if (isset($adrs[$old]) && preg_match('/^- \*\*Status:\*\* (?:proposed|accepted|rejected|deprecated|superseded by \[ADR-(?!'.$number.'\]))/m', $this->read($adrs[$old])) === 1) {
                    $problems[] = "{$adrs[$old]}: the status must be \"superseded by ADR-{$number}\".";
                }
            }
        }

        return $problems;
    }

    /**
     * @return list<string> Numbers of the ADRs that the given one replaces.
     */
    private function supersededBy(?string $path): array
    {
        if ($path === null || preg_match('/^- \*\*Supersedes:\*\* (.+)$/m', $this->read($path), $line) !== 1) {
            return [];
        }

        // A link target may contain the number of another ADR.
        preg_match_all('/ADR-(\d{4})/', preg_replace('/\]\([^)]*\)/', ']', $line[1]) ?? '', $matches);

        return $matches[1];
    }

    /**
     * @return list<string>
     */
    private function invalidJson(): array
    {
        $problems = [];

        foreach ($this->files(['spec'], 'json') as $path) {
            try {
                json_decode($this->read($path), flags: JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                $problems[] = "{$path}: invalid JSON.";
            }
        }

        return $problems;
    }

    /**
     * CI must test exactly the Laravel versions that composer.json allows.
     *
     * @return list<string>
     */
    private function versionProblems(): array
    {
        preg_match('/"illuminate\/support": "([^"]+)"/', $this->read('composer.json'), $constraint);
        preg_match('/^\s+laravel: \[([^\]]+)\]/m', $this->read('.github/workflows/tests.yml'), $matrix);
        preg_match_all('/\^(\d+)/', $constraint[1] ?? '', $allowed);
        preg_match_all('/\d+/', $matrix[1] ?? '', $tested);

        return $allowed[1] !== [] && $allowed[1] === $tested[0]
            ? []
            : ['composer.json allows Laravel '.implode(', ', $allowed[1]).', but CI tests '.implode(', ', $tested[0]).'.'];
    }

    /**
     * @return array<string, string> Path by card, such as "S-101".
     */
    private function cards(): array
    {
        $cards = [];

        foreach ($this->files(['docs/sprints'], 'md') as $path) {
            if (preg_match('/^S-\d{3}/', basename($path), $match) === 1) {
                $cards[$match[0]] = $path;
            }
        }

        return $cards;
    }

    /**
     * @return array<int|string, string> Path by number, such as "0001".
     */
    private function adrs(): array
    {
        $adrs = [];

        foreach ($this->files(['docs/adr'], 'md') as $path) {
            if (preg_match('/^\d{4}(?=-)/', basename($path), $match) === 1) {
                $adrs[$match[0]] = $path;
            }
        }

        return $adrs;
    }

    /**
     * @param  list<string>  $places  Directories, or files in the root, such as "*.md".
     * @return list<string> Sorted paths relative to the root.
     */
    private function files(array $places, string $extension = '*'): array
    {
        $paths = [];

        foreach ($places as $place) {
            foreach ($this->expand($this->root.'/'.$place) as $file) {
                if ($extension === '*' || str_ends_with($file, ".{$extension}")) {
                    $paths[] = substr($file, strlen($this->root) + 1);
                }
            }
        }

        sort($paths);

        return $paths;
    }

    /**
     * @return list<string>
     */
    private function expand(string $place): array
    {
        if (! is_dir($place)) {
            return glob($place) ?: [];
        }

        $flags = FilesystemIterator::SKIP_DOTS | FilesystemIterator::UNIX_PATHS | FilesystemIterator::KEY_AS_PATHNAME;

        return array_map(strval(...), array_keys(iterator_to_array(
            new RecursiveIteratorIterator(new RecursiveDirectoryIterator($place, $flags)),
        )));
    }

    private function read(string $path): string
    {
        $contents = file_get_contents($this->root.'/'.$path);

        return $contents === false ? throw new RuntimeException("Could not read {$path}.") : str_replace("\r\n", "\n", $contents);
    }
}
