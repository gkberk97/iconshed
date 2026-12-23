<?php

declare(strict_types=1);

namespace Iconshed\Core\Scanning\Php;

/**
 * Recognises calls such as "->icon($icon)" whose icon is only known at runtime.
 */
final readonly class IconCalls
{
    private KnownResults $knownResults;

    /**
     * @param  bool  $isBroken  Whether the file has a syntax error. Its arguments can be cut short or mixed with other
     *                          code in more ways than can be told apart, so none of them is known.
     */
    public function __construct(private PhpTokens $tokens, private bool $isBroken)
    {
        $this->knownResults = new KnownResults($tokens, new KnownConstants($tokens), new ImportedLiterals($tokens));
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
            $this->isBroken => [...$argument, null],
            // A list of several named arguments, none named "icon", where any of them can be the icon. It is not
            // judged as one value: a ternary at its end would take the others into its condition.
            $this->tokens->find($argument[0], $argument[1], ',') !== null => [...$argument, null],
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
     * @return array{int, int}|null The argument named "icon", or else the first one, or all of them when it is
     *                              named and others follow: a method can then take the icon under any name.
     */
    private function iconArgument(int $opening): ?array
    {
        // Without a closing bracket the file is broken; the arguments then end with the statement,
        // or before the next bracket left open.
        $closing = $this->tokens->closingOf($opening) ?? $this->tokens->endOfOpen($opening);
        $icon = null;
        $isFirstNamed = false;
        $arguments = $this->tokens->splitAtCommas($opening + 1, $closing);

        foreach ($arguments as [$start, $end]) {
            $isNamed = $start + 2 < $end && $this->tokens->is($start + 1, ':') && ! $this->tokens->is($start, '?');
            $value = [$isNamed ? $start + 2 : $start, $end];

            if ($isNamed && $this->tokens->all[$start]->text === 'icon') {
                return $value;
            }

            $isFirstNamed = $icon === null ? $isNamed : $isFirstNamed;
            $icon ??= $value;
        }

        // Several arguments, the first named but none "icon": any of them can be the icon. "->icon(...)" creates
        // a closure, which is called later with icons this file does not show: it is reported as the dynamic
        // usage "...".
        return $isFirstNamed && count($arguments) > 1 ? [$opening + 1, $closing] : $icon;
    }
}
