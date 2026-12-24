<?php

declare(strict_types=1);

namespace Iconshed\Core\Scanning\Php;

/**
 * Expressions already judged, for a walk over the tokens that asks whether the current one belongs to them. One can be
 * judged before the walk reaches it, as the arguments of a call are at its name. Such ones are kept apart until they start: among the open ones they would hide
 * those that have ended, and searching all of them for each token would take quadratic time.
 */
final class EnclosingExpressions
{
    /** @var array<int, ExpressionParts> By the token they start at. */
    private array $upcoming = [];

    /** @var list<ExpressionParts> Those that have started; the innermost one is last. */
    private array $open = [];

    private int $position = 0;

    /**
     * @param  int  $index  The token after the one of the previous call.
     */
    public function moveTo(int $index): void
    {
        $this->position = $index;

        while ($this->open !== [] && $this->open[count($this->open) - 1]->end <= $index) {
            array_pop($this->open);
        }

        if (isset($this->upcoming[$index])) {
            $this->open[] = $this->upcoming[$index];
            unset($this->upcoming[$index]);
        }
    }

    public function add(ExpressionParts $expression): void
    {
        if ($expression->start > $this->position) {
            $this->upcoming[$expression->start] = $expression;

            return;
        }

        $position = count($this->open);

        // An expression around open ones can be found after them: "('bi-'.$a.'bi-x').$b" at "'bi-x'".
        while ($position > 0 && $this->open[$position - 1]->start >= $expression->start && $this->open[$position - 1]->end <= $expression->end) {
            $position--;
        }

        if ($position === count($this->open)) {
            // The usual case. An insertion copies all open ones.
            $this->open[] = $expression;

            return;
        }

        array_splice($this->open, $position, 0, [$expression]);
    }

    /**
     * Whether the current token is a direct part of an expression. Only the innermost one around it can hold it
     * directly: an expression inside another is inside its brackets, or it would have been taken as a part of it.
     */
    public function holdDirectly(): bool
    {
        return $this->open !== [] && $this->open[count($this->open) - 1]->hasDirectly($this->position);
    }
}
