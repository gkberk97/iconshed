<?php

declare(strict_types=1);

namespace Iconshed\Core\Scanning\Php;

/**
 * Turns the text of a PHP string literal into its value, as PHP does.
 */
final readonly class StringEscapes
{
    /** PHP accepts no larger code point. */
    private const MAX_CODE_POINT = 0x10FFFF;

    private const SIMPLE = ['n' => "\n", 'r' => "\r", 't' => "\t", 'v' => "\v", 'e' => "\e", 'f' => "\f", '\\' => '\\', '$' => '$', '"' => '"'];

    public function inSingleQuotes(string $text): string
    {
        return strtr($text, ['\\\\' => '\\', "\\'" => "'"]);
    }

    /**
     * Also for heredocs, where "\"" stays as it is. That does not matter here: neither form is part of an icon name.
     *
     * @return string|null Null if PCRE gives up at its limits, which a project can set very low.
     */
    public function inDoubleQuotes(string $text): ?string
    {
        return preg_replace_callback(
            '/\\\\(?:[xX]([0-9A-Fa-f]{1,2})|([0-7]{1,3})|u\{0*([0-9A-Fa-f]{1,6})\}|([nrtvef\\\\$"]))/',
            fn (array $match): string => $this->decode($match[1], $match[2], $match[3], $match[4] ?? null) ?? $match[0],
            $text,
            flags: PREG_UNMATCHED_AS_NULL,
        );
    }

    /**
     * @return string|null Null for a code point that does not exist, which PHP refuses.
     */
    private function decode(?string $hex, ?string $octal, ?string $codePoint, ?string $simple): ?string
    {
        // PHP keeps the lowest byte of a larger octal value; a hexadecimal one has two digits at most.
        $byte = match (true) {
            $hex !== null => (int) hexdec($hex) & 0xFF,
            $octal !== null => (int) octdec($octal) & 0xFF,
            default => null,
        };

        return match (true) {
            $byte !== null => chr($byte),
            $codePoint !== null => $this->encode((int) hexdec($codePoint)),
            default => self::SIMPLE[(string) $simple],
        };
    }

    /**
     * The code point in UTF-8. By hand, since mb_chr() needs an extension and refuses surrogates, which PHP accepts.
     */
    private function encode(int $codePoint): ?string
    {
        return match (true) {
            $codePoint > self::MAX_CODE_POINT => null,
            $codePoint < 0x80 => chr($codePoint & 0x7F),
            $codePoint < 0x800 => chr(0xC0 | $codePoint >> 6).$this->continuation($codePoint),
            $codePoint < 0x10000 => chr(0xE0 | $codePoint >> 12).$this->continuation($codePoint >> 6).$this->continuation($codePoint),
            default => chr(0xF0 | $codePoint >> 18).$this->continuation($codePoint >> 12).$this->continuation($codePoint >> 6).$this->continuation($codePoint),
        };
    }

    /**
     * A byte after the first one, with the lowest six bits.
     */
    private function continuation(int $bits): string
    {
        return chr(0x80 | $bits & 0x3F);
    }
}
