<?php

declare(strict_types=1);

namespace Iconshed\Tests\Core\Scanning;

use Iconshed\Core\Scanning\SourceFile;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SourceFileTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function lineEndings(): iterable
    {
        yield 'LF' => ["\n"];
        yield 'CRLF' => ["\r\n"];
        yield 'CR' => ["\r"];
    }

    #[DataProvider('lineEndings')]
    public function test_finds_line_of_an_offset(string $lineEnding): void
    {
        $contents = implode($lineEnding, ['first', '', 'third']);
        $file = new SourceFile('a.php', $contents);

        $this->assertSame(1, $file->lineAt(0));
        $this->assertSame(3, $file->lineAt((int) strpos($contents, 'third')));
    }

    public function test_finds_lines_at_the_edges_of_the_file(): void
    {
        $file = new SourceFile('a.php', "a\nb\n");

        $this->assertSame(1, $file->lineAt(1));
        $this->assertSame(2, $file->lineAt(2));
        $this->assertSame(3, $file->lineAt(4));
        $this->assertSame(1, (new SourceFile('a.php', ''))->lineAt(0));
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function offsetsOutsideTheFile(): iterable
    {
        yield 'before the start' => [-1];
        yield 'after the end' => [4];
    }

    #[DataProvider('offsetsOutsideTheFile')]
    public function test_rejects_offset_outside_the_file(int $offset): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new SourceFile('a.php', 'abc'))->lineAt($offset);
    }

    public function test_recognises_invalid_utf8(): void
    {
        $this->assertTrue((new SourceFile('a.php', 'ikon ğ'))->hasValidEncoding());
        $this->assertTrue((new SourceFile('a.php', ''))->hasValidEncoding());
        $this->assertFalse((new SourceFile('a.php', "ikon \xF0"))->hasValidEncoding());
    }
}
