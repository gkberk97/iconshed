<?php

declare(strict_types=1);

namespace Iconshed\Core\Scanning\Php;

/**
 * Knows whether "null", "true" and "false" mean a constant of another file, as after "use const A\ICON as null".
 */
final class ImportedLiterals
{
    public const LITERALS = ['null', 'true', 'false'];

    /** @var array<string, true>|null Imported literals in lower case, as keys. */
    private ?array $imported = null;

    public function __construct(private readonly PhpTokens $tokens) {}

    /**
     * Compares without case, although an import as "null" leaves "NULL" alone: a usage too many does no harm.
     *
     * @param  string  $literal  In lower case.
     */
    public function has(string $literal): bool
    {
        return isset(($this->imported ??= $this->findImported())[$literal]);
    }

    /**
     * @return array<string, true>
     */
    private function findImported(): array
    {
        $imported = [];

        for ($index = 0; $index < $this->tokens->count; $index++) {
            // "use const A\B" or a group, "use A\{const B}". PHP allows none of these names for a class.
            if (! $this->tokens->is($index, T_USE)
                || (! $this->tokens->is($index + 1, T_CONST) && ! $this->tokens->is($index + 2, T_NS_SEPARATOR))) {
                continue;
            }

            $end = $this->tokens->find($index, $this->tokens->count, ';', T_CLOSE_TAG) ?? $this->tokens->count;

            for (; $index < $end; $index++) {
                // A function called "null" leaves the constant alone. The walk goes on before the end of the import, since
                // the next one can follow it directly.
                if ($this->tokens->is($index, T_FUNCTION)) {
                    $index = $this->tokens->find($index, $end, ',') ?? $end - 1;

                    continue;
                }

                // With an alias, or as the namespace of a group, "null" itself is not imported.
                if ($this->tokens->is($index + 1, T_AS, T_NS_SEPARATOR)) {
                    continue;
                }

                // The last part of "A\null" is the name it gets without an alias.
                $name = strtolower(substr((string) strrchr('\\'.$this->tokens->all[$index]->text, '\\'), 1));

                if (in_array($name, self::LITERALS, true)) {
                    $imported[$name] = true;
                }
            }
        }

        return $imported;
    }
}
