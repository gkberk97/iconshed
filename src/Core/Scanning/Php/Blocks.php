<?php

declare(strict_types=1);

namespace Iconshed\Core\Scanning\Php;

/**
 * Tells whether a token stands inside a block, such as the body of a function, a class or an "if",
 * but not the block of a namespace. Asked with growing indexes, it walks the file once.
 */
final class Blocks
{
    /** @var list<int> The end of each block open at the last index asked, innermost last. */
    private array $open = [];

    private int $next = 0;

    public function __construct(private readonly PhpTokens $tokens) {}

    public function contain(int $index): bool
    {
        for (; $this->next < $index; $this->next++) {
            if ($this->tokens->is($this->next, '{') && ! $this->isNamespaceBlock($this->next)) {
                $this->open[] = $this->tokens->closingOf($this->next) ?? $this->tokens->count;
            }
        }

        // Blocks nest, so the innermost one ends first.
        while ($this->open !== [] && $this->open[count($this->open) - 1] <= $index) {
            array_pop($this->open);
        }

        return $this->open !== [];
    }

    private function isNamespaceBlock(int $brace): bool
    {
        return $this->tokens->is($brace - 1, T_NAMESPACE)
            || ($this->tokens->is($brace - 1, T_STRING, T_NAME_QUALIFIED) && $this->tokens->is($brace - 2, T_NAMESPACE));
    }
}
