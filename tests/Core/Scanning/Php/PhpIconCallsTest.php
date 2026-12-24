<?php

declare(strict_types=1);

namespace Iconshed\Tests\Core\Scanning\Php;

use Iconshed\Core\Scanning\IconUsage;
use Iconshed\Core\Scanning\KnownPrefixes;
use Iconshed\Core\Scanning\Php\PhpStringExtractor;
use Iconshed\Core\Scanning\SourceFile;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhp;
use PHPUnit\Framework\TestCase;

/**
 * Which icon calls PhpStringExtractor reports as dynamic.
 */
final class PhpIconCallsTest extends TestCase
{
    #[DataProvider('calls')]
    public function test_reports_calls_that_pass_a_dynamic_icon(string $code, ?string $expression): void
    {
        $this->assertSame($expression === null ? [] : [$expression], $this->dynamicUsages($code));
    }

    /**
     * @return iterable<string, array{string, string|null}>
     */
    public static function calls(): iterable
    {
        yield 'icon' => ['$a->icon($b);', '$b'];
        yield 'nullsafe' => ['$a?->icon($b);', '$b'];
        yield 'static' => ['A::icon($b);', '$b'];
        yield 'method ending in Icon' => ['$a->descriptionIcon($b);', '$b'];
        yield 'setter' => ['$a->setIcon($b);', '$b'];
        yield 'icon in capitals' => ['$a->ICON($b);', '$b'];
        yield 'icon with a capital' => ['$a->Icon($b);', '$b'];
        yield 'snake case' => ['$a->set_icon($b);', '$b'];
        yield 'snake case in capitals' => ['$a->NAVIGATION_ICON($b);', '$b'];
        yield 'word that starts like a getter' => ['$a->getawayIcon($b);', '$b'];
        yield 'word that starts like a getter in capitals' => ['$a->GETAWAY_ICON($b);', '$b'];
        yield 'ending in lower case' => ['$a->navigationicon($b);', '$b'];
        yield 'ending in capitals' => ['$a->setICON($b);', '$b'];
        // PHP ignores the case of method names; a word such as "silicon" is reported too, so that no icon is missed.
        yield 'word ending in icon' => ['$a->silicon($b);', '$b'];
        yield 'positional argument before a named one' => ["\$a->icon('x', size: \$s);", null];
        yield 'only the first argument' => ['$a->icon($b, $c);', '$b'];
        yield 'named argument' => ['$a->icon(size: $c, icon: $b);', '$b'];
        yield 'other named argument' => ['$a->icon(name: $b);', '$b'];
        // Without an argument named "icon", any named one can be the icon.
        yield 'named arguments without icon' => ["\$a->icon(color: 'red', name: \$b);", "color: 'red', name: \$b"];
        yield 'named arguments without icon ending in a known ternary' => ["\$a->icon(name: \$b, size: \$d ? 'sm' : 'lg');", "name: \$b, size: \$d ? 'sm' : 'lg'"];
        yield 'known named arguments without icon' => ["\$a->icon(color: 'red', name: 'x');", "color: 'red', name: 'x'"];
        yield 'spread' => ['$a->icon(...$b);', '...$b'];
        yield 'comment in the argument' => ['$a->icon( /* c */ $b /* d */ );', '$b'];

        yield 'quoted name in braces' => ["\$a->{'icon'}(\$b);", '$b'];
        yield 'nullsafe quoted name in braces' => ['$a?->{"setIcon"}($b);', '$b'];
        yield 'static quoted name in braces' => ["A::{'icon'}(\$b);", '$b'];
        yield 'quoted name with an escape' => ['$a->{"ic\x6fn"}($b);', '$b'];
        yield 'known argument of a quoted name' => ["\$a->{'icon'}('x');", null];

        yield 'name in braces that ends in a quoted part' => ["\$a->{\$b.'Icon'}(\$c);", '$c'];
        yield 'interpolated name in braces' => ['$a->{"{$b}Icon"}($c);', '$c'];
        yield 'name in a heredoc in braces' => ["\$a->{<<<X\n{\$b}Icon\nX}(\$c);", '$c'];
        yield 'quoted name in brackets in braces' => ["\$a->{('icon')}(\$b);", '$b'];
        yield 'quoted names of a ternary in braces' => ["\$a->{\$b ? 'icon' : 'label'}(\$c);", '$c'];
        yield 'quoted names of a match in braces' => ["\$a->{match (\$b) { 1 => 'icon', default => 'label' }}(\$c);", '$c'];
        yield 'quoted name in a closure in braces' => ["\$a->{(function () { return 'icon'; })()}(\$c);", '$c'];
        yield 'interpolated name with an escape' => ['$a->{"{$b}Ic\x6fn"}($c);', '$c'];
        // Only a whole name is a getter or "favicon": "setfavicon" and "widgetIcon" are not.
        yield 'part of a name in braces that is favicon alone' => ["\$a->{\$b.'favicon'}(\$c);", '$c'];
        yield 'part of a name in braces that is a getter alone' => ["\$a->{\$b.'getIcon'}(\$c);", '$c'];
        yield 'quoted favicon in braces' => ["\$a->{'favicon'}(\$b);", null];
        yield 'quoted name in braces inside braces' => ["\$a->{\$b->{'icon'}}(\$c);", null];

        yield 'quoted getter in braces' => ["\$a->{'getIcon'}(\$b);", null];
        yield 'quoted getter in brackets in braces' => ["\$a->{(('getIcon'))}(\$b);", null];
        yield 'quoted favicon in brackets in braces' => ["\$a->{('favicon')}(\$b);", null];
        yield 'getter in a heredoc in braces' => ["\$a->{<<<X\n  getIcon\n  X}(\$b);", null];
        yield 'getter only by the escapes of a nowdoc' => ["\$a->{<<<'X'\n\\x67etIcon\nX}(\$b);", '$b'];
        yield 'getter by the escapes of a heredoc' => ["\$a->{<<<X\n\\x67etIcon\nX}(\$b);", null];
        yield 'no icon method by the escapes of a nowdoc' => ["\$a->{<<<'X'\n\\x69con\nX}(\$b);", null];
        yield 'icon method in an indented heredoc with a variable' => ["\$a->{<<<X\n  {\$c}Icon\n  X}(\$b);", '$b'];
        yield 'getter in a nowdoc in brackets in braces' => ["\$a->{(<<<'X'\ngetIcon\nX)}(\$b);", null];
        yield 'part of a name in brackets in braces that is a getter alone' => ["\$a->{(\$b.'getIcon')}(\$c);", '$c'];
        yield 'part of a name in two brackets in braces that is a getter alone' => ["\$a->{(\$b).('getIcon')}(\$c);", '$c'];
        yield 'part of a name in a heredoc in braces that is a getter alone' => ["\$a->{<<<X\n{\$b}getIcon\nX}(\$c);", '$c'];
        yield 'variable in braces' => ['$a->{$icon}($b);', null];
        yield 'property in braces with brackets in its name' => ["\$a->{'icon'.(\$b)};", null];
        yield 'quoted property' => ["\$a->{'icon'} = (\$b);", null];
        yield 'quoted word in a block' => ["if (\$a) {'icon';} (\$b);", null];
        yield 'getter' => ['$a->getIcon($b);', null];
        yield 'getter in other cases' => ['$a->GetIcon($b); $a->get_icon($b); $a->GET_ICON($b); $a->GETIcon($b); $a->GETModalIcon($b); $a->gET_ICON($b);', null];
        yield 'getter with capitals after get' => ['$a->getSVGIcon($b);', null];
        yield 'getter of another icon' => ['$a->getModalIcon($b);', null];
        yield 'other method' => ['$a->iconColor($b); $a->icons($b); $a->iconic($b);', null];
        // Filament's favicon() takes the address of a file, never the name of an icon.
        yield 'favicon' => ['$a->favicon($b);', null];
        yield 'favourite icon' => ['$a->setFavIcon($b);', '$b'];
        yield 'favicon in another case' => ['$a->FavIcon($b);', '$b'];
        yield 'variable method' => ['$a->$myIcon($b);', null];
        yield 'property' => ['$a->icon; $a->icon = ($b);', null];
        yield 'declaration' => ['function icon($b) {}', null];
        yield 'function' => ['icon($b);', null];
        yield 'no argument' => ['$a->icon();', null];
        // The closure is called later, with icons this file does not show, as in "array_map($a->icon(...), $names)".
        yield 'closure of the method' => ['$a->icon(...);', '...'];
        yield 'comment' => ['// $a->icon($b)', null];
    }

    #[DataProvider('arguments')]
    public function test_knows_whether_an_argument_is_dynamic(string $argument, bool $isDynamic): void
    {
        $this->assertSame($isDynamic ? [$argument] : [], $this->dynamicUsages("\$a->icon({$argument});"));
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function arguments(): iterable
    {
        $known = [
            "'bi-x'", '"home"', "('bi-x')", "<<<X\nbi-x\nX", 'null', 'NULL', '\null', 'true', 'false',
            "\$b ? 'bi-x' : null", "\$b ? 'bi-x' : (\$c ? 'bi-y' : 'bi-z')", "\$b ? \$c ? 'x' : 'y' : 'z'", "\$b ? \$c ? \$d ? 'x' : 'y' : 'z' : 'w'", "'bi-x' ?: 'bi-y'",
            "\$b->c(fn (): ?int => 1) === 'd' ? 'bi-x' : 'bi-y'", "static::isOpen() ? 'bi-x' : 'bi-y'", "\"\$b?\" ? 'x' : 'y'",
            "match (\$b) { 1, 2 => 'bi-x', \$c->d() => null, default => \$e ? 'y' : 'z' }", 'match (true) { default => throw new A($b) }',
            "\$b ? 'bi-x' : throw new A", "<<<'X'\nX",
            "\$b === A::B ? 'x' : 'y'", "match (A::B) { self::C => 'x', default => 'y' }",
        ];
        $dynamic = [
            '$b', '$this->b', 'b()', 'B::c()', 'self::b()', 'B', "'bi-' . \$b", "'bi-x' . 'y'", '"bi-$b"', "\$b ?? 'bi-x'", "\$b ?: 'bi-x'",
            "fn () => 'bi-x'", "static fn () => 'bi-x'", "fn () => \$b ? 'x' : 'y'", "function (): ?string { return 'bi-x'; }", "#[A] fn () => \$b ? 'x' : 'y'",
            "\$b ? \$c : 'bi-x'", "\$b ? \$c ? \$d : 'y' : 'z'", "\$b ? 'bi-x' : \$c", "\$b ? fn (): string => 'x' : 'y'", "\$b ?? fn () => \$c ? 'x' : 'y'",
            "\$b = 'bi-x'", "\$b .= \$c ? 'x' : 'y'", "\$b ??= \$c ? 'x' : 'y'", "yield \$b ? 'x' : 'y'",
            "match (\$b) { 1 => 'bi-x', default => \$c }", "match (\$b) { 1 => fn () => 'x' }", "match (\$b) { 1 => 'x' } . 'y'", "['bi-x'][\$b]",
            'null ?? $b', 'null . $b', 'true && svg($b)', '$b ? null ?? $c : "x"',
        ];

        foreach (['=', '+=', '-=', '*=', '/=', '%=', '**=', '&=', '|=', '^=', '<<=', '>>='] as $operator) {
            $dynamic[] = "\$b {$operator} \$c ? 'x' : 'y'";
        }

        foreach (['throw', 'print', 'yield from', 'include', 'include_once', 'require', 'require_once'] as $keyword) {
            $dynamic[] = "\$b ?? {$keyword} \$c ? 'x' : 'y'";
        }

        // These bind more loosely than a ternary, so the result is a bool.
        foreach (['and', 'or', 'xor'] as $operator) {
            $dynamic[] = "\$b {$operator} \$c ? 'x' : 'y'";
            $known[] = "(\$b {$operator} \$c) ? 'x' : 'y'";
        }

        $dynamic = [...$dynamic, "(\$b ? 'x' : 'y') . \$c", "<<<X\n\$b\nX"];

        // The pipe of PHP 8.5 passes the condition to a call, which can draw an icon with it.
        if (PHP_VERSION_ID >= 80500) {
            $dynamic = [
                ...$dynamic,
                "'bi-'.\$b |> svg(...) ? 'x' : 'y'",
                "\$b |> f(...) ? 'x' : 'y'",
                "(\$b |> svg(...)) ? 'x' : 'y'",
                "match (\$b |> f(...)) { 1 => 'x', default => 'y' }",
                "match (true) { \$b |> f(...) => 'x', default => 'y' }",
            ];
        }

        foreach ($known as $argument) {
            yield $argument => [$argument, false];
        }

        foreach ($dynamic as $argument) {
            yield $argument => [$argument, true];
        }
    }

    #[DataProvider('constants')]
    public function test_reports_every_constant_and_enum_case_as_dynamic(string $code, string $expression): void
    {
        $this->assertSame([$expression], $this->dynamicUsages($code));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function constants(): iterable
    {
        yield 'constant of the same class' => ["class A { const B = 'x'; function c() { \$this->icon(self::B); } }", 'self::B'];
        yield 'constant that a subclass can override' => ["class A { const B = 'x'; function c() { \$this->icon(static::B); } }", 'static::B'];
        yield 'constant of a class in the same file' => ["class A { const B = 'x'; } \$a->icon(A::B);", 'A::B'];
        yield 'constant of a class elsewhere' => ['$a->icon(A::B);', 'A::B'];
        yield 'constant with a relative name' => ["namespace N; class A { const B = 'x'; } \$a->icon(namespace\\A::B);", 'namespace\\A::B'];
        yield 'constant in brackets' => ['$a->icon((A::B));', '(A::B)'];
        yield 'case of an enum in the same file' => ["enum A: string { case B = 'x'; } \$a->icon(A::B);", 'A::B'];
        yield 'imported case of the enum of Filament' => ['use Filament\Support\Icons\Heroicon; $a->icon(Heroicon::Home);', 'Heroicon::Home'];
        yield 'case of the enum of Filament with its full name' => ['$a->icon(\Filament\Support\Icons\Heroicon::Home);', '\Filament\Support\Icons\Heroicon::Home'];
        yield 'result of a ternary' => ["\$a->icon(\$b ? A::B : 'x');", "\$b ? A::B : 'x'"];
        yield 'closure as a condition of a match' => ["\$a->icon(match (1) { 1, fn () => throw new A => \$b, default => 'x' });", "match (1) { 1, fn () => throw new A => \$b, default => 'x' }"];
        yield 'yield with a key as a condition of a match' => ["\$a->icon(match (1) { yield 1 => throw new A => \$b, default => 'x' });", "match (1) { yield 1 => throw new A => \$b, default => 'x' }"];
        yield 'result of a match' => ["\$a->icon(match (\$b) { 1 => A::B, default => 'x' });", "match (\$b) { 1 => A::B, default => 'x' }"];
        yield 'name of a class' => ['$a->icon(A::class);', 'A::class'];
        yield 'static property' => ['$a->icon(A::$b);', 'A::$b'];
    }

    public function test_the_name_in_a_constant_is_exact_next_to_its_dynamic_use(): void
    {
        $this->assertEquals(
            [IconUsage::exact('bi-x', 'app/a.php', 1), IconUsage::dynamic('self::B', 'app/a.php', 1)],
            $this->usages("<?php class A { const B = 'bi-x'; function c() { \$this->icon(self::B); } }"),
        );
    }

    #[RequiresPhp('>= 8.5.0')]
    public function test_a_pipe_outside_the_argument_leaves_it_known(): void
    {
        $this->assertSame([], $this->dynamicUsages("\$c = \$d |> f(...); \$a->icon(\$b ? 'x' : 'y'); \$e = \$f |> g(...);"));
    }

    public function test_sees_calls_whatever_the_locale(): void
    {
        // In a Turkish locale "I" and "i" are not a pair of cases, which a case-blind pattern would follow.
        $previous = setlocale(LC_ALL, '0');

        if (setlocale(LC_ALL, 'tr_TR.UTF-8', 'tr_TR.utf8', 'tr_TR', 'Turkish_Turkey.1254', 'tr-TR') === false) {
            $this->markTestSkipped('The Turkish locale is not installed.');
        }

        try {
            $this->assertSame(['$b', '$c'], $this->dynamicUsages('$a->navigationIcon($b); $a->ICON($c);'));
        } finally {
            setlocale(LC_ALL, $previous === false ? 'C' : $previous);
        }
    }

    #[DataProvider('brokenArguments')]
    public function test_reports_a_broken_argument_as_dynamic(string $code, string $expression): void
    {
        $result = (new PhpStringExtractor(new KnownPrefixes(['bi'])))->extract(new SourceFile('app/a.php', '<?php '.$code));

        $this->assertCount(1, $result->warnings);
        $this->assertSame([$expression], array_values(array_filter(array_map(
            static fn (IconUsage $usage): ?string => $usage->expression,
            $result->usages,
        ), is_string(...))));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function brokenArguments(): iterable
    {
        // A file with a syntax error can cut an argument short or mix it with other code in more ways than can be
        // told apart, so none of its arguments is known.
        yield 'ternary' => ["\$a->icon(\$b ? 'x' : 'y'); \$c = ;", "\$b ? 'x' : 'y'"];
        yield 'bracket left open' => ["\$a->icon(\$c[\$b ? 'x' : 'y');", "\$c[\$b ? 'x' : 'y'"];
        yield 'statement ended in the argument' => ["\$a->icon(\$c; return \$b ? 'x' : 'y');", "\$c; return \$b ? 'x' : 'y'"];
        yield 'statement ended in brackets in the argument' => ["\$a->icon((\$c; \$b ? 'x' : 'y'));", "(\$c; \$b ? 'x' : 'y')"];
        yield 'closing bracket never opened in the argument' => ["\$a->icon(\$c ] ? 'x' : 'y');", "\$c ] ? 'x' : 'y'"];
        yield 'statement ended in a match in the argument' => ["\$a->icon(match (\$b) { 1 => \$c; \$d ? 'x' : 'y' });", "match (\$b) { 1 => \$c; \$d ? 'x' : 'y' }"];
        yield 'closing bracket after the argument' => ["\$a->icon(f \$b ? 'x' : 'y'));", "f \$b ? 'x' : 'y'"];
        yield 'missing operator in the argument' => ["\$a->icon(\$c \$b ? 'x' : 'y');", "\$c \$b ? 'x' : 'y'"];
        yield 'statement ended by a closing tag in the argument' => ["\$a->icon(\$c ?><?php \$b ? 'x' : 'y');", "\$c ?><?php \$b ? 'x' : 'y'"];
    }

    #[DataProvider('importedLiterals')]
    public function test_a_constant_imported_as_null_true_or_false_is_dynamic(string $code, ?string $expression): void
    {
        $this->assertSame($expression === null ? [] : [$expression], $this->dynamicUsages($code));
    }

    /**
     * @return iterable<string, array{string, string|null}>
     */
    public static function importedLiterals(): iterable
    {
        yield 'alias' => ['namespace A; use const V\ICON as null; $a->icon(null);', 'null'];
        yield 'alias in capitals' => ['namespace A; use const V\ICON as NULL; $a->icon(NULL);', 'NULL'];
        yield 'own name' => ['namespace A; use const V\null; $a->icon(null);', 'null'];
        yield 'second of a list' => ['namespace A; use const V\B, V\ICON as true; $a->icon(true);', 'true'];
        yield 'group of constants' => ['namespace A; use const V\{B, ICON as false}; $a->icon(false);', 'false'];
        yield 'constant in a mixed group' => ['namespace A; use V\{B, const ICON as null}; $a->icon(null);', 'null'];
        yield 'import ended by a closing tag' => ['namespace A; use const V\ICON as null ?><?php $a->icon(null);', 'null'];
        yield 'literal after an import ended by a closing tag' => ['namespace A; use const V\ICON ?><?php $a->icon(null);', null];
        yield 'result of a ternary' => ["namespace A; use const V\\ICON as null; \$a->icon(\$b ? 'x' : null);", "\$b ? 'x' : null"];

        yield 'alias in a group' => ['namespace A; use const V\{null as B, C as true}; $a->icon(null); $a->icon(true);', 'true'];
        yield 'name replaced by an alias' => ['namespace A; use const V\null as B; $a->icon(null);', null];
        yield 'name replaced by an alias in a mixed group' => ['namespace A; use V\{const null as B, C}; $a->icon(null);', null];
        yield 'function in a mixed group' => ['namespace A; use V\{function f as null}; $a->icon(null);', null];
        yield 'constant after a function in a mixed group' => ['namespace A; use V\{function f as null, const C as true}; $a->icon(null); $a->icon(true);', 'true'];
        yield 'constant right after an import of a function in a group' => ['namespace A; use V\{function f as true}; use const V\ICON as null; $a->icon(null);', 'null'];
        yield 'namespace of a group' => ['namespace A; use const V\null\{B}; $a->icon(null);', null];
        yield 'full name' => ['namespace A; use const V\ICON as null; $a->icon(\null);', null];
        yield 'other literal' => ['namespace A; use const V\ICON as null; $a->icon(true);', null];
        yield 'other constant' => ['namespace A; use const V\ICON; $a->icon(null);', null];
        yield 'trait before a constant' => ['class A { use T { b as c; } const D = null; function e() { $this->icon(null); } }', null];
        yield 'variables of a closure' => ['$f = function () use ($b) { return null; }; $a->icon(null);', null];
    }

    public function test_names_inside_a_dynamic_argument_are_also_exact(): void
    {
        $this->assertEquals([
            IconUsage::dynamic("fn (\$state) => \$state\n    ? 'bi-check'\n    : 'bi-x'", 'app/a.php', 2),
            IconUsage::exact('bi-check', 'app/a.php', 3),
            IconUsage::exact('bi-x', 'app/a.php', 4),
        ], $this->usages("<?php \$a\n->icon(fn (\$state) => \$state\n    ? 'bi-check'\n    : 'bi-x');"));
    }

    public function test_fragment_inside_a_dynamic_argument_is_not_reported_again(): void
    {
        $this->assertEquals(
            [IconUsage::dynamic("'bi-'.\$b", 'app/a.php', 1)],
            $this->usages("<?php \$a->icon('bi-'.\$b);"),
        );
    }

    public function test_fragment_as_a_known_argument_is_reported(): void
    {
        $this->assertEquals([IconUsage::dynamic("'bi-'", 'app/a.php', 1)], $this->usages("<?php \$a->icon('bi-');"));
    }

    public function test_fragment_in_a_condition_of_a_known_argument_is_not_reported(): void
    {
        $this->assertEquals(
            [IconUsage::exact('bi-x', 'app/a.php', 1), IconUsage::exact('bi-y', 'app/a.php', 1)],
            $this->usages("<?php \$a->icon('bi-'.\$b === \$c || \"bi-\$d\" ? 'bi-x' : 'bi-y');"),
        );
    }

    public function test_whole_fragment_in_a_condition_is_not_reported(): void
    {
        $this->assertSame([], $this->dynamicUsages("\$a->icon(\$b === 'bi-' ? 'bi-x' : 'bi-y');"));
    }

    public function test_fragment_inside_brackets_of_a_known_argument_is_reported(): void
    {
        // A condition of a match arm stands in its braces, like a call. Reporting it is the safe side.
        $this->assertSame(["'bi-'"], $this->dynamicUsages("\$a->icon(match (\$b) { 'bi-' => 'bi-x', default => null });"));
    }

    public function test_shortens_a_long_expression(): void
    {
        $expression = $this->dynamicUsages('$a->icon(fn () => '.str_repeat('$b->c() + ', 100).'1);')[0];

        $this->assertSame(203, strlen($expression));
        $this->assertStringStartsWith('fn () => $b->c() + ', $expression);
        $this->assertStringEndsWith('...', $expression);
    }

    public function test_shortens_an_expression_between_two_characters(): void
    {
        // "é" takes the bytes 199 and 200, so a cut after 200 bytes would split it.
        $expression = $this->dynamicUsages('$a->icon($b.\''.str_repeat('x', 195).'é\');')[0];

        $this->assertSame('$b.\''.str_repeat('x', 195).'...', $expression);
    }

    #[DataProvider('fragmentsLeavingTheCondition')]
    public function test_fragment_that_can_leave_the_condition_is_reported(string $argument): void
    {
        $this->assertContains("'bi-'.\$b", $this->dynamicUsages("\$a->icon({$argument});"));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function fragmentsLeavingTheCondition(): iterable
    {
        yield 'assignment' => ["(\$i = 'bi-'.\$b) ? 'x' : 'y'"];
        yield 'call' => ["svg('bi-'.\$b) ? 'x' : 'y'"];
        yield 'closure' => ["(fn () => 'bi-'.\$b)() ? 'x' : 'y'"];
        yield 'argument before the icon' => ["size: 'bi-'.\$b, icon: 'x'"];
    }

    public function test_fragment_as_a_result_of_a_known_argument_is_reported(): void
    {
        $this->assertEquals(
            [IconUsage::dynamic("'bi-'", 'app/a.php', 1), IconUsage::dynamic("<<<X\nbi-\nX", 'app/a.php', 1)],
            $this->usages("<?php \$a->icon(\$b ? 'bi-' : <<<X\nbi-\nX);"),
        );
    }

    public function test_reports_a_dynamic_call_inside_another_one(): void
    {
        $this->assertEquals(
            [IconUsage::dynamic('fn () => $b->icon($c)', 'app/a.php', 1), IconUsage::dynamic('$c', 'app/a.php', 1)],
            $this->usages('<?php $a->icon(fn () => $b->icon($c));'),
        );
    }

    /**
     * @return list<IconUsage>
     */
    private function usages(string $contents): array
    {
        $result = (new PhpStringExtractor(new KnownPrefixes(['heroicon', 'bi'])))->extract(new SourceFile('app/a.php', $contents));

        $this->assertSame([], $result->warnings);

        return $result->usages;
    }

    /**
     * @return list<string> Their expressions.
     */
    private function dynamicUsages(string $code): array
    {
        return array_values(array_filter(array_map(
            static fn (IconUsage $usage): ?string => $usage->expression,
            $this->usages('<?php '.$code),
        ), is_string(...)));
    }
}
