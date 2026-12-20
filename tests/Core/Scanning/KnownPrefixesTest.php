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
    public function test_tells_names_and_fragments_from_other_text(string $text, bool $isName, bool $startsName, bool $isFragment): void
    {
        $prefixes = new KnownPrefixes(['heroicon', 'bi']);

        $this->assertSame(
            [$isName, $startsName, $isFragment],
            [$prefixes->isName($text), $prefixes->startsName($text), $prefixes->isFragment($text)],
        );
    }

    /**
     * @return iterable<string, array{string, bool, bool, bool}>
     */
    public static function texts(): iterable
    {
        yield 'name' => ['heroicon-o-home', true, true, false];
        yield 'one character' => ['bi-x', true, true, false];
        yield 'digits' => ['bi-1-circle', true, true, false];
        yield 'subdirectory' => ['bi-brands.github', true, true, false];
        yield 'underscore' => ['bi-arrow_up', true, true, false];
        yield 'trailing dash' => ['heroicon-o-', false, true, true];
        yield 'only the prefix and a dash' => ['heroicon-', false, true, true];
        yield 'format' => ['heroicon-%s-home', false, true, true];
        yield 'numbered format' => ['heroicon-o-%1$s', false, true, true];
        yield 'trailing dot' => ['bi-weekly.', false, true, false];
        yield 'prefix alone' => ['heroicon', false, false, false];
        yield 'part of a segment' => ['heroicons-o-home', false, false, false];
        yield 'prefix later in the text' => ['x-heroicon-o-home', false, false, false];
        yield 'sentence' => ['bi-weekly report', false, false, false];
        yield 'percent sign' => ['bi-100%', false, false, false];
        yield 'line break at the end' => ["bi-house\n", false, false, false];
        yield 'invalid utf-8' => ["bi-house\xF0", false, false, false];
        yield 'unknown prefix' => ['line-through', false, false, false];
        yield 'empty' => ['', false, false, false];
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
