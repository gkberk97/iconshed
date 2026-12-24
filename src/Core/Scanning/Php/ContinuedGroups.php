<?php

declare(strict_types=1);

namespace Iconshed\Core\Scanning\Php;

/**
 * Brackets, match expressions and elements of an array whose value a concatenation continues, as in
 * "($a ? 'bi-x' : 'bi-y') . $b" and "['bi-x', 'bi-y'][$a] . $b": a whole name inside can be only the start of one.
 * Asked for each token in order, so the file is walked once.
 */
final class ContinuedGroups
{
    /** A "(" after one of these holds arguments, not a value. */
    private const BEFORE_ARGUMENTS = [
        T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_NAME_RELATIVE, T_VARIABLE, T_STATIC, T_MATCH,
        T_ARRAY, T_EMPTY, T_EVAL, T_EXIT, T_CONSTANT_ENCAPSED_STRING, T_END_HEREDOC, ')', ']', '}', '"',
    ];

    /** @var list<array{int, int|null}> The end of each open bracket and the group its values belong to. */
    private array $open = [];

    /** @var array<int, array{int, int}> First and last token of the groups not taken yet, by their bracket. */
    private array $groups = [];

    /** @var array<int, int> The "match" by index of the "{" of its arms. */
    private array $matches = [];

    public function __construct(private readonly PhpTokens $tokens) {}

    /**
     * @return bool Whether a group starts with the bracket at this token.
     */
    public function enter(int $index): bool
    {
        $closing = $this->tokens->closingOf($index);

        // A string is itself a value of the brackets around it; the brackets inside it are entered on their own.
        if ($closing === null || $this->tokens->is($index, '"', T_START_HEREDOC)) {
            return false;
        }

        $outer = $this->groupAround($index);

        if ($this->tokens->is($index, '(') && $this->tokens->is($index - 1, T_MATCH) && ! $this->isMethodName($index - 1)) {
            $this->matches[$closing + 1] = $index - 1;
        }

        $isLongArray = $this->isLongArray($index);
        $isValue = $isLongArray || isset($this->matches[$index]) || $this->isBracketedValue($index);
        $end = $isValue ? $this->endOfElement($closing) : $closing;
        // A whole array cannot be continued, only an element of it.
        $isGroup = $isValue && $this->tokens->is($end + 1, '.') && ($end !== $closing || ! ($isLongArray || $this->tokens->is($index, '[')));

        if ($isGroup) {
            $this->groups[$index] = [$this->matches[$index] ?? ($isLongArray ? $index - 1 : $index), $end];
        }

        $this->open[] = [$closing, match (true) {
            $isGroup => $index,
            $isValue => $outer,
            default => null,
        }];

        return $isGroup;
    }

    /**
     * @return array{int, int}|null The group whose value the token can be, with its concatenation. Each group is given
     *                              once.
     */
    public function take(int $index): ?array
    {
        $key = $this->groupAround($index);
        $group = $this->groups[$key ?? -1] ?? null;
        unset($this->groups[$key ?? -1]);

        // Only looked for here: many groups in one concatenation have the same end.
        return $group === null ? null : [$group[0], $this->tokens->endOfConcatenation($group[1] + 1)];
    }

    public function skip(int $index): void
    {
        unset($this->groups[$index]);
    }

    private function groupAround(int $index): ?int
    {
        while ($this->open !== [] && $this->open[count($this->open) - 1][0] <= $index) {
            array_pop($this->open);
        }

        return $this->open[count($this->open) - 1][1] ?? null;
    }

    /**
     * The last bracket of the indexes after a value, as in "['bi-x'][0][$a]".
     */
    private function endOfElement(int $closing): int
    {
        while ($this->tokens->is($closing + 1, '[')) {
            $closing = $this->tokens->closingOf($closing + 1) ?? $this->tokens->count;
        }

        return $closing;
    }

    private function isLongArray(int $index): bool
    {
        return $this->tokens->is($index, '(')
            && $this->tokens->is($index - 1, T_ARRAY)
            && ! $this->isMethodName($index - 1);
    }

    private function isBracketedValue(int $index): bool
    {
        return $this->tokens->is($index, '(', '[')
            && ! $this->tokens->is($index - 1, ...self::BEFORE_ARGUMENTS)
            && ! $this->isMethodName($index - 1);
    }

    /**
     * After "::" the name of a method can be a keyword, as in "A::print('bi-x')".
     */
    private function isMethodName(int $index): bool
    {
        return $this->tokens->is($index - 1, T_DOUBLE_COLON);
    }
}
