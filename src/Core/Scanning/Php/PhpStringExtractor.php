<?php

declare(strict_types=1);

namespace Iconshed\Core\Scanning\Php;

use CompileError;
use Iconshed\Core\Scanning\ExtractionResult;
use Iconshed\Core\Scanning\Extractor;
use Iconshed\Core\Scanning\IconUsage;
use Iconshed\Core\Scanning\KnownPrefixes;
use Iconshed\Core\Scanning\MemoryBudget;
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

    /** Memory for each token. The worst shape measured, "{}" repeated, took at most 1.7 MB more, which the reserve of MemoryBudget covers (see S-103). */
    private const MEMORY_BYTES_PER_TOKEN = 300;

    /**
     * Matches at least once in each token: a word without digits, a number, spaces or one other byte. In a string or
     * a comment it matches more often than needed. Each line break counts, since the start of each line is kept.
     */
    private const TOKEN_PARTS = '/[A-Za-z_]++|[0-9]++|[ \t]++|[^A-Za-z0-9_ \t]/';

    public function __construct(private KnownPrefixes $prefixes, private MemoryBudget $memory = new MemoryBudget) {}

    public function supports(string $path): bool
    {
        return str_ends_with(strtolower($path), '.php') && ! str_ends_with($path, '.blade.php');
    }

    public function extract(SourceFile $file): ExtractionResult
    {
        if (strlen($file->contents) > SourceFile::MAX_BYTES) {
            return new ExtractionResult([], [new ScanWarning(
                $file->path,
                sprintf('The file is larger than %d KB and was not scanned for icons in PHP strings. Split it, or check its icons by hand.', intdiv(SourceFile::MAX_BYTES, 1024)),
            )]);
        }

        if (! $this->hasRoomForTokens($file->contents)) {
            return new ExtractionResult([], [new ScanWarning(
                $file->path,
                'The file could need more memory than PHP has left and was not scanned for icons in PHP strings. Raise "memory_limit", or check its icons by hand.',
            )]);
        }

        $error = $this->findSyntaxError($file->contents);

        if ($error !== null && strlen($file->contents) > self::MAX_BROKEN_BYTES) {
            return new ExtractionResult([], [new ScanWarning(
                $file->path,
                sprintf('The file has a syntax error and is larger than %d KB, so it was not scanned for icons in PHP strings. Fix the error, or check its icons by hand. %s', intdiv(self::MAX_BROKEN_BYTES, 1024), $error->getMessage()),
                $error->getLine(),
            )]);
        }

        $tokens = $this->tokenize($file->contents);
        $warnings = $this->findShortOpenTag($file, $tokens);

        if ($error !== null) {
            $warnings[] = new ScanWarning(
                $file->path,
                "The file has a syntax error; it was scanned, but check its icons. {$error->getMessage()}",
                $error->getLine(),
            );
        }

        return new ExtractionResult($this->findUsages($file, $tokens, $error !== null), $warnings);
    }

    /**
     * PHP reads "<?" as code only with "short_open_tag" on, which can differ between the web server and this process.
     * "<?xml version=" and "<?xml-stylesheet href=" are left out: with the setting on they are syntax errors.
     *
     * @return list<ScanWarning> At most one, for the first tag.
     */
    private function findShortOpenTag(SourceFile $file, PhpTokens $tokens): array
    {
        foreach ($tokens->all as $token) {
            // Only data follows.
            if ($token->is(T_HALT_COMPILER)) {
                break;
            }

            // A pattern that fails gives a warning too many, not one missed.
            if ($token->is(T_INLINE_HTML) && preg_match('/<\?(?!xml(?:-stylesheet)?\s++[a-z]++\s*+=)/i', $token->text, $matches, PREG_OFFSET_CAPTURE) !== 0) {
                return [new ScanWarning(
                    $file->path,
                    'The code after "<?" was not scanned for icons, because "short_open_tag" is off here. Write "<?php", or check its icons by hand.',
                    $file->lineAt($token->pos + ($matches[0][1] ?? 0)),
                )];
            }
        }

        return [];
    }

    /**
     * No file has more tokens than bytes, which is enough to know for most files. The parts are counted only for others.
     */
    private function hasRoomForTokens(string $contents): bool
    {
        if ($this->memory->hasRoomFor(strlen($contents) * self::MEMORY_BYTES_PER_TOKEN)) {
            return true;
        }

        $count = preg_match_all(self::TOKEN_PARTS, $contents);

        return $count !== false && $this->memory->hasRoomFor($count * self::MEMORY_BYTES_PER_TOKEN);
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
    private function findUsages(SourceFile $file, PhpTokens $tokens, bool $isBroken): array
    {
        $texts = new StringTexts($tokens);
        $calls = new IconCalls($tokens, $texts, $isBroken);
        $usages = [];
        [$reported, $known, $knownResults] = [new EnclosingExpressions, new EnclosingExpressions, []];
        $groups = new ContinuedGroups($tokens);

        for ($index = 0; $index < $tokens->count; $index++) {
            $reported->moveTo($index);
            $known->moveTo($index);
            [$start, $end, $results] = $calls->argumentAt($index) ?? [0, 0, []];

            if ($results === null) {
                $usages[] = $this->dynamic($file, $tokens, $index, [$start, $end]);
                $reported->add(new ExpressionParts($tokens, $start, $end));
            } elseif ($end > 0) {
                $known->add(new ExpressionParts($tokens, $start, $end));
                $knownResults += array_flip($results);
            }

            if ($groups->enter($index) && $this->isAccountedFor($index, $reported, $known, $knownResults)) {
                $groups->skip($index);
            }

            $found = $this->nameOrFragmentAt($tokens, $index, $texts->textAt($index));
            $range = is_string($found) ? $groups->take($index) : null;

            if (is_string($found)) {
                $usages[] = IconUsage::exact($found, $file->path, $this->lineOf($file, $tokens, $index));
            } elseif ($found !== null && ! $this->isAccountedFor($index, $reported, $known, $knownResults)) {
                $range = [$index, $this->fragmentEnd($tokens, $found)];
            }

            if ($range !== null) {
                $usages[] = $this->dynamic($file, $tokens, $index, $range);
                $reported->add(new ExpressionParts($tokens, ...$range));
            }
        }

        return $usages;
    }

    private function tokenize(string $contents): PhpTokens
    {
        // Silenced for the same reason as the syntax check: compile warnings would be printed.
        return new PhpTokens(@PhpToken::tokenize($contents), $contents);
    }

    /**
     * A fragment needs no report of its own if it is a direct part of an expression already reported,
     * or of a known icon argument without being one of its results: then it can only be in a condition.
     * Inside brackets it can still reach an icon in another way, such as "svg('bi-'.$b)" or "($i = 'bi-'.$b)".
     *
     * @param  array<int, int>  $knownResults  The first token of each result of the known arguments, as keys.
     */
    private function isAccountedFor(int $index, EnclosingExpressions $reported, EnclosingExpressions $known, array $knownResults): bool
    {
        return $reported->holdDirectly() || (! isset($knownResults[$index]) && $known->holdDirectly());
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
     * @param  string|false|null  $text  The text of the string that starts at the token, see StringTexts.
     * @return string|array{int, bool}|null An icon name; for a part of one the last token of its string and
     *                                      whether a concatenation continues it; null for other tokens.
     */
    private function nameOrFragmentAt(PhpTokens $tokens, int $index, string|false|null $text): string|array|null
    {
        if ($text === null || ($text !== false && ! $this->prefixes->startsName($text))) {
            return null;
        }

        $isSimple = $tokens->is($index, T_CONSTANT_ENCAPSED_STRING);
        $last = $isSimple ? $index : $tokens->closingOf($index) ?? $tokens->count - 1;
        $isContinued = $tokens->is($last + 1, '.');
        $isWhole = ! $isContinued && ($isSimple || $last === $index + 2);

        // Any other start of a name can be continued elsewhere, and a text that could not be read can be a name:
        // better a usage too many than a missed one.
        return $isWhole && $text !== false && $this->prefixes->isName($text) ? $text : [$last, $isContinued];
    }
}
