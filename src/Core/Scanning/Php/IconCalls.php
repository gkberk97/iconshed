<?php

declare(strict_types=1);

namespace Iconshed\Core\Scanning\Php;

/**
 * Recognises calls such as "->icon($icon)" whose icon is only known at runtime.
 */
final readonly class IconCalls
{
    private KnownResults $knownResults;

    public function __construct(private PhpTokens $tokens)
    {
        $this->knownResults = new KnownResults($tokens, new KnownConstants($tokens));
    }

    /**
     * @return array{int, int, list<int>|null}|null Start and end of the icon argument and the first token of each
     *                                              result, null if a result is dynamic; null if this is not the method
     *                                              name of an icon call.
     */
    public function argumentAt(int $index): ?array
    {
        $argument = $this->isIconMethod($index) ? $this->iconArgument($index + 1) : null;

        return match (true) {
            $argument === null => null,
            // The argument of a call left open can be cut short, so its results are not known.
            $this->tokens->closingOf($index + 1) === null => [...$argument, null],
            default => [...$argument, $this->knownResults->resultsOf(...$argument)],
        };
    }

    private function isIconMethod(int $index): bool
    {
        return $this->tokens->is($index, T_STRING)
            && $this->tokens->is($index + 1, '(')
            && $this->tokens->is($index - 1, T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON)
            && $this->isIconName($this->tokens->all[$index]->text);
    }

    /**
     * An end "icon" in any case, since PHP ignores the case of method names, but not a getter such as "getIcon",
     * "GETIcon" or "GET_ICON". A word such as "silicon" counts too: a usage too many, never one missed. Filament's
     * "favicon()" takes the address of a file, never the name of an icon.
     *
     * No case-blind pattern: its cases follow the locale, and in a Turkish one "I" is not the capital of "i".
     */
    private function isIconName(string $name): bool
    {
        // ASCII only since PHP 8.2, whatever the locale.
        return str_ends_with(strtolower($name), 'icon')
            && $name !== 'favicon'
            && preg_match('/^(?:[gG]et[A-Z]|[gG][eE][tT](?:_|[A-Z][a-z]))/', $name) !== 1;
    }

    /**
     * @return array{int, int}|null The argument named "icon", or else the first one.
     */
    private function iconArgument(int $opening): ?array
    {
        // Without a closing bracket the file is broken; the arguments then end with the statement,
        // or before the next bracket left open.
        $closing = $this->tokens->closingOf($opening) ?? $this->tokens->endOfOpen($opening);
        $icon = null;

        foreach ($this->tokens->splitAtCommas($opening + 1, $closing) as [$start, $end]) {
            $isNamed = $start + 2 < $end && $this->tokens->is($start + 1, ':') && ! $this->tokens->is($start, '?');
            $value = [$isNamed ? $start + 2 : $start, $end];

            if ($isNamed && $this->tokens->all[$start]->text === 'icon') {
                return $value;
            }

            $icon ??= $value;
        }

        // "->icon(...)" creates a closure and passes no icon.
        return $icon !== null && $icon[1] === $icon[0] + 1 && $this->tokens->is($icon[0], T_ELLIPSIS) ? null : $icon;
    }
}
