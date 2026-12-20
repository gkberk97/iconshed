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
    /** Running out of memory cannot be caught. Tokens of the densest file of this size took 94 MB, see S-103. */
    private const MAX_BYTES = 512 * 1024;

    /** Longer expressions are shortened: nested calls repeat each other's text and could fill the memory. */
    private const MAX_EXPRESSION_BYTES = 200;

    private const EXPRESSION_END = [';', ',', ')', ']', '}', '?', ':', T_DOUBLE_ARROW, T_COALESCE, T_CLOSE_TAG];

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
        if (strlen($file->contents) > self::MAX_BYTES) {
            return new ExtractionResult([], [new ScanWarning(
                $file->path,
                'The file is larger than 512 KB and was not scanned for icons in PHP strings. Split it, or check its icons by hand.',
            )]);
        }

        $error = $this->findSyntaxError($file->contents);
        $warnings = $error === null ? [] : [new ScanWarning(
            $file->path,
            "The file has a syntax error; it was scanned, but check its icons. {$error->getMessage()}",
            $error->getLine(),
        )];

        return new ExtractionResult($this->findUsages($file), $warnings);
    }

    private function findSyntaxError(string $contents): ?CompileError
    {
        // The parser reports deprecated syntax as a PHP error. An application can turn that into an
        // exception, which would stop the scan; it is not a problem of the icons.
        set_error_handler(static fn (): bool => true);

        try {
            PhpToken::tokenize($contents, TOKEN_PARSE);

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
    private function findUsages(SourceFile $file): array
    {
        $tokens = new PhpTokens(PhpToken::tokenize($file->contents), $file->contents);
        $calls = new IconCalls($tokens);
        $usages = [];
        $reported = [];
        $known = [0, 0, []];

        for ($index = 0; $index < $tokens->count; $index++) {
            [$start, $end, $results] = $calls->argumentAt($index) ?? [0, 0, []];

            if ($results === null) {
                $usages[] = $this->dynamic($file, $tokens, $index, [$start, $end]);
                $reported[] = [$start, $end];
            } elseif ($end > $known[1]) {
                $known = [$start, $end, $results];
            }

            $found = $this->nameOrFragmentAt($tokens, $index);

            if (is_string($found)) {
                $usages[] = IconUsage::exact($found, $file->path, $this->lineOf($file, $tokens, $index));
            } elseif ($found !== null && ! $this->isAccountedFor($tokens, $index, $reported, $known)) {
                $range = [$index, $this->fragmentEnd($tokens, $found)];
                $usages[] = $this->dynamic($file, $tokens, $index, $range);
                $reported[] = $range;
            }
        }

        return $usages;
    }

    /**
     * A fragment needs no report of its own if it is a direct part of an expression already reported,
     * or of a known icon argument without being one of its results: then it can only be in a condition.
     * Inside brackets it can still reach an icon in another way, such as "svg('bi-'.$b)" or "($i = 'bi-'.$b)".
     *
     * @param  list<array{int, int}>  $reported
     * @param  array{int, int, list<int>}  $known  The last known icon argument and the first token of each result.
     */
    private function isAccountedFor(PhpTokens $tokens, int $index, array $reported, array $known): bool
    {
        foreach ($reported as [$start, $end]) {
            if ($this->isDirectlyIn($tokens, $start, $end, $index)) {
                return true;
            }
        }

        return ! in_array($index, $known[2], true) && $this->isDirectlyIn($tokens, $known[0], $known[1], $index);
    }

    private function isDirectlyIn(PhpTokens $tokens, int $start, int $end, int $index): bool
    {
        $position = $start;

        while ($position < $index && $position < $end) {
            $position = ($tokens->closingOf($position) ?? $position) + 1;
        }

        return $position === $index && $index < $end;
    }

    /**
     * @param  array{int, bool}  $fragment
     */
    private function fragmentEnd(PhpTokens $tokens, array $fragment): int
    {
        [$last, $isContinued] = $fragment;

        return $isContinued ? $tokens->find($last + 1, $tokens->count, ...self::EXPRESSION_END) ?? $tokens->count : $last + 1;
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

        if ($text === null || ! $this->prefixes->startsName($text)) {
            return null;
        }

        $isSimple = $tokens->is($index, T_CONSTANT_ENCAPSED_STRING);
        $last = $isSimple ? $index : $tokens->closingOf($index) ?? $tokens->count - 1;
        $isContinued = $tokens->is($last + 1, '.');

        return match (true) {
            $isContinued || (! $isSimple && $last !== $index + 2) => [$last, $isContinued],
            $this->prefixes->isName($text) => $text,
            $this->prefixes->isFragment($text) => [$last, false],
            default => null,
        };
    }

    /**
     * The value of a string literal up to its first variable, or null if no string starts here.
     */
    private function textAt(PhpTokens $tokens, int $index): ?string
    {
        $token = $tokens->all[$index];

        if ($token->is(T_CONSTANT_ENCAPSED_STRING)) {
            $text = substr(ltrim($token->text, 'bB'), 1, -1);

            return str_ends_with($token->text, "'") ? $this->escapes->inSingleQuotes($text) : $this->escapes->inDoubleQuotes($text);
        }

        // In a string with variables, a text follows the opening quote but never the closing one.
        if (! $tokens->is($index, '"', T_START_HEREDOC) || ! $tokens->is($index + 1, T_ENCAPSED_AND_WHITESPACE)) {
            return null;
        }

        $text = $tokens->all[$index + 1]->text;

        return match (true) {
            ! $token->is(T_START_HEREDOC) => $this->escapes->inDoubleQuotes($text),
            // A nowdoc has no escapes.
            str_contains($token->text, "'") => $this->heredocText($tokens, $index),
            default => $this->escapes->inDoubleQuotes($this->heredocText($tokens, $index)),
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
            $text = (string) preg_replace('/\r?\n$/D', '', $text);
        }

        $marker = $closing === null ? '' : $tokens->all[$closing]->text;
        $indentation = substr($marker, 0, strspn($marker, " \t"));

        return $indentation === '' ? $text : (string) preg_replace('/^'.preg_quote($indentation, '/').'/m', '', $text);
    }
}
