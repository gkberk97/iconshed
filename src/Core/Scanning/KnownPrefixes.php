<?php

declare(strict_types=1);

namespace Iconshed\Core\Scanning;

use InvalidArgumentException;

/**
 * The blade-icons prefixes that decide which strings are icon names.
 */
final readonly class KnownPrefixes
{
    private const FORMAT = '%(?:\d+\$)?[sdu]';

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
     * Whether an icon name can start with the text, such as "heroicon-o-ho". Every name does so too.
     */
    public function startsName(string $text): bool
    {
        return preg_match("/^{$this->start}(?:[A-Za-z0-9._-]|".self::FORMAT.')*$/D', $text) === 1;
    }

    /**
     * Whether the text is clearly a part of a name, such as "heroicon-o-" or "heroicon-%s-home".
     */
    public function isFragment(string $text): bool
    {
        return $this->startsName($text) && preg_match('/-$|'.self::FORMAT.'/D', $text) === 1;
    }
}
