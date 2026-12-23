<?php

declare(strict_types=1);

namespace Iconshed\Core\Scanning\Php;

use PhpToken;

/**
 * Decides whether every value an expression can give is written in the same file.
 *
 * In doubt the answer is no: a wrong yes hides an icon, a wrong no only reports a usage too many.
 */
final class KnownResults
{
    /** A "?" after one of these belongs to its right side and does not decide the result. */
    private const REACHING_OVER_TERNARY = [
        T_FN, T_FUNCTION, T_THROW, T_YIELD, T_YIELD_FROM, T_PRINT, T_INCLUDE, T_INCLUDE_ONCE, T_REQUIRE, T_REQUIRE_ONCE,
        T_LOGICAL_AND, T_LOGICAL_OR, T_LOGICAL_XOR,
        '=', T_CONCAT_EQUAL, T_COALESCE_EQUAL, T_PLUS_EQUAL, T_MINUS_EQUAL, T_MUL_EQUAL, T_DIV_EQUAL, T_MOD_EQUAL,
        T_POW_EQUAL, T_AND_EQUAL, T_OR_EQUAL, T_XOR_EQUAL, T_SL_EQUAL, T_SR_EQUAL,
    ];

    /** @var list<int>|null The index of each pipe "|>" of PHP 8.5, in order, once looked for. */
    private ?array $pipes = null;

    /** @var array<int, array{int|null, int}> The colon of each "?" matched so far, and up to which token it was looked for. */
    private array $colons = [];

    public function __construct(
        private readonly PhpTokens $tokens,
        private readonly KnownConstants $constants,
        private readonly ImportedLiterals $importedLiterals,
    ) {}

    /**
     * @return list<int>|null The first token of each result, or null if a result is not known.
     */
    public function resultsOf(int $start, int $end): ?array
    {
        $results = [];

        // A pipe passes a value to a call, which can draw an icon with it, as in "($b |> svg(...)) ? 'x' : 'y'",
        // wherever it stands in the argument.
        return ! $this->hasPipe($start, $end) && $this->has($start, $end, $results) ? $results : null;
    }

    private function hasPipe(int $start, int $end): bool
    {
        $pipes = $this->pipes ??= $this->findPipes();
        // A binary search for the first pipe at or after the start.
        [$low, $high] = [0, count($pipes)];

        while ($low < $high) {
            $middle = intdiv($low + $high, 2);

            if ($pipes[$middle] < $start) {
                $low = $middle + 1;
            } else {
                $high = $middle;
            }
        }

        return ($pipes[$low] ?? $end) < $end;
    }

    /**
     * @return list<int>
     */
    private function findPipes(): array
    {
        // Before PHP 8.5, "|>" is two tokens and a syntax error.
        $pipe = PhpToken::tokenize('<?php |>')[1];
        $pipes = [];

        foreach ($pipe->text === '|>' ? $this->tokens->all : [] as $index => $token) {
            if ($token->id === $pipe->id) {
                $pipes[] = $index;
            }
        }

        return $pipes;
    }

    /**
     * @param  list<int>  $results
     */
    private function has(int $start, int $end, array &$results): bool
    {
        if ($start >= $end) {
            return false;
        }

        if ($this->tokens->is($start, '(') && $this->tokens->closingOf($start) === $end - 1) {
            return $this->has($start + 1, $end - 1, $results);
        }

        // It gives no value at all.
        if ($this->tokens->is($start, T_THROW)) {
            return true;
        }

        $question = $this->tokens->find($start, $end, '?');

        return match (true) {
            $question !== null => $this->hasInTernary($start, $question, $end, $results),
            $this->tokens->is($start, T_MATCH) => $this->hasInMatch($start, $end, $results),
            default => $this->isPlainResult($start, $end, $results),
        };
    }

    /**
     * @param  list<int>  $results
     */
    private function isPlainResult(int $start, int $end, array &$results): bool
    {
        if (! $this->isPlainValue($start, $end)) {
            return false;
        }

        $results[] = $start;

        return true;
    }

    /**
     * @param  list<int>  $results
     */
    private function hasInTernary(int $start, int $question, int $end, array &$results): bool
    {
        $colon = $this->colonOf($question, $end);

        if ($colon === null || $this->tokens->find($start, $question, ...self::REACHING_OVER_TERNARY) !== null) {
            return false;
        }

        // In "a ?: b" the condition is also a result.
        $isFirstKnown = $colon === $question + 1
            ? $this->has($start, $question, $results)
            : $this->has($question + 1, $colon, $results);

        return $isFirstKnown && $this->has($colon + 1, $end, $results);
    }

    /**
     * Nested ternaries ask for the colons of the same tokens again, so one walk matches all of them.
     */
    private function colonOf(int $question, int $end): ?int
    {
        [$colon, $searchedTo] = $this->colons[$question] ?? [null, -1];

        if ($colon === null && $searchedTo < $end) {
            $this->matchColons($question, $end);
            [$colon] = $this->colons[$question];
        }

        return $colon !== null && $colon < $end ? $colon : null;
    }

    private function matchColons(int $question, int $end): void
    {
        /** @var list<int> $open The "?" without a colon yet, the innermost last. */
        $open = [];

        for ($index = $question; $index !== null; $index = $this->tokens->find($index + 1, $end, '?', ':')) {
            if ($this->tokens->is($index, '?')) {
                $open[] = $index;
                $this->colons[$index] = [null, $end];
            } elseif ($open !== []) {
                $this->colons[$open[count($open) - 1]] = [$index, $end];
                array_pop($open);
            }
        }
    }

    /**
     * @param  list<int>  $results
     */
    private function hasInMatch(int $start, int $end, array &$results): bool
    {
        $subjectEnd = $this->tokens->closingOf($start + 1);

        if ($subjectEnd === null || $this->tokens->closingOf($subjectEnd + 1) !== $end - 1) {
            return false;
        }

        foreach ($this->tokens->splitAtCommas($subjectEnd + 2, $end - 1) as [$armStart, $armEnd]) {
            $arrow = $this->tokens->find($armStart, $armEnd, T_DOUBLE_ARROW);

            // A part without an arrow is one of several conditions: "1, 2 => ...".
            if ($arrow !== null && ! $this->has($arrow + 1, $armEnd, $results)) {
                return false;
            }
        }

        return true;
    }

    private function isPlainValue(int $start, int $end): bool
    {
        return match ($end - $start) {
            2 => $this->tokens->is($start, T_START_HEREDOC) && $this->tokens->is($start + 1, T_END_HEREDOC),
            1 => $this->tokens->is($start, T_CONSTANT_ENCAPSED_STRING)
                || $this->isLiteral($this->tokens->all[$start]->text),
            3 => $this->tokens->is($start, T_START_HEREDOC)
                ? $this->tokens->is($start + 1, T_ENCAPSED_AND_WHITESPACE)
                : $this->tokens->is($start + 1, T_DOUBLE_COLON) && $this->constants->has($start),
            default => false,
        };
    }

    private function isLiteral(string $text): bool
    {
        $name = strtolower(ltrim($text, '\\'));

        return in_array($name, ImportedLiterals::LITERALS, true)
            && (str_starts_with($text, '\\') || ! $this->importedLiterals->has($name));
    }
}
