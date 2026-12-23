<?php

declare(strict_types=1);

namespace Iconshed\Core\Scanning\Php;

/**
 * The expressions already reported, for a walk over the tokens. One can be reported before the walk reaches it, as the
 * arguments of a call are at its name. Such ones are kept apart until they start: among the open ones they would hide
 * those that have ended, and searching all of them for each token would take quadratic time.
 */
final class ReportedExpressions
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

        array_splice($this->open, $position, 0, [$expression]);
    }

    /**
     * Whether the current token is a direct part of a reported expression. Only the innermost one around it can hold
     * it directly: one reported inside another is inside its brackets, or it would not have been reported.
     */
    public function holdDirectly(): bool
    {
        return $this->open !== [] && $this->open[count($this->open) - 1]->hasDirectly($this->position);
    }
}
