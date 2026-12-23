<?php

declare(strict_types=1);

namespace Iconshed\Core\Scanning\Php;

/**
 * Finds where a file can stop running before its end, as in "if (class_exists('A')) { return; }".
 */
final readonly class FileExits
{
    /** An exception or a jump leaves out what follows too; functions declared before can still be called. */
    private const EXITS = [T_RETURN, T_EXIT, T_THROW, T_GOTO];

    /** Since PHP 8.4 exit is a function too, whose name can be written in full. */
    private const EXIT_FUNCTIONS = ['\\exit', '\\die', 'namespace\\exit', 'namespace\\die'];

    /**
     * @param  array<int, int>  $classBodies  The end of each class body by its start.
     */
    public function __construct(private PhpTokens $tokens, private array $classBodies) {}

    /**
     * The first exit outside the bodies of functions and classes. One in an arrow function, or a keyword that names
     * an argument, counts too: a usage too many does no harm.
     */
    public function first(): ?int
    {
        // The others end the search where no body follows, as in "use function A\b;".
        $bodies = new TokenSearch($this->tokens, '{', ';', T_CLOSE_TAG);

        for ($index = 0; $index < $this->tokens->count; $index++) {
            // After "::" a keyword is the name of a method or a constant, and before ":" that of an argument.
            $isName = $this->tokens->is($index - 1, T_DOUBLE_COLON);
            $isFunction = ! $isName && $this->tokens->is($index, T_FUNCTION) && ! $this->tokens->is($index + 1, ':');
            $body = $isFunction ? $bodies->from($index + 1) : null;

            if ($body !== null && $this->tokens->is($body, '{')) {
                $index = $this->tokens->closingOf($body) ?? $this->tokens->count;
            }

            // A body left open can end where the next one starts.
            while (isset($this->classBodies[$index])) {
                $index = $this->classBodies[$index];
            }

            if (! $isName && $this->isExit($index)) {
                return $index;
            }
        }

        return null;
    }

    private function isExit(int $index): bool
    {
        return $this->tokens->is($index, ...self::EXITS)
            || ($this->tokens->is($index, T_NAME_FULLY_QUALIFIED, T_NAME_RELATIVE)
                && in_array(strtolower($this->tokens->all[$index]->text), self::EXIT_FUNCTIONS, true));
    }
}
