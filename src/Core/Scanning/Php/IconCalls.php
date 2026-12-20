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
     * @return array{int, int}|null The range of the argument, or null if this is not the method name of such a call.
     */
    public function dynamicArgumentAt(int $index): ?array
    {
        if (! $this->isIconMethod($index)) {
            return null;
        }

        $argument = $this->iconArgument($index + 1);

        return $argument === null || $this->knownResults->has(...$argument) ? null : $argument;
    }

    private function isIconMethod(int $index): bool
    {
        return $this->tokens->is($index, T_STRING)
            && $this->tokens->is($index + 1, '(')
            && $this->tokens->is($index - 1, T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON)
            && preg_match('/^(?:icon|(?!get[A-Z]).*Icon)$/D', $this->tokens->all[$index]->text) === 1;
    }

    /**
     * @return array{int, int}|null The argument named "icon", or else the first one.
     */
    private function iconArgument(int $opening): ?array
    {
        // Without a closing bracket the file is broken; the arguments then end with the statement.
        $closing = $this->tokens->closingOf($opening)
            ?? $this->tokens->find($opening + 1, $this->tokens->count, ';')
            ?? $this->tokens->count;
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
