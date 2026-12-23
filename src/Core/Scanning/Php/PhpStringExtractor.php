<?php

declare(strict_types=1);

namespace Iconshed\Core\Scanning\Php;

use CompileError;
use Iconshed\Core\Scanning\ExtractionResult;
use Iconshed\Core\Scanning\Extractor;
use Iconshed\Core\Scanning\IconUsage;
use Iconshed\Core\Scanning\KnownPrefixes;
use Iconshed\Core\Scanning\ScanWarning;
use Iconshed\Core\Scanning\SourceFile;
use PhpToken;

/**
 * Finds icon names in the strings of PHP files, and icon calls whose name is dynamic. Rules: S-103.
 */
final readonly class PhpStringExtractor implements Extractor
{
    /** Longer expressions are shortened: nested calls repeat each other's text and could fill the memory. */
    private const MAX_EXPRESSION_BYTES = 200;

    /**
     * Larger files with a syntax error are not scanned. The syntax check stops at the first error, but
     * the tokens of the whole file are needed: PHP then takes time that grows with the square of the
     * closing brackets that do not match, 3.3 seconds for 16 KB, and crashed on 512 KB (see S-103).
     */
    private const MAX_BROKEN_BYTES = 8 * 1024;

    private StringEscapes $escapes;

    public function __construct(private KnownPrefixes $prefixes)
    {
        $this->escapes = new StringEscapes;
    }

    public function supports(string $path): bool
    {
        return str_ends_with($path, '.php') && ! str_ends_with($path, '.blade.php');
    }

    public function extract(SourceFile $file): ExtractionResult
    {
        if (strlen($file->contents) > SourceFile::MAX_BYTES) {
            return new ExtractionResult([], [new ScanWarning(
                $file->path,
                sprintf('The file is larger than %d KB and was not scanned for icons in PHP strings. Split it, or check its icons by hand.', intdiv(SourceFile::MAX_BYTES, 1024)),
            )]);
        }

        $error = $this->findSyntaxError($file->contents);

        if ($error === null) {
            return new ExtractionResult($this->findUsages($file, false), []);
        }

        if (strlen($file->contents) > self::MAX_BROKEN_BYTES) {
            return new ExtractionResult([], [new ScanWarning(
                $file->path,
                sprintf('The file has a syntax error and is larger than %d KB, so it was not scanned for icons in PHP strings. Fix the error, or check its icons by hand. %s', intdiv(self::MAX_BROKEN_BYTES, 1024), $error->getMessage()),
                $error->getLine(),
            )]);
        }

        return new ExtractionResult($this->findUsages($file, true), [new ScanWarning(
            $file->path,
            "The file has a syntax error; it was scanned, but check its icons. {$error->getMessage()}",
            $error->getLine(),
        )]);
    }

    private function findSyntaxError(string $contents): ?CompileError
    {
        // The parser reports deprecated syntax as a PHP error. An application can turn that into an
        // exception, which would stop the scan; it is not a problem of the icons.
        set_error_handler(static fn (): bool => true);

        try {
            // Silenced because warnings at compile time, such as "\570", reach no handler and would be printed.
            @PhpToken::tokenize($contents, TOKEN_PARSE);

            return null;
        } catch (CompileError $error) {
            return $error;
        } finally {
            restore_error_handler();
        }
    }

    /**
     * @return list<IconUsage>
     */
    private function findUsages(SourceFile $file, bool $isBroken): array
    {
        // Silenced for the same reason as the syntax check: compile warnings would be printed.
        $tokens = new PhpTokens(@PhpToken::tokenize($file->contents), $file->contents);
        $calls = new IconCalls($tokens, $isBroken);
        $usages = [];
        $reported = [];
        $known = new ExpressionParts($tokens, 0, 0);
        $knownResults = [];
        $groups = new ContinuedGroups($tokens);

        for ($index = 0; $index < $tokens->count; $index++) {
            [$start, $end, $results] = $calls->argumentAt($index) ?? [0, 0, []];

            if ($results === null) {
                $usages[] = $this->dynamic($file, $tokens, $index, [$start, $end]);
                $reported[] = new ExpressionParts($tokens, $start, $end);
            } elseif ($end > $known->end) {
                $known = new ExpressionParts($tokens, $start, $end);
                $knownResults = array_flip($results);
            }

            if ($groups->enter($index) && $this->isAccountedFor($index, $reported, $known, $knownResults)) {
                $groups->skip($index);
            }

            $found = $this->nameOrFragmentAt($tokens, $index);
            $range = is_string($found) ? $groups->take($index) : null;

            if (is_string($found)) {
                $usages[] = IconUsage::exact($found, $file->path, $this->lineOf($file, $tokens, $index));
            } elseif ($found !== null && ! $this->isAccountedFor($index, $reported, $known, $knownResults)) {
                $range = [$index, $this->fragmentEnd($tokens, $found)];
            }

            if ($range !== null) {
                $usages[] = $this->dynamic($file, $tokens, $index, $range);
                $reported[] = new ExpressionParts($tokens, ...$range);
            }
        }

        return $usages;
    }

    /**
     * A fragment needs no report of its own if it is a direct part of an expression already reported,
     * or of a known icon argument without being one of its results: then it can only be in a condition.
     * Inside brackets it can still reach an icon in another way, such as "svg('bi-'.$b)" or "($i = 'bi-'.$b)".
     *
     * @param  list<ExpressionParts>  $reported  Expressions that have ended are taken off the top.
     * @param  array<int, int>  $knownResults  The first token of each result of the known argument, as keys.
     */
    private function isAccountedFor(int $index, array &$reported, ExpressionParts $known, array $knownResults): bool
    {
        while ($reported !== [] && $reported[count($reported) - 1]->end <= $index) {
            array_pop($reported);
        }

        if ($this->innermostAround($index, $reported)?->hasDirectly($index) === true) {
            return true;
        }

        return ! isset($knownResults[$index]) && $known->hasDirectly($index);
    }

    /**
     * Only the innermost reported expression around a token can hold it directly: one reported inside another
     * is inside its brackets, or it would not have been reported.
     *
     * @param  list<ExpressionParts>  $reported
     */
    private function innermostAround(int $index, array $reported): ?ExpressionParts
    {
        for ($position = count($reported) - 1; $position >= 0; $position--) {
            if ($reported[$position]->start <= $index && $index < $reported[$position]->end) {
                return $reported[$position];
            }
        }

        return null;
    }

    /**
     * @param  array{int, bool}  $fragment
     */
    private function fragmentEnd(PhpTokens $tokens, array $fragment): int
    {
        [$last, $isContinued] = $fragment;

        return $isContinued ? $tokens->endOfConcatenation($last + 1) : $last + 1;
    }

    /**
     * @param  array{int, int}  $range
     */
    private function dynamic(SourceFile $file, PhpTokens $tokens, int $at, array $range): IconUsage
    {
        return IconUsage::dynamic($tokens->source(...[...$range, self::MAX_EXPRESSION_BYTES]), $file->path, $this->lineOf($file, $tokens, $at));
    }

    private function lineOf(SourceFile $file, PhpTokens $tokens, int $index): int
    {
        return $file->lineAt($tokens->all[$index]->pos);
    }

    /**
     * @return string|array{int, bool}|null An icon name; for a part of one the last token of its string and
     *                                      whether a concatenation continues it; null for other tokens.
     */
    private function nameOrFragmentAt(PhpTokens $tokens, int $index): string|array|null
    {
        $text = $this->textAt($tokens, $index);

        if ($text === null || ($text !== false && ! $this->prefixes->startsName($text))) {
            return null;
        }

        $isSimple = $tokens->is($index, T_CONSTANT_ENCAPSED_STRING);
        $last = $isSimple ? $index : $tokens->closingOf($index) ?? $tokens->count - 1;
        $isContinued = $tokens->is($last + 1, '.');

        return match (true) {
            // A text that could not be read can be a name: better a usage too many than a missed one.
            $text === false => [$last, $isContinued],
            $isContinued || (! $isSimple && $last !== $index + 2) => [$last, $isContinued],
            $this->prefixes->isName($text) => $text,
            $this->prefixes->isFragment($text) => [$last, false],
            default => null,
        };
    }

    /**
     * @return string|false|null The value of a string literal up to its first variable, false if its escapes could
     *                           not be read, or null if no string starts here.
     */
    private function textAt(PhpTokens $tokens, int $index): string|false|null
    {
        $token = $tokens->all[$index];

        if ($token->is(T_CONSTANT_ENCAPSED_STRING)) {
            $text = substr(ltrim($token->text, 'bB'), 1, -1);

            return str_ends_with($token->text, "'") ? $this->escapes->inSingleQuotes($text) : $this->escapes->inDoubleQuotes($text) ?? false;
        }

        // In a string with variables, a text follows the opening quote but never the closing one.
        if (! $tokens->is($index, '"', T_START_HEREDOC) || ! $tokens->is($index + 1, T_ENCAPSED_AND_WHITESPACE)) {
            return null;
        }

        $text = $tokens->all[$index + 1]->text;

        return match (true) {
            ! $token->is(T_START_HEREDOC) => $this->escapes->inDoubleQuotes($text) ?? false,
            // A nowdoc has no escapes.
            str_contains($token->text, "'") => $this->heredocText($tokens, $index),
            default => $this->escapes->inDoubleQuotes($this->heredocText($tokens, $index)) ?? false,
        };
    }

    /**
     * The text after "<<<" without what PHP removes: the indentation of the closing marker on each line,
     * and the line break before it.
     */
    private function heredocText(PhpTokens $tokens, int $index): string
    {
        $closing = $tokens->closingOf($index);
        $text = $tokens->all[$index + 1]->text;

        if ($closing === $index + 2) {
            // PHP accepts "\r" alone as a line break, as old Mac files have it.
            $text = substr($text, 0, strlen($text) - (str_ends_with($text, "\r\n") ? 2 : 1));
        }

        $marker = $closing === null ? '' : $tokens->all[$closing]->text;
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
