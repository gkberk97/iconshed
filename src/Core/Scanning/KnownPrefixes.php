<?php

declare(strict_types=1);

namespace Iconshed\Core\Scanning;

use InvalidArgumentException;

/**
 * The blade-icons prefixes that decide which strings are icon names.
 */
final readonly class KnownPrefixes
{
    /**
     * A sprintf conversion: argument number, flags with any padding character, width, precision, the length
     * modifier "l" that PHP ignores, and type; width and precision are a number or "*", which can name its
     * argument. The space flag counts too, as "bi-% s" gives "bi-x"; prose such as "bi-100% done" is then
     * reported once too many. Possessive, so that a long run of zeros, each a flag or a width digit, is not
     * tried both ways.
     */
    private const FORMAT = "%(?:\\d++\\$)?(?:[-+ 0]++|'[\\s\\S])*+(?:\\d++|\\*(?:\\d++\\$)?)?(?:\\.(?:\\d*+|\\*(?:\\d++\\$)?))?l?[bcdeEfFgGhHosuxX]";

    /** The start of a conversion that what follows the text can finish, as in "'bi-%'.$type". */
    private const UNFINISHED_FORMAT = "%(?:\\d++\\$)?(?:[-+ 0]++|'[\\s\\S])*+'?(?:\\d++|\\*(?:\\d++\\$?)?)?(?:\\.(?:\\d*+|\\*(?:\\d++\\$?)?)?)?l?";

    /** Regular expression for a prefix and its dash. */
    private string $start;

    /**
     * @param  list<string>  ...$lists  Prefixes from each source; duplicates are allowed.
     */
    public function __construct(array ...$lists)
    {
        $prefixes = array_unique(array_merge(...array_values($lists)));

        foreach ($prefixes as $prefix) {
            // blade-icons ends the prefix at the first dash of a name, so it never finds such a set either.
            if ($prefix === '' || str_contains($prefix, '-')) {
                throw new InvalidArgumentException("An icon prefix must not be empty or contain a dash, got \"{$prefix}\".");
            }
        }

        $quoted = array_map(static fn (string $prefix): string => preg_quote($prefix, '/'), $prefixes);

        // "(?!)" never matches: without prefixes no string is an icon.
        $this->start = $quoted === [] ? '(?!)' : '(?:'.implode('|', $quoted).')-';
    }

    /**
     * Whether the whole text is an icon name, such as "heroicon-o-home".
     */
    public function isName(string $text): bool
    {
        return preg_match("/^{$this->start}[A-Za-z0-9](?:[A-Za-z0-9._-]*[A-Za-z0-9])?$/D", $text) === 1;
    }

    /**
     * Whether an icon name can start with the text, such as "heroicon-o-ho" or "heroicon-%s-home". Every name does
     * so too.
     *
     * A text that the pattern gives up on, at PCRE's limits as on hundreds of thousands of conversions, is taken
     * as a start, since a usage too many is better than a missed one.
     */
    public function startsName(string $text): bool
    {
        return preg_match("/^{$this->start}(?:[A-Za-z0-9._-]++|".self::FORMAT.')*+(?:'.self::UNFINISHED_FORMAT.')?$/D', $text) !== 0;
    }
}
