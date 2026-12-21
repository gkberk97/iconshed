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
            } elseif ($this->tokens->is($this->next, ...self::ENDING)) {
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
        if (! $this->tokens->is($index, ...self::OPENING_WITH_COLON) || ! $this->tokens->is($index + 1, '(')) {
            return false;
        }

        $closing = $this->tokens->closingOf($index + 1);

        return $closing !== null && $this->tokens->is($closing + 1, ':');
    }
}
