<?php

declare(strict_types=1);

namespace Iconshed\Core\Scanning\Php;

/**
 * The direct parts of an expression: its tokens outside brackets. Asked in growing token order, it goes on from where
 * the last question stopped, so each expression is walked once however many fragments it holds.
 */
final class ExpressionParts
{
    private int $position;

    public function __construct(
        private readonly PhpTokens $tokens,
        public readonly int $start,
        public readonly int $end,
    ) {
        $this->position = $start;
    }

    /**
     * @param  int  $index  Not smaller than in the previous call.
     */
    public function hasDirectly(int $index): bool
    {
        while ($this->position < $index && $this->position < $this->end) {
            $this->position = ($this->tokens->closingOf($this->position) ?? $this->position) + 1;
        }

        return $this->position === $index && $index < $this->end;
    }
}
