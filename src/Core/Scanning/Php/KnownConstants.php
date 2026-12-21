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

    /** @var list<array{name: string, start: int, end: int, isInBlock: bool, strings: array<string, bool>}>|null Classes by start of the body; "strings" tells which constants are plain strings. */
    private ?array $classes = null;

    /** @var array<string, array<string, bool>>|null By class name, whether a constant is a plain string in every declaration of the class. */
    private ?array $classesByName = null;

    /** @var array<int, int|null>|null Position in the classes of the class around each "self", by its index. */
    private ?array $selfClasses = null;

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

        if (preg_match('/^(?![cC][lL][aA][sS][sS]$)[A-Za-z_\x80-\xff]/D', $constant) !== 1) {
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
        $class = ($this->selfClasses ??= $this->findSelfClasses())[$index] ?? null;

        return $class !== null && ($this->classes[$class]['strings'][$constant] ?? false);
    }

    private function isStringInClass(string $name, string $constant): bool
    {
        return ($this->classesByName ??= $this->findClassesByName())[$name][$constant] ?? false;
    }

    /**
     * A class can be declared twice, once in each branch of a condition. One declared only once inside
     * a block, such as "if (! class_exists(...))", can come from another file instead.
     *
     * @return array<string, array<string, bool>>
     */
    private function findClassesByName(): array
    {
        $declarations = [];
        $isOutsideBlocks = [];
        $strings = [];

        foreach ($this->classes ??= $this->findClasses() as $class) {
            $declarations[$class['name']] = ($declarations[$class['name']] ?? 0) + 1;
            // Read only for a class declared once.
            $isOutsideBlocks[$class['name']] = ! $class['isInBlock'];

            foreach (array_keys(array_filter($class['strings'])) as $constant) {
                $strings[$class['name']][$constant] = ($strings[$class['name']][$constant] ?? 0) + 1;
            }
        }

        foreach ($strings as $name => $counts) {
            $isSure = $isOutsideBlocks[$name] || $declarations[$name] > 1;
            $strings[$name] = array_map(static fn (int $count): bool => $isSure && $count === $declarations[$name], $counts);
        }

        return $strings;
    }

    /**
     * One walk finds the class around every "self": bodies are nested, so the innermost one around
     * a token is the last one that started before it and has not ended.
     *
     * @return array<int, int|null>
     */
    private function findSelfClasses(): array
    {
        $classes = $this->classes ??= $this->findClasses();
        $selfClasses = [];
        $open = [];
        $next = 0;

        foreach ($this->tokens->all as $index => $token) {
            if (strcasecmp($token->text, 'self') !== 0) {
                continue;
            }

            for (; isset($classes[$next]) && $classes[$next]['start'] <= $index; $next++) {
                $open[] = $next;
            }

            while ($open !== [] && $classes[$open[count($open) - 1]]['end'] <= $index) {
                array_pop($open);
            }

            $selfClasses[$index] = $open === [] ? null : $open[count($open) - 1];
        }

        return $selfClasses;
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
     * @return list<array{name: string, start: int, end: int, isInBlock: bool, strings: array<string, bool>}>
     */
    private function findClasses(): array
    {
        $classes = [];
        $blocks = new Blocks($this->tokens);
        // A closing bracket ends the search too: a keyword in brackets cannot have its body outside them.
        $bodies = new TokenSearch($this->tokens, '{', ';', ')', ']', '}', T_CLASS, T_ENUM, T_INTERFACE, T_TRAIT);

        for ($index = 0; $index < $this->tokens->count; $index++) {
            // "A::class", the argument name "class:", constants such as "const TRAIT = ..." and methods
            // such as "function interface()" or "function &trait()" do not declare a class.
            if (! $this->tokens->is($index, T_CLASS, T_ENUM, T_INTERFACE, T_TRAIT)
                || $this->tokens->is($index - 1, T_DOUBLE_COLON, T_FUNCTION, T_AMPERSAND_NOT_FOLLOWED_BY_VAR_OR_VARARG)
                || $this->tokens->is($index + 1, ':', '=')) {
                continue;
            }

            // A declaration without a body, in a broken file or as a name such as "const INTERFACE",
            // must not take the body of the next one.
            $start = $bodies->from($index + 1);

            if ($start !== null && $this->tokens->is($start, '{')) {
                // A body left open ends before the next bracket left open, so that bodies do not overlap.
                $end = $this->tokens->closingOf($start) ?? $this->tokens->nextOpenAfter($start);
                $name = $this->tokens->is($index + 1, T_STRING) ? strtolower($this->tokens->all[$index + 1]->text) : '';
                $classes[] = ['name' => $name, 'start' => $start, 'end' => $end, 'isInBlock' => $blocks->contain($index), 'strings' => $this->findStrings($start + 1, $end)];
            }
        }

        usort($classes, static fn (array $a, array $b): int => $a['start'] <=> $b['start']);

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
        $bodies = array_column($this->classes ??= $this->findClasses(), 'end', 'start');
        $statementEnds = new TokenSearch($this->tokens, ';', T_USE, ')', ']', '}');

        for ($index = 0; $index < $this->tokens->count; $index++) {
            // Inside a class, "use" names a trait. A body left open can end where the next one starts.
            while (isset($bodies[$index])) {
                $index = $bodies[$index];
            }

            if (! $this->tokens->is($index, T_USE)) {
                continue;
            }

            $end = $statementEnds->from($index + 1) ?? $this->tokens->count;

            // Only a statement ending with ";" or the file imports: a "use" in brackets belongs to a closure,
            // and one cut short by the next "use" is broken.
            if ($end < $this->tokens->count && ! $this->tokens->is($end, ';')) {
                continue;
            }

            foreach ($this->importedNames($index + 1, $end) as [$alias, $name]) {
                $imports[$alias] = $name;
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
