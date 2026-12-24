<?php

declare(strict_types=1);

namespace Iconshed\Tests\Core\Scanning\Php;

use ErrorException;
use Iconshed\Core\Scanning\ExtractionResult;
use Iconshed\Core\Scanning\IconUsage;
use Iconshed\Core\Scanning\KnownPrefixes;
use Iconshed\Core\Scanning\MemoryBudget;
use Iconshed\Core\Scanning\Php\PhpStringExtractor;
use Iconshed\Core\Scanning\SourceFile;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Icon calls are tested in PhpIconCallsTest.
 */
final class PhpStringExtractorTest extends TestCase
{
    public function test_supports_php_files_but_not_blade_files(): void
    {
        $extractor = new PhpStringExtractor(new KnownPrefixes);

        $this->assertTrue($extractor->supports('app/Menu.php'));
        $this->assertFalse($extractor->supports('resources/views/menu.blade.php'));
        // Where the case of file names does not count, PHP loads such a class too.
        $this->assertTrue($extractor->supports('app/Menu.PHP'));
        // Only where the case of file names does not count can this be a view. Read as PHP too, it is never left out.
        $this->assertTrue($extractor->supports('resources/views/menu.Blade.php'));
        $this->assertTrue($extractor->supports('resources/views/menu.blade.PHP'));
        $this->assertFalse($extractor->supports('app/menu.js'));
    }

    /**
     * @param  list<string>  $expected
     */
    #[DataProvider('strings')]
    public function test_finds_icon_names_in_strings(string $code, array $expected): void
    {
        $this->assertSame($expected, $this->usages($code));
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function strings(): iterable
    {
        yield 'no icons' => ['return 1;', []];
        yield 'single quotes' => ["\$a = 'heroicon-o-home';", ['1 exact heroicon-o-home']];
        yield 'double quotes' => ['$a = "heroicon-o-home";', ['1 exact heroicon-o-home']];
        yield 'binary string' => ["\$a = b'heroicon-o-home';", ['1 exact heroicon-o-home']];
        yield 'same name twice' => ["['bi-x',\n'bi-x'];", ['1 exact bi-x', '2 exact bi-x']];
        yield 'array keys and values' => ["['bi-a' => 'bi-b', 'x' => ['bi-c']];", ['1 exact bi-a', '1 exact bi-b', '1 exact bi-c']];
        yield 'match arms' => [
            "\$a = match (\$b) {\n1 => 'bi-a',\ndefault => 'bi-b',\n};",
            ['2 exact bi-a', '3 exact bi-b'],
        ];
        yield 'named argument' => ["make(label: 'Home', icon: 'bi-house');", ['1 exact bi-house']];
        yield 'constant' => ["class A { const ICON = 'bi-house'; }", ['1 exact bi-house']];
        yield 'attribute' => ["#[Icon('bi-house')] class A {}", ['1 exact bi-house']];
        yield 'default value' => ["function f(\$icon = 'bi-house') {}", ['1 exact bi-house']];
        yield 'heredoc' => ["\$a =\n<<<X\n  heroicon-o-home\n  X;", ['2 exact heroicon-o-home']];
        yield 'nowdoc' => ["\$a = <<<'X'\nheroicon-o-home\nX;", ['1 exact heroicon-o-home']];
        yield 'escapes in double quotes' => ['$a = ["bi-\x78", "bi-\170", "\u{62}i-x", "bi-\u{0078}", "bi-\170\x", "bi-\570"];', ['1 exact bi-x', '1 exact bi-x', '1 exact bi-x', '1 exact bi-x', '1 exact bi-x']];
        yield 'hex escape with a capital' => ['$a = "bi-\X78";', ['1 exact bi-x']];
        yield 'other escapes' => ['$a = ["bi-\t", "bi-\r", "bi-\v", "bi-\e", "bi-\f", "bi-\$"];', []];
        yield 'leading zeros of a code point' => ['$a = "bi-\u{0000000000000000000078}";', ['1 exact bi-x']];
        yield 'escapes in single quotes' => ["\$a = ['bi-\\x78', 'bi-\\\\x'];", []];
        yield 'escapes in a heredoc' => ["\$a = <<<X\nbi-\\x78\nX;", ['1 exact bi-x']];
        yield 'space that belongs to a heredoc' => ["\$a = <<<X\n bi-x\nX; \$b = <<<X\n    bi-x\n  X;", []];
        yield 'space that belongs to a nowdoc' => ["\$a = <<<'X'\nbi-x \nX;", []];
        yield 'indented heredoc with a variable' => ["\$a = <<<X\n  bi-x\n  {\$b}\n  X;", []];
        yield 'escaped line break at the end of a heredoc' => ["\$a = <<<X\nbi-x\\n\nX;", []];
        yield 'no escapes in a nowdoc' => ["\$a = <<<'X'\nbi-\\x78\nX;", []];
        yield 'escapes that give no name' => ['$a = ["bi-\u{e9}", "bi-\n", "bi-\\x", "bi-\$x", "bi-\q"];', []];
        yield 'windows line endings in a heredoc and a nowdoc' => ["\$a = <<<X\r\nbi-x\r\nX;\r\n\$b = <<<'Y'\r\n  bi-y\r\n  Y;", ['1 exact bi-x', '4 exact bi-y']];
        yield 'empty heredoc' => ["\$a = <<<X\nX; \$b = 'bi-x';", ['2 exact bi-x']];
        yield 'windows line endings' => ["\r\n\r\n\$a = 'bi-x';", ['3 exact bi-x']];
        yield 'line less indented than the end of a heredoc' => ["\$a = <<<X\nbi-x\n  X; \$b = ;", ['1 exact bi-x']];
        yield 'heredoc with a long indentation' => ["\$a = <<<X\n".str_repeat(' ', 40000)."bi-x\n".str_repeat(' ', 40000).'X;', ['1 exact bi-x']];
        yield 'old mac line endings in a heredoc' => ["\$a = <<<X\r  bi-x\r  X; \$b = <<<'X'\rbi-y\rX;", ['1 exact bi-x', '3 exact bi-y']];
        yield 'invalid utf-8 elsewhere' => ["\$a = \"\xF0\"; \$b = 'bi-x';", ['1 exact bi-x']];

        yield 'line comment' => ["// 'bi-x'\n# 'bi-x'", []];
        yield 'block comment' => ["/* 'bi-x' */ /** 'bi-x' */", []];
        yield 'look-alike strings' => ["['line-through', 'bi', 'bing-x', 'a bi-x', 'bi-x y', 'x-bi-x'];", []];
        yield 'html outside php' => ["?>'bi-x' <p class=\"bi-x\"><?php", []];
    }

    /**
     * @param  list<string>  $expected
     */
    #[DataProvider('fragments')]
    public function test_reports_fragments_as_dynamic(string $code, array $expected): void
    {
        $this->assertSame($expected, $this->usages($code));
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function fragments(): iterable
    {
        yield 'concatenation' => ["\$a = 'heroicon-o-'.\$name;", ["1 dynamic 'heroicon-o-'.\$name"]];
        yield 'concatenation in the middle' => ["f('heroicon-'.g(\$a, 'b').'-home', 1);", ["1 dynamic 'heroicon-'.g(\$a, 'b').'-home'"]];
        yield 'concatenation after a full name' => ["\$a = 'bi-arrow'.\$b;", ["1 dynamic 'bi-arrow'.\$b"]];
        yield 'concatenation up to the end of the file' => ["\$a = 'bi-'.\$b", ["1 dynamic 'bi-'.\$b"]];
        yield 'concatenation in an array key' => ["['bi-'.\$a => 1];", ["1 dynamic 'bi-'.\$a"]];
        yield 'concatenation before the name' => ["\$a = \$b.'bi-house';", ['1 exact bi-house']];
        yield 'several fragments in a concatenation' => ["\$a = 'bi-'.\$b.'bi-'.\$c; \$d = 'bi-';", ["1 dynamic 'bi-'.\$b.'bi-'.\$c", "1 dynamic 'bi-'"]];
        yield 'full name in brackets before a concatenation' => ["\$a = ('bi-arrow') . \$b;", ['1 exact bi-arrow', "1 dynamic ('bi-arrow') . \$b"]];
        yield 'full name in several brackets' => ["\$a = (('bi-arrow')) . \$b;", ['1 exact bi-arrow', "1 dynamic (('bi-arrow')) . \$b"]];
        yield 'ternary in brackets' => ["\$a = (\$b\n? 'bi-a' : 'bi-c') . \$d;", ['2 exact bi-a', "2 dynamic (\$b\n? 'bi-a' : 'bi-c') . \$d", '2 exact bi-c']];
        yield 'match before a concatenation' => ["\$a = match (\$b) { 1 => 'bi-a', default => ('bi-c') } . \$d;", ['1 exact bi-a', "1 dynamic match (\$b) { 1 => 'bi-a', default => ('bi-c') } . \$d", '1 exact bi-c']];
        yield 'match in brackets' => ["\$a = (match (\$b) { 1 => 'bi-a' }) . \$d;", ['1 exact bi-a', "1 dynamic (match (\$b) { 1 => 'bi-a' }) . \$d"]];
        yield 'heredoc in brackets' => ["\$a = (<<<X\nbi-a\nX) . \$b;", ['1 exact bi-a', "1 dynamic (<<<X\nbi-a\nX) . \$b"]];
        yield 'fragment after a name in a continued group' => ["\$a = ('bi-'.\$b.'bi-x' | 'bi-'.\$c).\$d;", ["1 dynamic 'bi-'.\$b.'bi-x' | 'bi-'.\$c", '1 exact bi-x', "1 dynamic ('bi-'.\$b.'bi-x' | 'bi-'.\$c).\$d"]];
        yield 'fragment in the condition of a known argument in another one' => ["\$a->icon(\$b->icon('bi-'.\$c ? 'x' : 'y') ? 'x' : 'y'); \$a->icon('bi-'.\$c ? 'x' : 'y');", []];
        yield 'fragment that is a result of a known argument in another one' => ["\$a->icon(\$b->icon(\$c ? 'bi-' : 'y') ? 'x' : 'y');", ["1 dynamic 'bi-'"]];
        yield 'fragment in another call in a known argument in another one' => ["\$a->icon(\$b->icon(c('bi-'.\$c) ? 'x' : 'y') ? 'x' : 'y');", ["1 dynamic 'bi-'.\$c"]];
        yield 'nowdoc in a match' => ["\$a = match (\$b) { 1 => <<<'X'\nbi-a\nX } . \$d;", ['1 exact bi-a', "1 dynamic match (\$b) { 1 => <<<'X'\nbi-a\nX } . \$d"]];
        yield 'call in a string in brackets' => ['$a = ("{$f(\'bi-a\')}") . $b;', ['1 exact bi-a']];
        yield 'match subject' => ["\$a = (match ('bi-a') { 1 => 2 }) . \$d;", ['1 exact bi-a']];
        yield 'brackets before a fragment' => ["\$a = ('bi-a') . 'bi-' . \$b;", ['1 exact bi-a', "1 dynamic ('bi-a') . 'bi-' . \$b"]];
        yield 'brackets inside continued brackets' => ["\$a = (('bi-a') . \$b) . \$c;", ['1 exact bi-a', "1 dynamic ('bi-a') . \$b"]];
        yield 'brackets in an icon call' => ["\$a->icon(('bi-a') . \$b);", ["1 dynamic ('bi-a') . \$b", '1 exact bi-a']];
        yield 'brackets in the condition of a known argument' => ["\$a->icon(('bi-a') . \$b ? 'x' : 'y');", ['1 exact bi-a']];
        yield 'brackets without a concatenation' => ["\$a = ('bi-a'); \$c = \$b . ('bi-a');", ['1 exact bi-a', '1 exact bi-a']];
        yield 'arguments before a concatenation' => [
            "\$a = svg('bi-a') . A\\svg('bi-a') . \$f('bi-a') . f()('bi-a') . \$f[0]('bi-a') . \$b->{'c'}('bi-a') . A::print('bi-a') . 'f'('bi-a') . (svg('bi-a')) . \$d;",
            array_fill(0, 9, '1 exact bi-a'),
        ];
        yield 'arguments of other calls before a concatenation' => [
            "\$a = \\svg('bi-a') . namespace\\svg('bi-a') . new static('bi-a') . array('bi-a') . empty('bi-a') . isset(\$c['bi-a']) . eval('bi-a') . exit('bi-a') . \"f{\$b}\"('bi-a') . <<<X\nf\nX('bi-a') . \$d;",
            [...array_fill(0, 9, '1 exact bi-a'), '3 exact bi-a'],
        ];
        yield 'whole array before a concatenation' => ["\$a = ['bi-a'] . \$b; \$c = [['bi-c'], 'bi-d'] . \$b;", ['1 exact bi-a', '1 exact bi-c', '1 exact bi-d']];
        yield 'whole array inside a continued element' => ["\$a = [['bi-a'] . \$b, 'bi-c'][\$d] . \$e;", ['1 exact bi-a', "1 dynamic [['bi-a'] . \$b, 'bi-c'][\$d] . \$e", '1 exact bi-c']];
        yield 'element of an array before a concatenation' => ["\$a = ['bi-a', 'bi-c'][\$b] . \$d;", ['1 exact bi-a', "1 dynamic ['bi-a', 'bi-c'][\$b] . \$d", '1 exact bi-c']];
        yield 'element of a nested array in brackets before a concatenation' => ["\$a = ([['bi-a']])[0][\$b] . \$d;", ['1 exact bi-a', "1 dynamic ([['bi-a']])[0][\$b] . \$d"]];
        yield 'element of an array in the long syntax' => ["\$a = array('bi-a')[\$b] . \$d; \$c = (array('bi-a')[\$b]) . \$d;", ['1 exact bi-a', "1 dynamic array('bi-a')[\$b] . \$d", '1 exact bi-a', "1 dynamic (array('bi-a')[\$b]) . \$d"]];
        yield 'long array in brackets before an index' => ["\$a = (array('bi-a'))[\$b] . \$d;", ['1 exact bi-a', "1 dynamic (array('bi-a'))[\$b] . \$d"]];
        yield 'long array in a long array' => ["\$a = array(array('bi-a'))[0][\$b] . \$d;", ['1 exact bi-a', "1 dynamic array(array('bi-a'))[0][\$b] . \$d"]];
        yield 'long array in an array' => ["\$a = [array('bi-a')][0][\$b] . \$d;", ['1 exact bi-a', "1 dynamic [array('bi-a')][0][\$b] . \$d"]];
        yield 'long arrays in a ternary' => ["\$a = (\$c ? array('bi-a') : array('bi-c'))[\$b] . \$d;", ['1 exact bi-a', "1 dynamic (\$c ? array('bi-a') : array('bi-c'))[\$b] . \$d", '1 exact bi-c']];
        yield 'name after a variable in the same string' => ['$a = "{$b}bi-x";', ['1 dynamic "{$b}bi-x"']];
        yield 'name after several variables' => ["\$a = \"\$b[0]{\$c['d']}\$e->f{\$g}bi-\$h\" . 'i';", ["1 dynamic \"\$b[0]{\$c['d']}\$e->f{\$g}bi-\$h\" . 'i'"]];
        yield 'name after a variable in an indented heredoc' => ["\$a = <<<X\n  {\$b}bi-x\n  X;", ["1 dynamic <<<X\n  {\$b}bi-x\n  X"]];
        yield 'other text after a variable' => ["\$a = \"{\$b} done\" . \"{\$b} bi-x\" . \"a{\$b}bi-x\" . <<<X\n  {\$b}  bi-x\n  X;", []];
        yield 'method named match' => ["\$a = A::match(\$c)('bi-a') . \$b;", ['1 exact bi-a']];
        yield 'method named array' => ["\$a = (A::array('bi-a')) . \$d; \$c = A::array('bi-a')[\$b] . \$d;", ['1 exact bi-a', '1 exact bi-a']];
        yield 'function that returns an array in continued brackets' => ["\$a = (\$c ? (function (): array { return ['bi-a']; })()[0] : '') . \$d;", ['1 exact bi-a']];
        yield 'array without a concatenation' => ["\$a = ['bi-a'][\$b]; \$c = ['bi-a'];", ['1 exact bi-a', '1 exact bi-a']];
        yield 'array in continued brackets' => ["\$a = (\$b['bi-a']) . \$c;", ['1 exact bi-a']];
        yield 'fragment alone' => ["const PREFIX = 'heroicon-o-';", ["1 dynamic 'heroicon-o-'"]];
        yield 'format' => ["sprintf('heroicon-%s-home', \$a);", ["1 dynamic 'heroicon-%s-home'"]];
        yield 'conversion finished by a concatenation' => ["sprintf('bi-%'.\$a, \$b);", ["1 dynamic 'bi-%'.\$a"]];
        yield 'conversion in brackets finished by a concatenation' => ["sprintf(('bi-%').\$a, \$b);", ["1 dynamic 'bi-%'"]];
        yield 'conversion in a ternary finished by a concatenation' => ["sprintf((\$c ? 'bi-%' : 'bi-x').\$a, \$b);", ["1 dynamic 'bi-%'", '1 exact bi-x', "1 dynamic (\$c ? 'bi-%' : 'bi-x').\$a"]];
        yield 'start of a name that cannot end it, in brackets' => ["\$a = ('bi-arrow_').\$b;", ["1 dynamic 'bi-arrow_'"]];
        // Another statement or a function can continue it.
        yield 'prose that reads as the start of a name' => ["\$a = 'bi-weekly.';", ["1 dynamic 'bi-weekly.'"]];
        yield 'start of a name that nothing continues here' => ["\$b = 'bi-arrow_'; \$b .= \$c; trim('bi-%').\$a;", ["1 dynamic 'bi-arrow_'", "1 dynamic 'bi-%'"]];
        yield 'conversion finished by an interpolation' => ['$a = "bi-%{$b}";', ['1 dynamic "bi-%{$b}"']];
        yield 'format with a precision' => ["sprintf('heroicon-%.1s-home', \$a);", ["1 dynamic 'heroicon-%.1s-home'"]];
        yield 'interpolation' => ['$a = "heroicon-o-$name";', ['1 dynamic "heroicon-o-$name"']];
        yield 'interpolation after a full name' => ['$a = "bi-arrow{$b->c(1)}";', ['1 dynamic "bi-arrow{$b->c(1)}"']];
        yield 'interpolation in a binary string' => ['$a = b"bi-$b";', ['1 dynamic b"bi-$b"']];
        yield 'interpolation in a heredoc' => ["\$a = <<<X\n  bi-\$b\n  X;", ["1 dynamic <<<X\n  bi-\$b\n  X"]];
        yield 'fragment in a call inside a concatenation' => [
            "\$a = 'bi-' . \$b . svg(\n'heroicon-' . \$c\n);",
            ["1 dynamic 'bi-' . \$b . svg(\n'heroicon-' . \$c\n)", "2 dynamic 'heroicon-' . \$c"],
        ];
        yield 'fragments around a call in a concatenation' => [
            "\$a = 'bi-'.\$b.svg('bi-'.\$c).'bi-'.\$d; \$e = 'bi-'.\$f;",
            ["1 dynamic 'bi-'.\$b.svg('bi-'.\$c).'bi-'.\$d", "1 dynamic 'bi-'.\$c", "1 dynamic 'bi-'.\$f"],
        ];
        yield 'names inside an interpolation' => ['$a = "x {$b["bi-x"]} {$c["bi-$d"]}";', ['1 exact bi-x', '1 dynamic "bi-$d"']];
        yield 'escaped fragment' => ['$a = "bi-\x2d".$b; $c = "bi-\55";', ['1 dynamic "bi-\x2d".$b', '1 dynamic "bi-\55"']];
        yield 'interpolation after an escape' => ['$a = "\x62i-$b";', ['1 dynamic "\x62i-$b"']];
        yield 'interpolation without a prefix' => ['$a = "$b bi-x"; $c = "{$d}-bi-x";', []];
        yield 'interpolated sentence' => ['$a = "bi-weekly report $b";', []];
    }

    public function test_finds_a_name_in_the_place_of_the_name_of_a_namespace(): void
    {
        $result = $this->extractor()->extract(new SourceFile('app/a.php', "<?php namespace 'bi-house'; namespace b'bi-x'; namespace \$a; namespace"));

        $this->assertSame(['bi-house', 'bi-x'], array_map(static fn (IconUsage $usage): ?string => $usage->name, $result->usages));
        $this->assertCount(1, $result->warnings);
    }

    public function test_does_not_scan_a_file_that_could_fill_the_memory(): void
    {
        $prefixes = new KnownPrefixes(['bi']);
        $file = new SourceFile('app/a.php', '<?php '.str_repeat('[];', 30_000)."'bi-x';");
        // Blocks an earlier test left behind would be given back in between and make room.
        gc_mem_caches();

        $result = (new PhpStringExtractor($prefixes, new MemoryBudget(memory_get_usage(true) + 20_000_000)))->extract($file);
        $enough = (new PhpStringExtractor($prefixes, new MemoryBudget(memory_get_usage(true) + 50_000_000)))->extract($file);

        $this->assertSame([], $result->usages);
        $this->assertCount(1, $result->warnings);
        $this->assertStringContainsString('memory_limit', $result->warnings[0]->message);
        $this->assertEquals(new ExtractionResult([IconUsage::exact('bi-x', 'app/a.php', 1)], []), $enough);
    }

    public function test_scans_a_large_list_of_names_that_fits_into_the_memory_left(): void
    {
        $file = new SourceFile('app/a.php', "<?php enum A: string {\n".implode('', array_map(
            static fn (int $number): string => "    case AlignBoxCenterFilled{$number} = 'bi-align-box-center-filled-{$number}';\n",
            range(1, 1_500),
        )).'}');
        gc_mem_caches();
        // Less than 300 bytes for each byte of the file, but enough for each of its words and signs.
        $budget = new MemoryBudget(memory_get_usage(true) + 8 * 1024 * 1024 + strlen($file->contents) * 200);

        $result = (new PhpStringExtractor(new KnownPrefixes(['bi']), $budget))->extract($file);

        $this->assertSame([], $result->warnings);
        $this->assertCount(1_500, $result->usages);
    }

    /**
     * Just above a power of two PHP doubles its arrays, so these sizes need the most memory for each byte.
     */
    public function test_a_dense_file_never_exceeds_a_real_memory_limit(): void
    {
        // A file, since "php -r" gets its quotes changed on Windows.
        $script = (string) tempnam(sys_get_temp_dir(), 'iconshed');
        file_put_contents($script, <<<'PHP'
            <?php
            require $argv[1];
            $file = new Iconshed\Core\Scanning\SourceFile('a.php', '<?php '.str_repeat(stripcslashes($argv[3]), (int) $argv[2])."'bi-x';");
            $result = (new Iconshed\Core\Scanning\Php\PhpStringExtractor(new Iconshed\Core\Scanning\KnownPrefixes(['bi'])))->extract($file);
            echo $result->warnings === [] ? 'scanned' : 'skipped';
            PHP);
        $outcomes = [];

        $runs = [
            ['12M', 8_200, '{}'], ['14M', 8_200, '{}'], ['24M', 8_200, '{}'], ['20M', 32_800, '{}'], ['24M', 32_800, '{}'], ['28M', 32_800, '{}'], ['48M', 32_800, '{}'], ['72M', 131_100, '{}'],
            // Two signs for three bytes, so only the count of them shows that the second one fits.
            ['24M', 32_800, 'ab;'], ['36M', 32_800, 'ab;'],
            // One token, but each line takes memory. Escaped, since Windows cannot pass a line break.
            ['16M', 270_000, '\n'],
        ];

        foreach ($runs as [$limit, $count, $code]) {
            $output = [];
            exec(sprintf('%s -d memory_limit=%s %s %s %d %s 2>&1', escapeshellarg(PHP_BINARY), $limit, escapeshellarg($script), escapeshellarg(dirname(__DIR__, 4).'/vendor/autoload.php'), $count, escapeshellarg($code)), $output);
            $outcomes[] = "{$limit} ".implode(' ', $output);
        }

        unlink($script);

        $this->assertSame(['12M skipped', '14M skipped', '24M scanned', '20M skipped', '24M skipped', '28M skipped', '48M scanned', '72M skipped', '24M skipped', '36M scanned', '16M skipped'], $outcomes);
    }

    public function test_warns_about_short_open_tags_that_this_process_does_not_read(): void
    {
        // The setting cannot change while PHP runs. A file, since "php -r" gets its quotes changed on Windows.
        $script = (string) tempnam(sys_get_temp_dir(), 'iconshed');
        file_put_contents($script, <<<'PHP'
            <?php
            require $argv[1];
            $extractor = new Iconshed\Core\Scanning\Php\PhpStringExtractor(new Iconshed\Core\Scanning\KnownPrefixes(['bi']));

            // A pattern that fails must not hide the tag. First, since PHP keeps compiled patterns.
            [$jit, $limit] = [ini_set('pcre.jit', '0'), ini_set('pcre.backtrack_limit', '0')];
            echo count($extractor->extract(new Iconshed\Core\Scanning\SourceFile('a.php', "<?\n\$a = 'b';"))->warnings), "\n";
            ini_set('pcre.jit', $jit);
            ini_set('pcre.backtrack_limit', $limit);

            $codes = [
                "<?php \$a = 'bi-a'; ?>\n<p>\n<? \$b = 'bi-b'; ?>",
                "<?\n\$a = 'bi-a';",
                "<?php \$a = '<? bi-b'; // <?\n?>\n<?= 'bi-a' ?>",
                "<p>\n<?xml_parser_create(); \$a = 'bi-a';",
                "<?xml\n('bi-a');",
                "<?xml-stylesheet('bi-a');",
                "<?php \$a = 'bi-a';\n__halt_compiler();\n<? data",
            ];

            foreach ($codes as $code) {
                $result = $extractor->extract(new Iconshed\Core\Scanning\SourceFile('a.php', $code));
                echo implode(',', array_column($result->usages, 'name')), '|', implode(',', array_column($result->warnings, 'line')), "\n";
            }

            $xml = $extractor->extract(new Iconshed\Core\Scanning\SourceFile('a.php', "<?xml version=\"1.0\"?>\n<?XML-stylesheet href=\"a\"?>\n<?php \$a = 'bi-a';"));
            echo count($xml->warnings);
            PHP);
        $outcomes = [];

        foreach ([0, 1] as $setting) {
            $output = [];
            exec(sprintf('%s -d short_open_tag=%d %s %s 2>&1', escapeshellarg(PHP_BINARY), $setting, escapeshellarg($script), escapeshellarg(dirname(__DIR__, 4).'/vendor/autoload.php')), $output);
            $outcomes[] = $output;
        }

        unlink($script);

        // With the setting on, "<?xml" is a syntax error, which has a warning of its own.
        $this->assertSame([['1', 'bi-a|3', '|1', 'bi-a|', '|2', '|1', '|1', 'bi-a|', '0'], ['0', 'bi-a,bi-b|', 'bi-a|', 'bi-a|', 'bi-a|', 'bi-a|', 'bi-a|', 'bi-a|', '1']], $outcomes);
    }

    public function test_warns_about_a_syntax_error_and_still_finds_icons(): void
    {
        $result = $this->extractor()->extract(new SourceFile('app/a.php', "<?php\n\$a = ['bi-a', );\n\$b = 'bi-b'; // 'bi-c'"));

        $this->assertEquals([IconUsage::exact('bi-a', 'app/a.php', 2), IconUsage::exact('bi-b', 'app/a.php', 3)], $result->usages);
        $this->assertCount(1, $result->warnings);
        $this->assertSame(['app/a.php', 2], [$result->warnings[0]->file, $result->warnings[0]->line]);
    }

    public function test_warns_about_a_file_that_is_too_large_to_parse(): void
    {
        $code = "<?php 'bi-x'; //";
        $limit = 512 * 1024;

        $atLimit = $this->extractor()->extract(new SourceFile('app/a.php', str_pad($code, $limit, '.')));
        $aboveLimit = $this->extractor()->extract(new SourceFile('app/a.php', str_pad($code, $limit + 1, '.')));

        $this->assertCount(1, $atLimit->usages);
        $this->assertSame([], $atLimit->warnings);
        $this->assertSame([], $aboveLimit->usages);
        $this->assertCount(1, $aboveLimit->warnings);
    }

    public function test_does_not_scan_a_large_file_with_a_syntax_error(): void
    {
        // PHP itself can take minutes to tokenize a broken file, or crash, as S-103 records.
        $code = "<?php 'bi-x'; ) //";
        $limit = 8 * 1024;

        $atLimit = $this->extractor()->extract(new SourceFile('app/a.php', str_pad($code, $limit, '.')));
        $aboveLimit = $this->extractor()->extract(new SourceFile('app/a.php', str_pad($code, $limit + 1, '.')));

        $this->assertCount(1, $atLimit->usages);
        $this->assertStringContainsString('it was scanned', $atLimit->warnings[0]->message);
        $this->assertSame([], $aboveLimit->usages);
        $this->assertCount(1, $aboveLimit->warnings);
        $this->assertSame(['app/a.php', 1], [$aboveLimit->warnings[0]->file, $aboveLimit->warnings[0]->line]);
        $this->assertStringContainsString('larger than 8 KB, so it was not scanned for icons in PHP strings', $aboveLimit->warnings[0]->message);
    }

    /**
     * @param  list<string>  $expected
     */
    #[DataProvider('brokenFiles')]
    public function test_broken_file_does_not_stop_the_scan(string $code, array $expected): void
    {
        $file = new SourceFile('app/a.php', '<?php '.$code);

        $this->assertCount(1, $this->extractor()->extract($file)->warnings);
        $this->assertSame($expected, $this->usages($code));
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function brokenFiles(): iterable
    {
        yield 'compile error' => ["final abstract class A { const B = 'bi-x'; }", ['1 exact bi-x']];
        yield 'open string' => ["'bi-x'; \$a = \"bi-\$b", ['1 exact bi-x', '1 dynamic "bi-$b']];
        yield 'first code point too large' => ['"\u{110000}"; $a = "bi-x";', ['1 exact bi-x']];
        yield 'code point too large' => ['"bi-\u{FFFFFFFFFFFFFFFFFFFFFFFF}";', []];
        yield 'open comment' => ["'bi-x'; /* 'bi-y'", ['1 exact bi-x']];
        yield 'open call' => ["\$a->icon(\$b; \$c = 'bi-x';", ['1 dynamic $b', '1 exact bi-x']];
        yield 'open call at the end' => ['$a->icon($b', ['1 dynamic $b']];
        yield 'open calls one after another' => ["\$a->icon(\$b\n\$c->icon(\$d", ["1 dynamic \$b\n\$c->icon", '2 dynamic $d']];
        yield 'open bracket at the end' => ['$a->icon(', []];
        yield 'open bracket at the start of an open call' => ['$a->icon([$b, $c', ['1 dynamic [$b']];
        yield 'class keyword right after another' => ["class A class B { const C = 'bi-x'; } \$a->icon(A::C);", ['1 exact bi-x', '1 dynamic A::C']];
        yield 'open class body' => ["class A { const X = 'bi-x'; function f() { \$a->icon(self::X);", ['1 exact bi-x', '1 dynamic self::X']];
        yield 'known argument of an open call' => ["\$a->icon('bi-x'[\$i", ["1 dynamic 'bi-x'", '1 exact bi-x']];
        yield 'import without a semicolon' => ['use Filament\\Support\\Icons\\Heroicon use A\\B; $a->icon(Heroicon::Home);', ['1 dynamic Heroicon::Home']];
        yield 'class keywords in brackets before a body' => ["(class) (class) { const B = 'bi-x'; } \$a->icon(A::B);", ['1 exact bi-x', '1 dynamic A::B']];
        yield 'trait in a class inside a class left open' => ['class A { class B { use Filament\\Support\\Icons\\Heroicon; $a->icon(Heroicon::Home);', ['1 dynamic Heroicon::Home']];
        yield 'nested group import' => ['use Filament\\{Support\\{Icons\\Heroicon}}; $a->icon(Heroicon::Home);', ['1 dynamic Heroicon::Home']];
        yield 'import in brackets' => ['(use Filament\\Support\\Icons\\Heroicon); $a->icon(Heroicon::Home);', ['1 dynamic Heroicon::Home']];
        yield 'calls left open around a wrong closer' => ['$a->icon($b, [$c->icon($d]', ['1 dynamic $b', '1 dynamic $d]']];
        yield 'call left open after a wrong closer' => ['[$a->icon($b] $c->icon($d', ['1 dynamic $b] $c->icon', '1 dynamic $d']];
        yield 'class without a body' => ["class A; class B { const C = 'bi-x'; } \$a->icon(A::C);", ['1 exact bi-x', '1 dynamic A::C']];
        yield 'wrong brackets' => ["\$a->icon([\$b); \$c = 'bi-x';", ['1 dynamic [$b', '1 exact bi-x']];
        yield 'open ternary' => ['$a->icon($b ? 1);', ['1 dynamic $b ? 1']];
        yield 'open match' => ['$a->icon(match ($b));', ['1 dynamic match ($b)']];
        yield 'empty condition' => ['$a->icon(?: 1);', ['1 dynamic ?: 1']];
    }

    public function test_deprecated_syntax_does_not_reach_the_error_handler(): void
    {
        set_error_handler(static function (int $level, string $message): never {
            throw new ErrorException($message, 0, $level);
        });

        try {
            $result = $this->extractor()->extract(new SourceFile('app/a.php', "<?php \$a = (integer) 'bi-x';"));
        } finally {
            restore_error_handler();
        }

        $this->assertCount(1, $result->usages);
        $this->assertSame([], $result->warnings);
    }

    public function test_compile_warnings_are_not_printed(): void
    {
        // The tokenizer warns about "\570" at compile time, which no error handler sees.
        $displayErrors = ini_set('display_errors', '1');
        $logErrors = ini_set('log_errors', '0');
        $this->expectOutputString('');

        try {
            $result = $this->extractor()->extract(new SourceFile('app/a.php', '<?php $a = ["bi-\570", "bi-x"];'));
        } finally {
            ini_set('display_errors', (string) $displayErrors);
            ini_set('log_errors', (string) $logErrors);
        }

        // "\570" is "x": PHP keeps the lowest eight bits.
        $this->assertCount(2, $result->usages);
    }

    public function test_reads_code_points_in_a_prefix(): void
    {
        // The first and the last code point of each length in UTF-8, a surrogate, which PHP accepts too, and one
        // whose four bytes all differ.
        $codePoints = [
            '7F' => "\u{7F}", '80' => "\u{80}", '7FF' => "\u{7FF}", '800' => "\u{800}",
            'FFFF' => "\u{FFFF}", '10000' => "\u{10000}", '10FFFF' => "\u{10FFFF}",
            'D800' => "\u{D800}", '1F600' => "\u{1F600}",
        ];

        foreach ($codePoints as $escape => $prefix) {
            $extractor = new PhpStringExtractor(new KnownPrefixes([$prefix]));
            $code = "<?php \$a = [\"\\u{{$escape}}-x\", \"\\u{{$escape}}-{\$b}\"];";

            $usages = $extractor->extract(new SourceFile('app/a.php', $code))->usages;

            $this->assertSame(["{$prefix}-x", null], array_map(static fn (IconUsage $usage): ?string => $usage->name, $usages), "U+{$escape}");
        }
    }

    /**
     * The prefix holds the line break, since only the start of a text decides whether it is a name.
     */
    #[DataProvider('lineBreaks')]
    public function test_removes_the_indentation_after_every_line_break(string $break): void
    {
        $extractor = new PhpStringExtractor(new KnownPrefixes(["a{$break}b"]));

        foreach (['X', "'X'"] as $marker) {
            // The second line has two spaces more than the marker, and PHP keeps those.
            foreach (['  b-x' => ["a{$break}b-x"], '    b-x' => []] as $line => $expected) {
                $code = "<?php \$a = <<<{$marker}{$break}  a{$break}{$line}{$break}  X;";
                $usages = $extractor->extract(new SourceFile('a.php', $code))->usages;

                $this->assertSame($expected, array_map(static fn (IconUsage $usage): ?string => $usage->name, $usages));
            }
        }
    }

    public function test_removes_the_spaces_of_a_blank_line_shorter_than_the_indentation(): void
    {
        $extractor = new PhpStringExtractor(new KnownPrefixes(["a\n\nb"]));

        $usages = $extractor->extract(new SourceFile('a.php', "<?php \$a = <<<X\n  a\n \n  b-x\n  X;"))->usages;

        $this->assertSame(["a\n\nb-x"], array_map(static fn (IconUsage $usage): ?string => $usage->name, $usages));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function lineBreaks(): iterable
    {
        yield 'linux' => ["\n"];
        yield 'windows' => ["\r\n"];
        yield 'old mac' => ["\r"];
    }

    public function test_keeps_the_backslash_before_a_quote_in_a_heredoc(): void
    {
        // PHP removes it in quotes only. No real set has such a prefix.
        $extractor = new PhpStringExtractor(new KnownPrefixes(['b\\"i', 'b"i']));
        $code = '<?php $a = <<<X'."\nb\\\"i-x\nX; ".'$b = "b\\"i-x"; $c = <<<X'."\nb\\\"i-{\$d}\nX;";

        $usages = $extractor->extract(new SourceFile('app/a.php', $code))->usages;

        $this->assertSame(['b\\"i-x', 'b"i-x', null], array_map(static fn (IconUsage $usage): ?string => $usage->name, $usages));
    }

    public function test_reports_a_string_whose_escapes_exceed_the_limits_of_pcre(): void
    {
        $previousJit = ini_set('pcre.jit', '0');
        $previousLimit = ini_set('pcre.backtrack_limit', '1');

        try {
            $usages = $this->usages('$a->{"ic\x6fn"}($c); $a = ["bi-\x78", "bi-\x78".$b, "bi-\x78{$b}", <<<X'."\nbi-\\x78\nX];");
            $laterParts = $this->usages('$a->{"{$b}ic\x6fn"}($c); $a->{<<<X'."\n{\$b}ic\\x6fn\nX}(\$d);");
        } finally {
            ini_set('pcre.jit', (string) $previousJit);
            ini_set('pcre.backtrack_limit', (string) $previousLimit);
        }

        $this->assertSame(['1 dynamic $c', '1 dynamic "ic\x6fn"', '1 dynamic "bi-\x78"', '1 dynamic "bi-\x78".$b', '1 dynamic "bi-\x78{$b}"', "1 dynamic <<<X\nbi-\\x78\nX"], $usages);
        $this->assertSame(['1 dynamic $c', '1 dynamic "{$b}ic\x6fn"', '1 dynamic $d', "1 dynamic <<<X\n{\$b}ic\\x6fn\nX"], $laterParts);
    }

    private function extractor(): PhpStringExtractor
    {
        return new PhpStringExtractor(new KnownPrefixes(['heroicon', 'bi']));
    }

    /**
     * @return list<string> Such as "1 exact bi-x", in the order of the code.
     */
    private function usages(string $code): array
    {
        return array_map(
            static fn (IconUsage $usage): string => $usage->line.($usage->name === null ? " dynamic {$usage->expression}" : " exact {$usage->name}"),
            $this->extractor()->extract(new SourceFile('app/a.php', '<?php '.$code))->usages,
        );
    }
}
