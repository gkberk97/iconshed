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

    /** Starts a name in the namespace of the file, which no import changes. */
    private const RELATIVE = 'namespace\\';

    /** @var list<array{name: string, start: int, end: int, isInBlock: bool, strings: array<string, bool>}>|null Classes by start of the body; "strings" tells which constants are plain strings. */
    private ?array $classes = null;

    /** @var array<string, array<string, bool>>|null By class name, whether a constant is a plain string in every declaration of the class. */
    private ?array $classesByName = null;

    /** @var array<int, int|null>|null Position in the classes of the class around each "self", by its index. */
    private ?array $selfClasses = null;

    private ?ClassImports $imports = null;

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

        $isRelative = str_starts_with($class, self::RELATIVE);
        $fullName = $isRelative
            ? ltrim($namespace.'\\'.substr($class, strlen(self::RELATIVE)), '\\')
            : ($this->imports ??= new ClassImports($this->tokens, $this->classBodies()))->fullName($class);
        $ownName = $fullName === null || $namespaceCount > 1 ? null : $this->nameIn($namespace, $fullName);

        // Cases of the enum are the business of the FilamentEnum extractor. TODO(S-104): relative names too.
        return match (true) {
            $fullName === self::FILAMENT_ENUM && ! $isRelative => true,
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
        // A method, constant or argument can have the name "namespace" too, but then no name or "{" follows.
        $declarations = array_keys(array_filter(
            $this->tokens->all,
            fn (PhpToken $token, int $index): bool => $token->id === T_NAMESPACE && $this->tokens->is($index + 1, T_STRING, T_NAME_QUALIFIED, '{'),
            ARRAY_FILTER_USE_BOTH,
        ));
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
     * A class declared only inside blocks, such as "if (! class_exists(...))", can come from another file
     * instead, even when it is declared in two of them: both can be skipped. So can one after a guard that leaves
     * the file, such as "if (class_exists(...)) { return; }". TODO(S-113): know both branches of one condition.
     *
     * @return array<string, array<string, bool>>
     */
    private function findClassesByName(): array
    {
        $declarations = [];
        $isAlwaysDeclared = [];
        $strings = [];
        $firstExit = (new FileExits($this->tokens, $this->classBodies()))->first() ?? $this->tokens->count;

        foreach ($this->classes ??= $this->findClasses() as $class) {
            $declarations[$class['name']] = ($declarations[$class['name']] ?? 0) + 1;
            $isAlwaysDeclared[$class['name']] = ($isAlwaysDeclared[$class['name']] ?? false) || (! $class['isInBlock'] && $class['start'] < $firstExit);

            foreach (array_keys(array_filter($class['strings'])) as $constant) {
                $strings[$class['name']][$constant] = ($strings[$class['name']][$constant] ?? 0) + 1;
            }
        }

        foreach ($strings as $name => $counts) {
            $strings[$name] = array_map(static fn (int $count): bool => $isAlwaysDeclared[$name] && $count === $declarations[$name], $counts);
        }

        return $strings;
    }

    /**
     * @return array<int, int> The end of each class body by its start.
     */
    private function classBodies(): array
    {
        return array_column($this->classes ??= $this->findClasses(), 'end', 'start');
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
}
