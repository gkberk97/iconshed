<?php

declare(strict_types=1);

namespace Iconshed\Core\Scanning\Php;

/**
 * Completes class names with the imports of the file, as in "use A\B as C".
 */
final class ClassImports
{
    /** @var array<string, array{string, int}>|null Full class name and end of the import by alias, in lower case. */
    private ?array $imports = null;

    /**
     * @param  array<int, int>  $classBodies  The end of each class body by its start.
     */
    public function __construct(private readonly PhpTokens $tokens, private readonly array $classBodies) {}

    /**
     * The name as the imports of the file complete it, or null if they do not mention it. An import counts only for
     * the code after it.
     *
     * @param  int  $index  Where the name stands.
     */
    public function fullName(string $name, int $index): ?string
    {
        if (str_starts_with($name, '\\')) {
            return substr($name, 1);
        }

        [$first, $rest] = [...explode('\\', $name, 2), null];
        [$import, $importedAt] = ($this->imports ??= $this->findImports())[$first] ?? [null, 0];

        return match (true) {
            $import === null || $importedAt > $index => null,
            $rest === null => $import,
            default => "{$import}\\{$rest}",
        };
    }

    /**
     * @return array<string, array{string, int}>
     */
    private function findImports(): array
    {
        $imports = [];
        $statementEnds = new TokenSearch($this->tokens, ';', T_CLOSE_TAG, T_USE, ')', ']', '}');

        for ($index = 0; $index < $this->tokens->count; $index++) {
            // Inside a class, "use" names a trait. A body left open can end where the next one starts.
            while (isset($this->classBodies[$index])) {
                $index = $this->classBodies[$index];
            }

            // "use function A, B as C" and "use const" import no classes, whatever the names look like.
            if (! $this->tokens->is($index, T_USE) || $this->tokens->is($index + 1, T_FUNCTION, T_CONST)) {
                continue;
            }

            $end = $statementEnds->from($index + 1) ?? $this->tokens->count;

            // Only a statement ending with ";", a closing tag or the file imports: a "use" in brackets belongs to a closure,
            // and one cut short by the next "use" is broken.
            if ($end < $this->tokens->count && ! $this->tokens->is($end, ';', T_CLOSE_TAG)) {
                continue;
            }

            foreach ($this->importedNames($index + 1, $end) as [$alias, $name]) {
                $imports[$alias] = [$name, $end];
            }
        }

        return $imports;
    }

    /**
     * Reads "A\B", "A\B as C" and "A\{B, C as D}". Imported functions and constants have another form.
     * A group in a group is a syntax error, and reading one would take time and memory for each level.
     *
     * @return list<array{string, string}> Alias and full name.
     */
    private function importedNames(int $start, int $end, string $prefix = ''): array
    {
        $names = [];

        foreach ($this->tokens->splitAtCommas($start, $end) as [$from, $to]) {
            $name = strtolower($prefix.ltrim($this->tokens->all[$from]->text, '\\'));
            $closing = $this->tokens->closingOf($from + 2);

            if ($to === $from + 1) {
                $names[] = [substr((string) strrchr("\\{$name}", '\\'), 1), $name];
            } elseif ($to === $from + 3 && $this->tokens->is($from + 1, T_AS)) {
                $names[] = [strtolower($this->tokens->all[$from + 2]->text), $name];
            } elseif ($prefix === '' && $this->tokens->is($from + 1, T_NS_SEPARATOR) && $closing !== null) {
                $names = [...$names, ...$this->importedNames($from + 3, $closing, $name.'\\')];
            }
        }

        return $names;
    }
}
