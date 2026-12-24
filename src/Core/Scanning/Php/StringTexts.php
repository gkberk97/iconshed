<?php

declare(strict_types=1);

namespace Iconshed\Core\Scanning\Php;

/**
 * Reads the values of the strings among the tokens, as PHP does.
 */
final readonly class StringTexts
{
    private StringEscapes $escapes;

    public function __construct(private PhpTokens $tokens)
    {
        $this->escapes = new StringEscapes;
    }

    /**
     * @return string|false|null The value of a string literal up to a variable, false if its escapes could not be read,
     *                           or null if no string with a text starts here. Variables before the text are skipped:
     *                           they can be empty.
     */
    public function textAt(int $index): string|false|null
    {
        if ($this->tokens->is($index, T_CONSTANT_ENCAPSED_STRING)) {
            return $this->escapes->inLiteral($this->tokens->all[$index]->text) ?? false;
        }

        if (! $this->tokens->is($index, '"', T_START_HEREDOC)) {
            return null;
        }

        // A quote without a closing one can itself be the closing one of a string, which no text follows. If a syntax
        // error left it open, only the text right after it counts.
        $end = $this->tokens->closingOf($index) ?? $index + 2;
        $part = $index;

        while (($part = $this->tokens->find($part + 1, $end, T_ENCAPSED_AND_WHITESPACE)) !== null) {
            $text = $this->partAt($part, $index);

            // Only the indentation of a heredoc.
            if ($text !== '') {
                return $text;
            }
        }

        return null;
    }

    private function partAt(int $part, int $opening): string|false
    {
        $token = $this->tokens->all[$opening];

        return match (true) {
            ! $token->is(T_START_HEREDOC) => $this->escapes->inDoubleQuotes($this->tokens->all[$part]->text) ?? false,
            // A nowdoc has no escapes.
            str_contains($token->text, "'") => $this->heredocText($part, $opening),
            default => $this->escapes->inHeredoc($this->heredocText($part, $opening)) ?? false,
        };
    }

    /**
     * A text of a heredoc without what PHP removes: the indentation of the closing marker on each line,
     * and the line break before it.
     */
    private function heredocText(int $part, int $opening): string
    {
        $closing = $this->tokens->closingOf($opening);
        $text = $this->tokens->all[$part]->text;

        if ($closing === $part + 1) {
            // PHP accepts "\r" alone as a line break, as old Mac files have it.
            $text = substr($text, 0, strlen($text) - (str_ends_with($text, "\r\n") ? 2 : 1));
        }

        $marker = $closing === null ? '' : $this->tokens->all[$closing]->text;
        $indentation = strspn($marker, " \t");

        if ($indentation === 0) {
            return $text;
        }

        // String operations, not a pattern: PCRE refuses an indentation that is very long.
        // A text after a variable starts within a line.
        $length = $part === $opening + 1 ? 0 : strcspn($text, "\r\n") + 1;
        $unindented = substr($text, 0, $length);

        for ($offset = $length; $offset < strlen($text); $offset += $length) {
            // A blank line can have less than the whole indentation.
            $offset += strspn($text, " \t", $offset, $indentation);
            // Up to and with the line break. After the "\r" of "\r\n", the "\n" is a line without indentation.
            $length = strcspn($text, "\r\n", $offset) + 1;
            $unindented .= substr($text, $offset, $length);
        }

        return $unindented;
    }
}
