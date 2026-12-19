<?php

declare(strict_types=1);

namespace Iconshed\Tests\Core\Scanning;

use Iconshed\Core\Scanning\SourceFile;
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

    public function test_recognises_invalid_utf8(): void
    {
        $this->assertTrue((new SourceFile('a.php', 'ikon ğ'))->hasValidEncoding());
        $this->assertTrue((new SourceFile('a.php', ''))->hasValidEncoding());
        $this->assertFalse((new SourceFile('a.php', "ikon \xF0"))->hasValidEncoding());
    }
}
