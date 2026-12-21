<?php

declare(strict_types=1);

namespace Iconshed\Core\Scanning\Php;

/**
 * Tells whether a token stands inside a block, such as the body of a function, a class or an "if",
 * but not the block of a namespace. Asked with growing indexes, it walks the file once.
 */
final class Blocks
{
    /** Statements that can open a block with ":" and close it with their own end keyword. */
    private const OPENING_WITH_COLON = [T_IF, T_WHILE, T_FOR, T_FOREACH, T_SWITCH, T_DECLARE];

    private const ENDING = [T_ENDIF, T_ENDWHILE, T_ENDFOR, T_ENDFOREACH, T_ENDSWITCH, T_ENDDECLARE];

    /** An opening keyword after one of these is a name, as in "A::if()" or "function &if()". */
    private const BEFORE_A_NAME = [T_DOUBLE_COLON, T_FUNCTION, T_AMPERSAND_NOT_FOLLOWED_BY_VAR_OR_VARARG];

    /** An end keyword is a statement only after one of these; elsewhere, as in "const ENDIF" or "foo as endif", a name. */
    private const BEFORE_A_STATEMENT = [';', '}', ':', T_CLOSE_TAG, T_INLINE_HTML];

    /** @var list<int> The end of each block in braces open at the last index asked, innermost last. */
    private array $open = [];

    /** How many blocks of the other syntax, such as "if (...): ... endif;", are open. */
    private int $openWithColon = 0;

    private int $next = 0;

    public function __construct(private readonly PhpTokens $tokens) {}

    public function contain(int $index): bool
    {
        for (; $this->next < $index; $this->next++) {
            if ($this->tokens->is($this->next, '{') && ! $this->isNamespaceBlock($this->next)) {
                $this->open[] = $this->tokens->closingOf($this->next) ?? $this->tokens->count;
            } elseif ($this->opensWithColon($this->next)) {
                $this->openWithColon++;
            } elseif ($this->endsWithColon($this->next)) {
                $this->openWithColon = max(0, $this->openWithColon - 1);
            }
        }

        // Blocks in braces nest, so the innermost one ends first.
        while ($this->open !== [] && $this->open[count($this->open) - 1] <= $index) {
            array_pop($this->open);
        }

        return $this->open !== [] || $this->openWithColon > 0;
    }

    private function isNamespaceBlock(int $brace): bool
    {
        return $this->tokens->is($brace - 1, T_NAMESPACE)
            || ($this->tokens->is($brace - 1, T_STRING, T_NAME_QUALIFIED) && $this->tokens->is($brace - 2, T_NAMESPACE));
    }

    /** "else:" and "elseif (...):" go on with the block their "if" opened. */
    private function opensWithColon(int $index): bool
    {
        if (! $this->tokens->is($index, ...self::OPENING_WITH_COLON)
            || ! $this->tokens->is($index + 1, '(')
            || $this->tokens->is($index - 1, ...self::BEFORE_A_NAME)) {
            return false;
        }

        $closing = $this->tokens->closingOf($index + 1);

        return $closing !== null && $this->tokens->is($closing + 1, ':');
    }

    /** A name such as "f(endif: 1)" or "case EndIf;" is not followed or not preceded as a statement is. */
    private function endsWithColon(int $index): bool
    {
        return $this->tokens->is($index, ...self::ENDING)
            && $this->tokens->is($index + 1, ';', T_CLOSE_TAG)
            && $this->tokens->is($index - 1, ...self::BEFORE_A_STATEMENT);
    }
}
