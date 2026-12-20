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
        $reportedUntil = 0;
        $known = [0, 0];

        for ($index = 0; $index < $tokens->count; $index++) {
            [$start, $end, $isDynamic] = $calls->argumentAt($index) ?? [0, 0, false];

            if ($isDynamic) {
                $usages[] = IconUsage::dynamic($tokens->source($start, $end), $file->path, $this->lineOf($file, $tokens, $index));
                $reportedUntil = max($reportedUntil, $end);
            }

            $known = $isDynamic || $end <= $known[1] ? $known : [$start, $end];
            $found = $this->nameOrFragmentAt($tokens, $index);

            if (is_string($found)) {
                $usages[] = IconUsage::exact($found, $file->path, $this->lineOf($file, $tokens, $index));
            } elseif ($found !== null && $index >= $reportedUntil && ! ($found[2] && $this->isInCondition($tokens, $known, $index))) {
                // Not reported again: a fragment inside a reported argument or concatenation.
                $usages[] = IconUsage::dynamic($tokens->source($found[0], $found[1]), $file->path, $this->lineOf($file, $tokens, $index));
                $reportedUntil = $found[1];
            }
        }

        return $usages;
    }

    /**
     * Whether a part of a string can only be in a condition: the results of a known argument are plain values.
     * Inside brackets it could also reach an icon in another way, such as "svg('bi-'.$b)" or "($i = 'bi-'.$b)".
     *
     * @param  array{int, int}  $known  The range of the last known icon argument.
     */
    private function isInCondition(PhpTokens $tokens, array $known, int $index): bool
    {
        [$position, $end] = $known;

        while ($position < $index && $position < $end) {
            $position = ($tokens->closingOf($position) ?? $position) + 1;
        }

        return $position === $index && $index < $end;
    }

    private function lineOf(SourceFile $file, PhpTokens $tokens, int $index): int
    {
        return $file->lineAt($tokens->all[$index]->pos);
    }

    /**
     * @return string|array{int, int, bool}|null An icon name, or the range of an expression that starts with a part
     *                                           of one and whether the string continues after that part.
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

        if ($isContinued || (! $isSimple && $last !== $index + 2)) {
            $end = $isContinued ? $tokens->find($last + 1, $tokens->count, ...self::EXPRESSION_END) : $last + 1;

            return [$index, $end ?? $tokens->count, true];
        }

        return match (true) {
            $this->prefixes->isName($text) => $text,
            $this->prefixes->isFragment($text) => [$index, $last + 1, false],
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
            str_contains($token->text, "'") => trim($text),
            default => $this->escapes->inDoubleQuotes(trim($text)),
        };
    }
}
