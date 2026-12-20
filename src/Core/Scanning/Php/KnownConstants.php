<?php

declare(strict_types=1);

namespace Iconshed\Core\Scanning\Php;

use PhpToken;

/**
 * Decides whether the value of "Name::CONSTANT" is known without reading another file.
 */
final class KnownConstants
{
    private const FILAMENT_ENUM = 'filament\support\icons\heroicon';

    /** @var list<array{name: string, start: int, end: int, strings: array<string, bool>}>|null Classes by position; "strings" tells which constants are plain strings. */
    private ?array $classes = null;

    /** @var array<string, string>|null Full class name by alias, in lower case. */
    private ?array $imports = null;

    /** @var array{int, string}|null Number of namespace declarations, and the name of the first, in lower case. */
    private ?array $namespaces = null;

    public function __construct(private readonly PhpTokens $tokens) {}

    /**
     * @param  int  $index  Index of the class name.
     */
    public function has(int $index): bool
    {
        $class = strtolower($this->tokens->all[$index]->text);
        $constant = $this->tokens->all[$index + 2]->text;

        if (preg_match('/^(?!class$)[a-z_\x80-\xff]/Di', $constant) !== 1) {
            return false;
        }

        if ($class === 'self') {
            return $this->isStringInSelf($index, $constant);
        }

        [$namespaceCount, $namespace] = $this->namespaces ??= $this->findNamespaces();

        // With several namespaces in a file, a short name can mean a class in another file.
        if (! str_starts_with($class, '\\') && $namespaceCount > 1) {
            return false;
        }

        $fullName = $this->fullName($class);
        $ownName = $fullName === null || $namespaceCount > 1 ? null : $this->nameIn($namespace, $fullName);

        // Cases of the enum are the business of the FilamentEnum extractor.
        return match (true) {
            $fullName === self::FILAMENT_ENUM => true,
            $fullName === null => $this->isStringInClass($class, $constant),
            default => $ownName !== null && $this->isStringInClass($ownName, $constant),
        };
    }

    /**
     * @return string|null The class name without the namespace, if the class is directly in it.
     */
    private function nameIn(string $namespace, string $fullName): ?string
    {
        $prefix = $namespace === '' ? '' : "{$namespace}\\";
        $name = str_starts_with($fullName, $prefix) ? substr($fullName, strlen($prefix)) : '';

        return $name === '' || str_contains($name, '\\') ? null : $name;
    }

    /**
     * @return array{int, string}
     */
    private function findNamespaces(): array
    {
        $declarations = array_keys(array_filter($this->tokens->all, static fn (PhpToken $token): bool => $token->id === T_NAMESPACE));
        $first = $declarations[0] ?? null;
        $isNamed = $first !== null && $this->tokens->is($first + 1, T_STRING, T_NAME_QUALIFIED);

        return [count($declarations), $isNamed ? strtolower($this->tokens->all[$first + 1]->text) : ''];
    }

    private function isStringInSelf(int $index, string $constant): bool
    {
        $isString = false;

        // An inner class comes after the one around it, so the last match is "self".
        foreach ($this->classes ??= $this->findClasses() as $class) {
            if ($class['start'] <= $index && $index < $class['end']) {
                $isString = $class['strings'][$constant] ?? false;
            }
        }

        return $isString;
    }

    private function isStringInClass(string $name, string $constant): bool
    {
        $found = [];

        // A class can be declared twice, once in each branch of a condition.
        foreach ($this->classes ??= $this->findClasses() as $class) {
            if ($class['name'] === $name) {
                $found[] = $class['strings'][$constant] ?? false;
            }
        }

        return $found !== [] && ! in_array(false, $found, true);
    }

    /**
     * The name as the imports of the file complete it, or null if they do not mention it.
     */
    private function fullName(string $name): ?string
    {
        if (str_starts_with($name, '\\')) {
            return substr($name, 1);
        }

        [$first, $rest] = [...explode('\\', $name, 2), null];
        $import = ($this->imports ??= $this->findImports())[$first] ?? null;

        return $import === null || $rest === null ? $import : "{$import}\\{$rest}";
    }

    /**
     * @return list<array{name: string, start: int, end: int, strings: array<string, bool>}>
     */
    private function findClasses(): array
    {
        $classes = [];

        for ($index = 0; $index < $this->tokens->count; $index++) {
            // "A::class" and the argument name "class:" do not declare a class.
            if (! $this->tokens->is($index, T_CLASS, T_ENUM, T_INTERFACE, T_TRAIT)
                || $this->tokens->is($index - 1, T_DOUBLE_COLON)
                || $this->tokens->is($index + 1, ':')) {
                continue;
            }

            $start = $this->tokens->find($index, $this->tokens->count, '{');

            if ($start !== null) {
                $end = $this->tokens->closingOf($start) ?? $this->tokens->count;
                $name = $this->tokens->is($index + 1, T_STRING) ? strtolower($this->tokens->all[$index + 1]->text) : '';
                $classes[] = ['name' => $name, 'start' => $start, 'end' => $end, 'strings' => $this->findStrings($start + 1, $end)];
            }
        }

        return $classes;
    }

    /**
     * @return array<string, bool> Whether the value is a plain string, by name of the constant or enum case.
     */
    private function findStrings(int $start, int $end): array
    {
        $strings = [];

        while (($start = $this->tokens->find($start, $end, T_CONST, T_CASE)) !== null) {
            $statementEnd = $this->tokens->find($start, $end, ';') ?? $end;

            foreach ($this->tokens->splitAtCommas($start + 1, $statementEnd) as [$from, $to]) {
                $equals = $this->tokens->find($from, $to, '=');

                if ($equals !== null) {
                    $strings[$this->tokens->all[$equals - 1]->text] = $to === $equals + 2
                        && $this->tokens->is($equals + 1, T_CONSTANT_ENCAPSED_STRING);
                }
            }

            $start = $statementEnd;
        }

        return $strings;
    }

    /**
     * @return array<string, string>
     */
    private function findImports(): array
    {
        $imports = [];

        for ($index = 0; $index < $this->tokens->count; $index++) {
            // Inside a class, "use" names a trait.
            if (! $this->tokens->is($index, T_USE) || $this->isInClass($index)) {
                continue;
            }

            $end = $this->tokens->find($index, $this->tokens->count, ';') ?? $this->tokens->count;

            foreach ($this->importedNames($index + 1, $end) as [$alias, $name]) {
                $imports[$alias] = $name;
            }
        }

        return $imports;
    }

    private function isInClass(int $index): bool
    {
        foreach ($this->classes ??= $this->findClasses() as $class) {
            if ($class['start'] <= $index && $index < $class['end']) {
                return true;
            }
        }

        return false;
    }

    /**
     * Reads "A\B", "A\B as C" and "A\{B, C as D}". Imported functions and constants have another form.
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
            } elseif ($this->tokens->is($from + 1, T_NS_SEPARATOR) && $closing !== null) {
                $names = [...$names, ...$this->importedNames($from + 3, $closing, $name.'\\')];
            }
        }

        return $names;
    }
}
