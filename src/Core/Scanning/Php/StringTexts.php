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
     * @return string|false|null The value of a string literal up to its first variable, false if its escapes could
     *                           not be read, or null if no string starts here.
     */
    public function textAt(int $index): string|false|null
    {
        $token = $this->tokens->all[$index];

        if ($token->is(T_CONSTANT_ENCAPSED_STRING)) {
            return $this->escapes->inLiteral($token->text) ?? false;
        }

        // In a string with variables, a text follows the opening quote but never the closing one.
        if (! $this->tokens->is($index, '"', T_START_HEREDOC) || ! $this->tokens->is($index + 1, T_ENCAPSED_AND_WHITESPACE)) {
            return null;
        }

        $text = $this->tokens->all[$index + 1]->text;

        return match (true) {
            ! $token->is(T_START_HEREDOC) => $this->escapes->inDoubleQuotes($text) ?? false,
            // A nowdoc has no escapes.
            str_contains($token->text, "'") => $this->heredocText($index),
            default => $this->escapes->inHeredoc($this->heredocText($index)) ?? false,
        };
    }

    /**
     * The text after "<<<" without what PHP removes: the indentation of the closing marker on each line,
     * and the line break before it.
     */
    private function heredocText(int $index): string
    {
        $closing = $this->tokens->closingOf($index);
        $text = $this->tokens->all[$index + 1]->text;

        if ($closing === $index + 2) {
            // PHP accepts "\r" alone as a line break, as old Mac files have it.
            $text = substr($text, 0, strlen($text) - (str_ends_with($text, "\r\n") ? 2 : 1));
        }

        $marker = $closing === null ? '' : $this->tokens->all[$closing]->text;
        $indentation = substr($marker, 0, strspn($marker, " \t"));

        if ($indentation === '') {
            return $text;
        }

        // String operations, not a pattern built from the indentation: PCRE refuses one that long.
        $lines = explode("\n", $text);

        foreach ($lines as $number => $line) {
            if (str_starts_with($line, $indentation)) {
                $lines[$number] = substr($line, strlen($indentation));
            }
        }

        return implode("\n", $lines);
    }
}
