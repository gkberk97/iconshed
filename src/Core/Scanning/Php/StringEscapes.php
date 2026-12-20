<?php

declare(strict_types=1);

namespace Iconshed\Core\Scanning\Php;

/**
 * Turns the text of a PHP string literal into its value, as PHP does, apart from code points from FIRST_NON_ASCII on.
 */
final readonly class StringEscapes
{
    /** Code points from here on are not ASCII, so they are never part of an icon name and stay written as escapes. */
    private const FIRST_NON_ASCII = 0x80;

    private const SIMPLE = ['n' => "\n", 'r' => "\r", 't' => "\t", 'v' => "\v", 'e' => "\e", 'f' => "\f", '\\' => '\\', '$' => '$', '"' => '"'];

    public function inSingleQuotes(string $text): string
    {
        return (string) preg_replace('/\\\\([\\\\\'])/', '$1', $text);
    }

    /**
     * Also for heredocs, where "\"" stays as it is. That does not matter here: neither form is part of an icon name.
     */
    public function inDoubleQuotes(string $text): string
    {
        return (string) preg_replace_callback(
            '/\\\\(?:[xX]([0-9A-Fa-f]{1,2})|([0-7]{1,3})|u\{0*([0-9A-Fa-f]{1,6})\}|([nrtvef\\\\$"]))/',
            fn (array $match): string => $this->decode($match[1], $match[2], $match[3], $match[4] ?? null) ?? $match[0],
            $text,
            flags: PREG_UNMATCHED_AS_NULL,
        );
    }

    /**
     * @return string|null Null for a code point that stays written as an escape.
     */
    private function decode(?string $hex, ?string $octal, ?string $codePoint, ?string $simple): ?string
    {
        // PHP keeps the lowest byte of a larger octal value.
        $byte = match (true) {
            $hex !== null => (int) hexdec($hex),
            $octal !== null => (int) octdec($octal) & 0xFF,
            $codePoint !== null => (int) hexdec($codePoint),
            default => null,
        };

        return match (true) {
            $byte === null => self::SIMPLE[(string) $simple],
            $byte < self::FIRST_NON_ASCII || $codePoint === null => chr($byte & 0xFF),
            default => null,
        };
    }
}
