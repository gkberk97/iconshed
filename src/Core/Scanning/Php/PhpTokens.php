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
    private const MAX_CONTINUATION_BYTES = 3;

    private const CONCATENATION_END = [';', ',', ')', ']', '}', '?', ':', T_DOUBLE_ARROW, T_COALESCE, T_CLOSE_TAG];

    /** @var list<PhpToken> */
    public array $all;

    public int $count;

    /** @var array<int, int> The "namespace" of each declaration, by its own index. */
    public array $namespaces;

    /** @var array<int, int> Index of the closing bracket or quote by index of the opening one. */
    private array $closings;

    /** @var array<int, int> The next bracket or quote left open, or the count, by index of one left open. */
    private array $nextOpen;

    /**
     * @param  array<PhpToken>  $tokens
     */
    public function __construct(array $tokens, private string $source)
    {
        [$this->all, $this->namespaces] = $this->nameNamespaces(array_values(array_filter($tokens, static fn (PhpToken $token): bool => ! $token->isIgnorable())));
        $this->count = count($this->all);
        [$this->closings, $open] = $this->matchPairs();
        $this->nextOpen = array_combine($open, array_slice([...$open, $this->count], 1));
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
     * Where the content of a bracket or quote that a file with a syntax error leaves open ends: at the end of
     * the statement, or before the next one left open that does not start the content, as "[" in "->icon([$a".
     * A content then reaches over at most one other, so reading them all stays linear.
     */
    public function endOfOpen(int $opening): int
    {
        $next = $this->nextOpenAfter($opening);
        $next = $next === $opening + 1 ? $this->nextOpenAfter($next) : $next;

        return $this->find($opening + 1, $next, ';') ?? $next;
    }

    /**
     * The next bracket or quote left open after the given one, or the count.
     */
    public function nextOpenAfter(int $index): int
    {
        return $this->nextOpen[$index] ?? $this->count;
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

    public function endOfConcatenation(int $start): int
    {
        return $this->find($start, $this->count, ...self::CONCATENATION_END) ?? $this->count;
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
     * Whether the range is one string without variables: in quotes, a heredoc or a nowdoc.
     */
    public function isPlainString(int $start, int $end): bool
    {
        return match ($end - $start) {
            1 => $this->is($start, T_CONSTANT_ENCAPSED_STRING),
            // An empty heredoc has no text.
            2 => $this->is($start, T_START_HEREDOC) && $this->is($start + 1, T_END_HEREDOC),
            3 => $this->is($start, T_START_HEREDOC) && $this->is($start + 1, T_ENCAPSED_AND_WHITESPACE),
            default => false,
        };
    }

    /**
     * The source code of a range that is not empty, shortened to the given length followed by "...".
     */
    public function source(int $start, int $end, int $maxBytes): string
    {
        $from = $this->all[$start]->pos;
        $last = $this->all[$end - 1];
        $length = $last->pos + strlen($last->text) - $from;

        if ($length <= $maxBytes) {
            return substr($this->source, $from, $length);
        }

        // The cut moves back to the start of a character, so that it does not split one in UTF-8.
        // Continuation bytes are 0x80 to 0xBF, and a character has at most three of them.
        $cut = $maxBytes;

        while ($cut > $maxBytes - self::MAX_CONTINUATION_BYTES && (ord($this->source[$from + $cut]) & 0xC0) === 0x80) {
            $cut--;
        }

        return substr($this->source, $from, $cut).'...';
    }

    /**
     * Finds the declarations of namespaces and makes a reserved word that names one, as in "namespace List;", a plain
     * name, so that no other code takes it for the keyword. A method, constant or argument can have the name
     * "namespace" too; only a declaration starts a statement and ends it, or opens a block, after one name.
     *
     * @param  list<PhpToken>  $tokens
     * @return array{list<PhpToken>, array<int, int>}
     */
    private function nameNamespaces(array $tokens): array
    {
        $namespaces = [];
        $isOneOf = static fn (int $index, int ...$ids): bool => ! isset($tokens[$index]) || in_array($tokens[$index]->id, $ids, true);

        foreach ($tokens as $index => $token) {
            if ($token->id !== T_NAMESPACE
                || ! $isOneOf($index - 1, ord(';'), ord('{'), ord('}'), ord(':'), T_CLOSE_TAG, T_INLINE_HTML)) {
                continue;
            }

            $next = $tokens[$index + 1] ?? null;
            // In a broken file a string or a bracket can stand in the place of the name.
            $isNamed = preg_match('/^[A-Za-z_\x80-\xff][A-Za-z0-9_\x80-\xff\\\\]*$/D', $next->text ?? '') === 1
                && $isOneOf($index + 2, ord(';'), ord('{'), T_CLOSE_TAG);

            if ($isNamed || $next?->id === ord('{')) {
                $namespaces[$index] = $index;
            }

            if ($isNamed && $next !== null && $next->id !== T_NAME_QUALIFIED) {
                $tokens[$index + 1] = new PhpToken(T_STRING, $next->text, $next->line, $next->pos);
            }
        }

        return [$tokens, $namespaces];
    }

    /**
     * @return array{array<int, int>, list<int>} The closing by index of the opening, and the openings left open.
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
        $openCounts = [];
        $leftOpen = [];

        foreach ($this->all as $index => $token) {
            $isQuote = $token->id === ord('"');
            $closes = $isQuote ? [ord('"')] : $openings[$token->id] ?? null;

            // The same character opens and closes a string: it closes one only if nothing else is open in it.
            if (in_array($token->id, $starts, true) || ($isQuote && ! $this->is(end($open) === false ? -1 : end($open), '"'))) {
                $open[] = $index;
                $openCounts[$token->id] = ($openCounts[$token->id] ?? 0) + 1;
            } elseif ($closes !== null && ($opening = $this->takeOpening($open, $openCounts, $closes, $leftOpen)) !== null) {
                $closings[$opening] = $index;
            }
        }

        $leftOpen = [...$leftOpen, ...$open];
        sort($leftOpen);

        return [$closings, $leftOpen];
    }

    /**
     * Skips brackets that a file with a syntax error leaves open. The counts of open brackets by kind
     * spare a search when none of the kinds is open; each skipped bracket is dropped, so the work stays linear.
     *
     * @param  list<int>  $open
     * @param  array<int, int>  $openCounts
     * @param  list<int>  $kinds
     * @param  list<int>  $leftOpen  The skipped brackets are added to it.
     */
    private function takeOpening(array &$open, array &$openCounts, array $kinds, array &$leftOpen): ?int
    {
        if (array_sum(array_intersect_key($openCounts, array_flip($kinds))) === 0) {
            return null;
        }

        $opening = (int) array_pop($open);

        while (! $this->is($opening, ...$kinds)) {
            $openCounts[$this->all[$opening]->id]--;
            $leftOpen[] = $opening;
            $opening = (int) array_pop($open);
        }

        $openCounts[$this->all[$opening]->id]--;

        return $opening;
    }
}
