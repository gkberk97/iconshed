<?php

declare(strict_types=1);

namespace Iconshed\Core\Scanning\Php;

/**
 * Finds, like PhpTokens::find up to the end of the file, the first token of fixed kinds from many starts.
 *
 * Searches from different starts often go over the same tokens, as from each "use" of a file without ";".
 * Every token passed on the way keeps the answer, so a later search stops where it meets one.
 */
final class TokenSearch
{
    /** @var list<int|string> */
    private readonly array $kinds;

    /** @var array<int, int|null> The answer by index of a token passed. */
    private array $found = [];

    public function __construct(private readonly PhpTokens $tokens, int|string ...$kinds)
    {
        $this->kinds = array_values($kinds);
    }

    public function from(int $start): ?int
    {
        $passed = [];
        $index = $start;

        while ($index < $this->tokens->count && ! array_key_exists($index, $this->found) && ! $this->tokens->is($index, ...$this->kinds)) {
            $passed[] = $index;
            $index = ($this->tokens->closingOf($index) ?? $index) + 1;
        }

        $found = match (true) {
            $index >= $this->tokens->count => null,
            array_key_exists($index, $this->found) => $this->found[$index],
            default => $index,
        };

        foreach ($passed as $index) {
            $this->found[$index] = $found;
        }

        return $found;
    }
}
