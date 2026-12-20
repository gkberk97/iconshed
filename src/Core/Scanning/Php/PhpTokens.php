<?php

declare(strict_types=1);

namespace Iconshed\Core\Scanning\Php;

use PhpToken;

/**
 * The tokens of a PHP file without comments and whitespace, with matching brackets and quotes.
 *
 * Ranges have a start index and an end index that is not part of the range. Kinds are token
 * ids or single characters. They are compared by id: the text of a string can be "?" too.
 */
final readonly class PhpTokens
{
    /** @var list<PhpToken> */
    public array $all;

    public int $count;

    /** @var array<int, int> Index of the closing bracket or quote by index of the opening one. */
    private array $closings;

    /**
     * @param  array<PhpToken>  $tokens
     */
    public function __construct(array $tokens, private string $source)
    {
        $this->all = array_values(array_filter($tokens, static fn (PhpToken $token): bool => ! $token->isIgnorable()));
        $this->count = count($this->all);
        $this->closings = $this->matchPairs();
    }

    public function is(int $index, int|string ...$kinds): bool
    {
        $id = ($this->all[$index] ?? null)?->id;

        foreach ($kinds as $kind) {
            if ($id === (is_string($kind) ? ord($kind) : $kind)) {
                return true;
            }
        }

        return false;
    }

    public function closingOf(int $index): ?int
    {
        return $this->closings[$index] ?? null;
    }

    /**
     * First token of one of the kinds in the range that is not inside brackets or a string.
     */
    public function find(int $start, int $end, int|string ...$kinds): ?int
    {
        for ($index = $start; $index < $end; $index++) {
            if ($this->is($index, ...$kinds)) {
                return $index;
            }

            $index = $this->closings[$index] ?? $index;
        }

        return null;
    }

    /**
     * @return list<array{int, int}> The non-empty ranges between commas outside brackets.
     */
    public function splitAtCommas(int $start, int $end): array
    {
        $parts = [];

        while ($start < $end) {
            $comma = $this->find($start, $end, ',') ?? $end;

            if ($comma > $start) {
                $parts[] = [$start, $comma];
            }

            $start = $comma + 1;
        }

        return $parts;
    }

    /**
     * The source code of a range that is not empty.
     */
    public function source(int $start, int $end): string
    {
        $from = $this->all[$start]->pos;
        $last = $this->all[$end - 1];

        return substr($this->source, $from, $last->pos + strlen($last->text) - $from);
    }

    /**
     * @return array<int, int>
     */
    private function matchPairs(): array
    {
        $openings = [
            ord(')') => [ord('(')],
            ord(']') => [ord('['), T_ATTRIBUTE],
            ord('}') => [ord('{'), T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES],
            T_END_HEREDOC => [T_START_HEREDOC],
        ];
        $starts = array_merge(...array_values($openings));
        $closings = [];
        $open = [];

        foreach ($this->all as $index => $token) {
            $isQuote = $token->id === ord('"');
            $closes = $isQuote ? [ord('"')] : $openings[$token->id] ?? null;

            // The same character opens and closes a string: it closes one only if nothing else is open in it.
            if (in_array($token->id, $starts, true) || ($isQuote && ! $this->is(end($open) === false ? -1 : end($open), '"'))) {
                $open[] = $index;
            } elseif ($closes !== null && ($opening = $this->takeOpening($open, $closes)) !== null) {
                $closings[$opening] = $index;
            }
        }

        return $closings;
    }

    /**
     * Skips brackets that a file with a syntax error leaves open.
     *
     * @param  list<int>  $open
     * @param  list<int>  $kinds
     */
    private function takeOpening(array &$open, array $kinds): ?int
    {
        for ($position = count($open) - 1; $position >= 0; $position--) {
            if ($this->is($open[$position], ...$kinds)) {
                return array_splice($open, $position)[0];
            }
        }

        return null;
    }
}
