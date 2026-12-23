<?php

declare(strict_types=1);

namespace Iconshed\Tests\Core\Scanning;

use Iconshed\Core\Scanning\KnownPrefixes;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class KnownPrefixesTest extends TestCase
{
    #[DataProvider('texts')]
    public function test_tells_names_and_their_starts_from_other_text(string $text, bool $isName, bool $startsName): void
    {
        $prefixes = new KnownPrefixes(['heroicon', 'bi']);

        $this->assertSame(
            [$isName, $startsName],
            [$prefixes->isName($text), $prefixes->startsName($text)],
        );
    }

    /**
     * @return iterable<string, array{string, bool, bool}>
     */
    public static function texts(): iterable
    {
        yield 'name' => ['heroicon-o-home', true, true];
        yield 'one character' => ['bi-x', true, true];
        yield 'digits' => ['bi-1-circle', true, true];
        yield 'subdirectory' => ['bi-brands.github', true, true];
        yield 'underscore' => ['bi-arrow_up', true, true];
        yield 'trailing dash' => ['heroicon-o-', false, true];
        yield 'only the prefix and a dash' => ['heroicon-', false, true];
        yield 'format' => ['heroicon-%s-home', false, true];
        yield 'numbered format' => ['heroicon-o-%1$s', false, true];
        yield 'format with a precision' => ['heroicon-%.1s-home', false, true];
        yield 'character format' => ['heroicon-%c-home', false, true];
        yield 'format with flags and a width' => ["bi-%'03d", false, true];
        yield 'numbered format with a width' => ['bi-%2$-5s', false, true];
        yield 'format with a star width and precision' => ['heroicon-%.*s-home-%*d', false, true];
        yield 'format with the space flag' => ['bi-% s', false, true];
        yield 'format with a length modifier' => ['bi-%ld', false, true];
        yield 'format with numbered stars' => ['bi-%1$*2$s-%*1$.*3$d', false, true];
        yield 'format padded with a line break' => ["bi-%'\n5d", false, true];
        yield 'format padded with spaces' => ["bi-%' 5d", false, true];
        // Prose that reads as the space flag is reported once too many rather than miss a format.
        yield 'percent and a space' => ['bi-100% done', false, true];
        yield 'trailing dot' => ['bi-weekly.', false, true];
        yield 'prefix alone' => ['heroicon', false, false];
        yield 'part of a segment' => ['heroicons-o-home', false, false];
        yield 'prefix later in the text' => ['x-heroicon-o-home', false, false];
        yield 'sentence' => ['bi-weekly report', false, false];
        // A conversion can be finished by what follows, as in "'bi-%'.$type".
        yield 'percent sign' => ['bi-100%', false, true];
        yield 'unfinished conversion' => ["bi-%1\$'x-5.", false, true];
        yield 'unfinished padding character' => ["bi-%'", false, true];
        yield 'numbered star cut before its dollar' => ['bi-%1$*2', false, true];
        yield 'line break at the end' => ["bi-house\n", false, false];
        yield 'invalid utf-8' => ["bi-house\xF0", false, false];
        yield 'unknown prefix' => ['line-through', false, false];
        yield 'empty' => ['', false, false];
    }

    public function test_rejects_a_long_run_of_format_flags_without_backtracking(): void
    {
        // A zero is a flag or a width digit; tried both ways, the pattern would give up on the backtrack limit.
        $isStart = (new KnownPrefixes(['bi']))->startsName('bi-%'.str_repeat('0', 100000).'!');

        $this->assertFalse($isStart);
        $this->assertSame(PREG_NO_ERROR, preg_last_error());
    }

    public function test_judges_a_long_run_of_padding_characters_in_linear_time(): void
    {
        // Each "'%" is a padding character: a search for a conversion that restarts at every "%" would be quadratic.
        $prefixes = new KnownPrefixes(['bi']);
        $text = 'bi-'.str_repeat("%'", 100000);

        $this->assertTrue($prefixes->startsName($text));
        // Read, not given up on.
        $this->assertSame(PREG_NO_ERROR, preg_last_error());
    }

    public function test_reads_a_long_run_of_conversions(): void
    {
        $prefixes = new KnownPrefixes(['bi']);
        $text = 'bi-'.str_repeat('%s', 5000);

        $this->assertTrue($prefixes->startsName($text));
        // Read, not given up on.
        $this->assertSame(PREG_NO_ERROR, preg_last_error());
    }

    public function test_takes_text_it_cannot_judge_as_the_start_of_a_name(): void
    {
        // A pattern can give up, as on PCRE's limits; a usage too many is better than a missed one.
        $jit = (string) ini_get('pcre.jit');
        $limit = (string) ini_get('pcre.backtrack_limit');
        ini_set('pcre.jit', '0');
        ini_set('pcre.backtrack_limit', '1');

        try {
            $prefixes = new KnownPrefixes(['bi']);
            $judged = [$prefixes->isName('bi-house'), $prefixes->startsName('bi-house')];
        } finally {
            ini_set('pcre.jit', $jit);
            ini_set('pcre.backtrack_limit', $limit);
        }

        $this->assertSame([false, true], $judged);
    }

    public function test_merges_the_lists(): void
    {
        $prefixes = new KnownPrefixes(['heroicon', 'bi'], [], ['bi', 'lucide']);

        $this->assertTrue($prefixes->isName('heroicon-o-home'));
        $this->assertTrue($prefixes->isName('bi-house'));
        $this->assertTrue($prefixes->isName('lucide-house'));
    }

    public function test_without_prefixes_nothing_is_a_name(): void
    {
        $this->assertFalse((new KnownPrefixes)->startsName('heroicon-o-home'));
        $this->assertFalse((new KnownPrefixes([]))->isName('-home'));
    }

    public function test_prefix_is_not_a_pattern(): void
    {
        $this->assertFalse((new KnownPrefixes(['b.']))->isName('bi-house'));
        $this->assertTrue((new KnownPrefixes(['b/.']))->isName('b/.-house'));
    }

    #[DataProvider('invalidPrefixes')]
    public function test_rejects_a_prefix_blade_icons_cannot_use(string $prefix): void
    {
        $this->expectException(InvalidArgumentException::class);

        new KnownPrefixes(['heroicon'], [$prefix]);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidPrefixes(): iterable
    {
        yield 'empty' => [''];
        yield 'with a dash' => ['my-icons'];
    }
}
