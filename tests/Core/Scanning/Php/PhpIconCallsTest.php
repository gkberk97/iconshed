<?php

declare(strict_types=1);

namespace Iconshed\Tests\Core\Scanning\Php;

use Iconshed\Core\Scanning\IconUsage;
use Iconshed\Core\Scanning\KnownPrefixes;
use Iconshed\Core\Scanning\Php\IconCalls;
use Iconshed\Core\Scanning\Php\PhpStringExtractor;
use Iconshed\Core\Scanning\Php\PhpTokens;
use Iconshed\Core\Scanning\Php\StringTexts;
use Iconshed\Core\Scanning\SourceFile;
use PhpToken;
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
        ];
        $dynamic = [
            '$b', '$this->b', 'b()', 'B::c()', 'self::b()', 'B', "'bi-' . \$b", "'bi-x' . 'y'", '"bi-$b"', "\$b ?? 'bi-x'", "\$b ?: 'bi-x'",
            "fn () => 'bi-x'", "static fn () => 'bi-x'", "fn () => \$b ? 'x' : 'y'", "function (): ?string { return 'bi-x'; }", "#[A] fn () => \$b ? 'x' : 'y'",
            "\$b ? \$c : 'bi-x'", "\$b ? \$c ? \$d : 'y' : 'z'", "\$b ? 'bi-x' : \$c", "\$b ? fn (): string => 'x' : 'y'", "\$b ?? fn () => \$c ? 'x' : 'y'",
            "\$b = 'bi-x'", "\$b .= \$c ? 'x' : 'y'", "\$b ??= \$c ? 'x' : 'y'", "yield \$b ? 'x' : 'y'",
            "match (\$b) { 1 => 'bi-x', default => \$c }", "match (\$b) { 1 => fn () => 'x' }", "match (\$b) { 1 => 'x' } . 'y'", "['bi-x'][\$b]",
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
    public function test_knows_constants_of_the_same_file(string $code, ?string $expression): void
    {
        $this->assertSame($expression === null ? [] : [$expression], $this->dynamicUsages($code));
    }

    #[RequiresPhp('>= 8.5.0')]
    public function test_a_pipe_outside_the_argument_leaves_it_known(): void
    {
        $this->assertSame([], $this->dynamicUsages("\$c = \$d |> f(...); \$a->icon(\$b ? 'x' : 'y'); \$e = \$f |> g(...);"));
    }

    public function test_sees_calls_and_constants_whatever_the_locale(): void
    {
        // In a Turkish locale "I" and "i" are not a pair of cases, which a case-blind pattern would follow.
        $previous = setlocale(LC_ALL, '0');

        if (setlocale(LC_ALL, 'tr_TR.UTF-8', 'tr_TR.utf8', 'tr_TR', 'Turkish_Turkey.1254', 'tr-TR') === false) {
            $this->markTestSkipped('The Turkish locale is not installed.');
        }

        try {
            $this->assertSame(['$b', '$c'], $this->dynamicUsages('$a->navigationIcon($b); $a->ICON($c);'));
            $this->assertSame([], $this->dynamicUsages("class I { const ICON = 'x'; } \$a->icon(I::ICON);"));
        } finally {
            setlocale(LC_ALL, $previous === false ? 'C' : $previous);
        }
    }

    /**
     * The extractor reports every argument of a broken file as dynamic, but the blocks around a class stay sound
     * on broken code, so that the rule can be relaxed safely.
     */
    #[DataProvider('constantsOfBrokenCode')]
    public function test_knows_constants_of_broken_code_only_outside_blocks(string $code, bool $isKnown): void
    {
        $tokens = new PhpTokens(PhpToken::tokenize('<?php '.$code), '<?php '.$code);
        $calls = new IconCalls($tokens, new StringTexts($tokens), false);
        $argument = null;

        for ($index = 0; $argument === null && $index < $tokens->count; $index++) {
            $argument = $calls->argumentAt($index);
        }

        $this->assertNotNull($argument);
        $this->assertSame($isKnown, $argument[2] !== null);
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function constantsOfBrokenCode(): iterable
    {
        yield 'block left open' => ["if (\$b) { class I { const F = 'x'; } \$a->icon(I::F);", false];
        yield 'end keyword without its block' => ["f(); endif; class I { const F = 'x'; } \$a->icon(I::F);", true];
        yield 'self in a class left open' => ["class A { const X = 'x'; function f() { \$a->icon(self::X);", false];
        yield 'import cut short by the next one' => ['use Filament\\Support\\Icons\\Heroicon use A\\B; $a->icon(Heroicon::Home);', false];
        yield 'block after an end keyword without its block' => ["f(); endif; if (\$b): class I { const F = 'x'; } endif; \$a->icon(I::F);", false];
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
        yield 'constant of a class' => ["class I { const F = 'x'; } \$a->icon(I::F); \$c = ;", 'I::F'];
        yield 'bracket left open' => ["\$a->icon(\$c[\$b ? 'x' : 'y');", "\$c[\$b ? 'x' : 'y'"];
        yield 'statement ended in the argument' => ["\$a->icon(\$c; return \$b ? 'x' : 'y');", "\$c; return \$b ? 'x' : 'y'"];
        yield 'statement ended in brackets in the argument' => ["\$a->icon((\$c; \$b ? 'x' : 'y'));", "(\$c; \$b ? 'x' : 'y')"];
        yield 'closing bracket never opened in the argument' => ["\$a->icon(\$c ] ? 'x' : 'y');", "\$c ] ? 'x' : 'y'"];
        yield 'statement ended in a match in the argument' => ["\$a->icon(match (\$b) { 1 => \$c; \$d ? 'x' : 'y' });", "match (\$b) { 1 => \$c; \$d ? 'x' : 'y' }"];
        yield 'closing bracket after the argument' => ["\$a->icon(f \$b ? 'x' : 'y'));", "f \$b ? 'x' : 'y'"];
        yield 'missing operator in the argument' => ["\$a->icon(\$c \$b ? 'x' : 'y');", "\$c \$b ? 'x' : 'y'"];
        yield 'statement ended by a closing tag in the argument' => ["\$a->icon(\$c ?><?php \$b ? 'x' : 'y');", "\$c ?><?php \$b ? 'x' : 'y'"];
    }

    /**
     * @return iterable<string, array{string, string|null}>
     */
    public static function constants(): iterable
    {
        yield 'self' => ["class A { const B = 'x'; function c() { \$this->icon(self::B); } }", null];
        yield 'self in any case' => ["class A { const B = 'x'; function c() { \$this->icon(SELF::B); } }", null];
        yield 'class name' => ["\$a->icon(A::B); final class A { private const B = 'x'; }", null];
        // Before PHP 8.5 a closure cannot be the value of a constant.
        if (PHP_VERSION_ID >= 80500) {
            yield 'constant named like a declaration keyword with a closure' => [
                "class A { const B = 'x'; const TRAIT = static function (\$t) { return \$t->icon(self::B); }; }",
                null,
            ];
        }
        // Before PHP 8.3 this is a syntax error.
        if (PHP_VERSION_ID >= 80300) {
            yield 'constant with a type' => ["class A { const string B = 'x'; function c() { \$this->icon(self::B); } }", null];
        }

        yield 'second in a list' => ["\$a->icon(A::C); interface A { const B = [1, 2], C = 'x'; }", null];
        yield 'constant named like a keyword' => ["\$a->icon(A::DEFAULT); trait A { const DEFAULT = 'x'; }", null];
        yield 'enum case' => ["\$a->icon(A::B); enum A: string { case B = 'x'; }", null];
        yield 'anonymous class' => ["new class { const B = 'x'; function c() { \$this->icon(self::B); } };", null];
        yield 'class in a namespace block' => ["namespace N { class A { const B = 'x'; } \$a->icon(A::B); }", null];
        yield 'two classes' => ["class A { const B = 'x'; } class C { const B = D; function c() { \$this->icon(A::B); } }", null];

        yield 'constant named like a declaration keyword' => ["class A { const INTERFACE = 'x'; const Z = 'y'; function c() { \$this->icon(self::Z); \$this->icon(self::INTERFACE); } }", null];
        yield 'method named like a declaration keyword' => ["abstract class A { const Z = 'y'; abstract function trait(); function c() { \$this->icon(self::Z); } }", null];
        yield 'method with a body named like a declaration keyword' => ["class A { const B = 'x'; function interface() { return \$this->icon(self::B); } }", null];
        yield 'method returning a reference named like a declaration keyword' => ["class A { const B = 'x'; function &trait() { return \$this->icon(self::B); } }", null];
        // Two declarations in blocks can both be skipped, as two "if (! class_exists(...))" are.
        yield 'class declared in two branches' => ["if (\$b) { class A { const B = 'x'; } } else { class A { const B = 'y'; } } \$a->icon(A::B);", 'A::B'];
        yield 'class declared in two guarded blocks' => ["if (! class_exists('I')) { class I { const F = 'x'; } } if (! class_exists('I')) { class I { const F = 'y'; } } \$a->icon(I::F);", 'I::F'];
        yield 'class declared in two branches with another value' => ["if (\$b) { class A { const B = 'x'; } } else { class A { const B = C; } } \$a->icon(A::B);", 'A::B'];
        yield 'inner class in the header of another' => [
            "new class(new class { const B = 'x'; function f() { \$this->icon(self::B); } }) { const B = D; function g() { \$this->icon(self::B); } };",
            'self::B',
        ];
        yield 'closures in brackets' => ["\$x = [f(function () use (\$a) {}), f(function () use (\$a) {})]; \$a->icon(A::B); class A { const B = 'x'; }", null];
        yield 'class declared once inside a condition' => ["if (! class_exists('I')) { class I { const F = 'x'; } } \$a->icon(I::F);", 'I::F'];
        yield 'class declared inside a function' => ["function f() { class I { const F = 'x'; } } \$a->icon(I::F);", 'I::F'];
        yield 'class declared outside and in a block with another value' => ["class A { const B = 'x'; } if (\$b) { class A { const B = C; } } \$a->icon(A::B);", 'A::B'];
        yield 'class declared outside before a block' => ["class A { const B = 'x'; } if (\$b) { class A { const B = 'y'; } } \$a->icon(A::B);", null];
        yield 'class declared inside a condition and outside' => ["if (\$b) { class I { const F = 'x'; } } class I { const F = 'x'; } \$a->icon(I::F);", null];
        yield 'class in a named namespace block' => ["namespace A { class I { const F = 'x'; } \$a->icon(I::F); }", null];
        yield 'class in a qualified namespace block' => ["namespace A\\B { class I { const F = 'x'; } \$a->icon(I::F); }", null];
        yield 'class declared after a closed block' => ["if (\$b) { f(); } class I { const F = 'x'; } \$a->icon(I::F);", null];
        yield 'class declared inside an if of the other syntax' => ["if (! class_exists('I')): class I { const F = 'x'; } endif; \$a->icon(I::F);", 'I::F'];
        yield 'class declared inside an else of the other syntax' => ["if (\$b): f(); else: class I { const F = 'x'; } endif; \$a->icon(I::F);", 'I::F'];
        yield 'class declared inside loops of the other syntax' => ["while (\$b): foreach (\$c as \$d): for (;;): class I { const F = 'x'; } endfor; endforeach; endwhile; \$a->icon(I::F);", 'I::F'];
        yield 'class declared inside a switch of the other syntax' => ["switch (\$b): case 1: class I { const F = 'x'; } endswitch; \$a->icon(I::F);", 'I::F'];
        yield 'class declared inside a declare of the other syntax' => ["declare(ticks=1): class I { const F = 'x'; } enddeclare; \$a->icon(I::F);", 'I::F'];
        yield 'class declared after an if of the other syntax' => ["if (\$b): f(); endif; class I { const F = 'x'; } \$a->icon(I::F);", null];
        yield 'class declared after a ternary in a condition' => ["if (\$b ? 1 : 2) { f(); } while (\$b) f(); class I { const F = 'x'; } \$a->icon(I::F);", null];
        yield 'class declared inside a function with a return type' => ["function f(): int { class I { const F = 'x'; } } \$a->icon(I::F);", 'I::F'];
        yield 'end keyword as a method name' => ["if (! class_exists('I')): class H { function endif() {} } class I { const F = 'x'; } endif; \$a->icon(I::F);", 'I::F'];
        yield 'end keyword as a constant name' => ["if (! class_exists('I')): class H { const ENDIF = 1; } class I { const F = 'x'; } endif; \$a->icon(I::F);", 'I::F'];
        yield 'end keyword as an enum case' => ["if (! class_exists('I')): enum H { case EndWhile; } class I { const F = 'x'; } endif; \$a->icon(I::F);", 'I::F'];
        yield 'end keyword as an argument name' => ["if (! class_exists('I')): f(endif: 1); class I { const F = 'x'; } endif; \$a->icon(I::F);", 'I::F'];
        yield 'end keyword after an object operator' => ["if (! class_exists('I')): \$c->endif; class I { const F = 'x'; } endif; \$a->icon(I::F);", 'I::F'];
        yield 'opening keyword as a method name' => ["\$e = \$c ? A::if(\$d) : 'y'; class I { const F = 'x'; } \$a->icon(I::F);", null];
        yield 'opening keyword as a declared method' => ["class H { function if(): int { return 1; } } class I { const F = 'x'; } \$a->icon(I::F);", null];
        yield 'end keyword as a trait alias' => ["if (! class_exists('I')): class H { use T { foo as endif; } } class I { const F = 'x'; } endif; \$a->icon(I::F);", 'I::F'];
        yield 'end keyword as a trait alias with a modifier' => ["if (! class_exists('I')): class H { use T { foo as protected endif; } } class I { const F = 'x'; } endif; \$a->icon(I::F);", 'I::F'];
        yield 'end keyword as a class constant' => ["if (! class_exists('I')): echo H::ENDIF; class I { const F = 'x'; } endif; \$a->icon(I::F);", 'I::F'];
        yield 'end keyword after a block in braces' => ["if (\$b): if (\$c) { f(); } endif; class I { const F = 'x'; } \$a->icon(I::F);", null];
        yield 'end keyword after an empty else' => ["if (\$b): f(); else: endif; class I { const F = 'x'; } \$a->icon(I::F);", null];
        // A closing tag takes the line end after it, so no text stands between it and the next tag.
        yield 'end keyword right after a closing tag' => ["if (\$b): ?>\n<?php endif; class I { const F = 'x'; } \$a->icon(I::F);", null];
        yield 'end keyword after a short echo tag' => ["if (\$b): ?><?= 1 ?><?php endif; class I { const F = 'x'; } \$a->icon(I::F);", null];
        yield 'end keyword as a trait alias after a closing tag' => ["if (! class_exists('I')): class H { use T { a as b ?><?php endif as c ?><?php } } class I { const F = 'x'; } endif; \$a->icon(I::F);", 'I::F'];
        yield 'end keyword after inline text' => ["if (\$b): ?> x <?php endif; class I { const F = 'x'; } \$a->icon(I::F);", null];
        yield 'opening keyword as a method declared by reference' => ["class H { function &if(): int { return 1; } } class I { const F = 'x'; } \$a->icon(I::F);", null];
        yield 'end keyword before a closing tag' => ["if (\$b): f(); endif ?> <?php class I { const F = 'x'; } \$a->icon(I::F);", null];
        foreach (['return;', '{ return; }', 'exit;', 'die();', '{ throw new E; }', 'goto end;'] as $exit) {
            yield "class after a guard with {$exit}" => ["if (class_exists('I')) {$exit} class I { const F = 'x'; } \$a->icon(I::F); end:", 'I::F'];
        }

        // Each of these names the keyword "function" without the body of one after it.
        yield 'class after a guard behind a constant named like a declaration' => ["switch (\$b) { case A::FUNCTION: if (class_exists('I')) { return; } } class I { const F = 'x'; } \$a->icon(I::F);", 'I::F'];
        yield 'class after a guard behind an argument named like a declaration' => ["if (f(function: 1)) { return; } class I { const F = 'x'; } \$a->icon(I::F);", 'I::F'];
        yield 'class after a guard in an argument named like a declaration' => ["f(function: class_exists('I') && exit(), b: function () {}); class I { const F = 'x'; } \$a->icon(I::F);", 'I::F'];
        yield 'class after a guard with another relative name' => ["if (class_exists('I')) { namespace\\die(); } class I { const F = 'x'; } \$a->icon(I::F);", 'I::F'];
        yield 'class after a guard behind a function import' => ["use function A\\b; if (class_exists('I')) { return; } class I { const F = 'x'; } \$a->icon(I::F);", 'I::F'];
        yield 'class after a guard behind a function import ended by a closing tag' => ["use function A\\b ?><?php if (class_exists('I')) { return; } class I { const F = 'x'; } \$a->icon(I::F);", 'I::F'];
        // PHP 8.4 accepts exit as the name of a function.
        yield 'class after a guard with a full name' => ["if (class_exists('I')) { \\exit(); } class I { const F = 'x'; } \$a->icon(I::F);", 'I::F'];
        yield 'class after a guard with a full name in capitals' => ["if (class_exists('I')) { \\DIE(); } class I { const F = 'x'; } \$a->icon(I::F);", 'I::F'];
        yield 'class after a guard with a relative name' => ["if (class_exists('I')) { namespace\\exit(); } class I { const F = 'x'; } \$a->icon(I::F);", 'I::F'];
        yield 'class after members named like an exit' => ["class A { const RETURN = 1; function exit() {} } enum E { case Goto; } class I { const F = 'x'; } \$a->icon(I::F);", null];
        // One usage too many: the end of an arrow function is not looked for.
        yield 'class after an arrow function that throws' => ["\$c = fn () => throw new E; class I { const F = 'x'; } \$a->icon(I::F);", 'I::F'];
        yield 'class after a guard of the other syntax' => ["if (class_exists('I')): return; endif; class I { const F = 'x'; } \$a->icon(I::F);", 'I::F'];
        yield 'class after a guard in a namespace block' => ["namespace A { if (class_exists('A\\I')) { return; } class I { const F = 'x'; } \$a->icon(I::F); }", 'I::F'];
        yield 'class after a guard that calls a method named like a declaration' => ["if (A::function()) { return; } class I { const F = 'x'; } \$a->icon(I::F);", 'I::F'];
        yield 'self after a guard' => ["if (class_exists('I')) { return; } class I { const F = 'x'; function c() { \$this->icon(self::F); } }", null];
        yield 'class before a return' => ["class I { const F = 'x'; } \$a->icon(I::F); return;", null];
        yield 'class before and after a guard' => ["class I { const F = 'x'; } if (\$b) { return; } class I { const F = 'x'; } \$a->icon(I::F);", null];
        yield 'class after a function with a return' => ["function f(): int { if (1) { return 1; } } class I { const F = 'x'; } \$a->icon(I::F);", null];
        yield 'class after a method with a return' => ["class A { function f() { return 1; } } class I { const F = 'x'; } \$a->icon(I::F);", null];
        yield 'class after a closure with a return' => ["\$c = function () use (\$b) { return 1; }; class I { const F = 'x'; } \$a->icon(I::F);", null];
        yield 'class after a method named like an exit' => ["A::return(); A::exit(); class I { const F = 'x'; } \$a->icon(I::F);", null];
        yield 'class in the global namespace block' => ["namespace { class I { const F = 'x'; } \$a->icon(I::F); }", null];
        yield 'self outside a class' => ['$a->icon(self::B);', 'self::B'];
        yield 'self in an inner class' => ["class A { const B = 'x'; function c() { new class { const B = D; function e() { \$this->icon(self::B); } }; } }", 'self::B'];
        yield 'self of another class' => ["class A { const B = 'x'; } class C { const B = D; function c() { \$this->icon(self::B); } }", 'self::B'];
        yield 'self around an anonymous class' => ["class A { const B = D; function c() { new class { const B = 'x'; }; \$this->icon(self::B); } }", 'self::B'];
        yield 'static can be overridden' => ["class A { const B = 'x'; function c() { \$this->icon(static::B); } }", 'static::B'];
        yield 'other value' => ["class A { const B = 'x'.C; function c() { \$this->icon(self::B); } }", 'self::B'];
        yield 'not in the class' => ['class A extends Z { function c() { $this->icon(self::B); } }', 'self::B'];
        yield 'other class' => ['$a->icon(A::B);', 'A::B'];
        yield 'case of a switch' => ["class A { function c() { switch (1) { case 1: \$b = 'x'; } \$this->icon(self::b); } }", 'self::b'];
        yield 'unit enum case' => ['$a->icon(A::B); enum A { case B; }', 'A::B'];
        yield 'class constant' => ['class A { function c() { $this->icon(self::class); } }', 'self::class'];
        yield 'static property' => ["class A { const B = 'x'; static \$B; function c() { \$this->icon(self::\$B); } }", 'self::$B'];
        yield 'imported class with the same name' => ["use M\A; namespace\A::b(); \$a->icon(A::B); class A { const B = 'x'; }", 'A::B'];
        yield 'class in another namespace' => ["namespace M { class A { const B = 'x'; } } namespace N { \$a->icon(A::B); }", 'A::B'];
        yield 'argument named class' => ["class A { const B = 'x'; function c() { d(class: 1); if (1) { \$this->icon(self::B); } } }", null];
        yield 'class name before a block' => ["class A { const B = 'x'; function c() { if (D::class) { \$this->icon(self::B); } } }", null];
        yield 'trait used by a class' => ["trait A { const B = 'x'; } class C { use A; function c() { \$this->icon(A::B); } }", null];
        yield 'method named namespace' => ["namespace App; class A { const B = 'x'; function namespace() {} } \$a->icon(A::B);", null];
        yield 'constant named namespace' => ["namespace App; class A { const B = 'x'; const NAMESPACE = 'y'; } \$a->icon(A::B);", null];
        yield 'enum case named namespace' => ["namespace App; enum A { const B = 'x'; case Namespace; } \$a->icon(A::B);", null];
        yield 'trait method renamed to namespace' => ["namespace App; class A { use T { c as namespace; } const B = 'x'; } \$a->icon(A::B);", null];
        yield 'members named namespace in use' => ["namespace App; class A { const B = 'x'; } A::namespace(); f(A::NAMESPACE); \$c = A::NAMESPACE; f(namespace: 1); \$a->icon(A::B);", null];
        yield 'method named namespace in a file with two namespaces' => ["namespace M; class A { const B = 'x'; function namespace() {} } namespace N; \$a->icon(A::B);", 'A::B'];
        yield 'method named namespace before a namespace block without a name' => ["namespace M { class A { const B = 'x'; function namespace() {} } } namespace { \$a->icon(A::B); }", 'A::B'];
        // PHP 8 takes most reserved words as the name of a namespace.
        yield 'two namespaces, the first a reserved word' => ["namespace List; class A { const B = 'x'; } namespace N; \$a->icon(A::B);", 'A::B'];
        yield 'two namespaces, the second a reserved word' => ["namespace M { class A { const B = 'x'; } } namespace Default { \$a->icon(A::B); }", 'A::B'];
        yield 'two namespaces, both reserved words' => ["namespace Print; class A { const B = 'x'; } namespace Fn; \$a->icon(A::B);", 'A::B'];
        yield 'two namespaces with qualified names' => ["namespace M\\X; class A { const B = 'x'; } namespace N\\Y; \$a->icon(A::B);", 'A::B'];
        yield 'global class next to one in a namespace that is a reserved word' => ["namespace List; class A { const B = 'x'; } \$a->icon(\\A::B);", '\\A::B'];
        yield 'class in a namespace that is a reserved word' => ["namespace List; class A { const B = 'x'; } \$a->icon(A::B);", null];
        yield 'class in a namespace block that is a reserved word' => ["namespace List { class A { const B = 'x'; } \$a->icon(\\List\\A::B); }", null];
        yield 'two namespaces, the first in other letters' => ["namespace Ünï; class A { const B = 'x'; } namespace _n; \$a->icon(A::B);", 'A::B'];
        yield 'two namespaces, the first ended by a closing tag' => ["namespace List ?><?php class A { const B = 'x'; } ?>text<?php namespace N; \$a->icon(A::B);", 'A::B'];
        yield 'second namespace after a statement' => ["namespace M; class A { const B = 'x'; } c(); namespace N; \$a->icon(A::B);", 'A::B'];
        yield 'second namespace right after a closing tag' => ["namespace M; class A { const B = 'x'; } ?><?php namespace N; \$a->icon(A::B);", 'A::B'];
        yield 'second namespace after a label' => ["namespace M; class A { const B = 'x'; } c: namespace N; \$a->icon(A::B);", 'A::B'];
        yield 'guard in a namespace block named function' => ["namespace Function { if (class_exists('Function\\A')) { return; } class A { const B = 'x'; } \$a->icon(A::B); }", 'A::B'];
        yield 'guard in a namespace block named class' => ["namespace Class { if (class_exists('Class\\A')) { return; } class A { const B = 'x'; } \$a->icon(A::B); }", 'A::B'];
        yield 'guard in a namespace block named trait' => ["namespace Trait { if (class_exists('Trait\\A')) { return; } class A { const B = 'x'; } \$a->icon(A::B); }", 'A::B'];
        yield 'class in a namespace block named namespace' => ["namespace Namespace { class A { const B = 'x'; } \$a->icon(A::B); }", null];
        yield 'class in a namespace named use' => ["namespace Use; use M\\C; class A { const B = 'x'; } \$a->icon(A::B);", null];
        yield 'class in a namespace named return' => ["namespace Return; class A { const B = 'x'; } \$a->icon(A::B);", null];
        yield 'constant named namespace before as' => ["namespace App; class A { const B = 'x'; } foreach (D::NAMESPACE as \$c) {} \$a->icon(A::B);", null];
        yield 'constant named namespace before an operator' => ["namespace App; class A { const B = 'x'; } \$c = D::NAMESPACE instanceof E; \$a->icon(A::B);", null];
        yield 'trait method named namespace with an alias' => ["namespace App; class A { use T { c as d; namespace as e; } const B = 'x'; } \$a->icon(A::B);", null];
        yield 'constant named namespace does not name one' => ["class A { const B = 'x'; } foreach (D::NAMESPACE as \$c) {} \$a->icon(\\as\\A::B);", '\\as\\A::B'];
        yield 'global name in the global namespace block' => ["namespace { class A { const B = 'x'; } \$a->icon(\\A::B); }", null];
        yield 'class in a block in the global namespace block' => ["namespace { { class A { const B = 'x'; } } \$a->icon(A::B); }", 'A::B'];
        yield 'class in a block after a constant named namespace' => ["if (D::NAMESPACE) { class A { const B = 'x'; } } \$a->icon(A::B);", 'A::B'];
        yield 'alias of a function in a list' => ["namespace N; use function M\\c, N\\A as D; class A { const B = 'x'; } \$a->icon(D::B);", 'D::B'];
        yield 'alias of a constant in a list' => ["namespace N; use const M\\C, N\\A as D; class A { const B = 'x'; } \$a->icon(D::B);", 'D::B'];
        yield 'alias of a function' => ["namespace N; use function N\\A as D; class A { const B = 'x'; } \$a->icon(D::B);", 'D::B'];
        yield 'alias of a function in a group' => ["namespace N; use N\\{function A as D}; class A { const B = 'x'; } \$a->icon(D::B);", 'D::B'];
        yield 'alias of a class next to a function in a group' => ["namespace N; use N\\{A as D, function c}; class A { const B = 'x'; } \$a->icon(D::B);", null];
        yield 'constant with a nowdoc' => ["class A { const B = <<<'X'\nx\nX; } \$a->icon(A::B);", null];
        yield 'constant with a heredoc after another one' => ["class A { const C = 1, B = <<<X\n  x\n  X; } \$a->icon(A::B);", null];
        yield 'constant with an empty heredoc' => ["class A { const B = <<<X\nX; } \$a->icon(A::B);", null];
        yield 'enum case with a nowdoc' => ["enum A: string { case B = <<<'X'\nx\nX; const D = self::B; } \$a->icon(A::B);", null];
        yield 'constant with a constant in a heredoc' => ["class A { const B = <<<X\n{\$c}\nX; } \$a->icon(A::B);", 'A::B'];
        yield 'constant with a heredoc and more' => ["class A { const B = <<<X\nx\nX . C; } \$a->icon(A::B);", 'A::B'];
        yield 'enum before its import' => ['namespace N; $a->icon(Heroicon::Home); use Filament\\Support\\Icons\\Heroicon;', 'Heroicon::Home'];
        yield 'enum between two imports' => ['namespace N; use M\\C; $a->icon(Heroicon::Home); use Filament\\Support\\Icons\\Heroicon;', 'Heroicon::Home'];
        yield 'enum after a late import' => ['namespace N; c(); use Filament\\Support\\Icons\\Heroicon; $a->icon(Heroicon::Home);', null];
        yield 'full name of a class in the file' => ["namespace App; class A { const B = 'x'; } \$a->icon(\\App\\A::B);", null];
        yield 'relative name of a class in the file' => ["namespace App; class A { const B = 'x'; } \$a->icon(namespace\\A::B);", null];
        yield 'relative name in capitals' => ["namespace App; class A { const B = 'x'; } \$a->icon(NAMESPACE\\A::B);", null];
        yield 'relative name in the global namespace' => ["class A { const B = 'x'; } \$a->icon(namespace\\A::B);", null];
        yield 'relative name next to an import' => ["namespace App; use M\\A; class C { const B = 'x'; } \$a->icon(namespace\\A::B);", 'namespace\\A::B'];
        yield 'relative name that is also an alias' => ["namespace App; use App\\C as A; class C { const B = 'x'; } \$a->icon(namespace\\A::B);", 'namespace\\A::B'];
        // Dynamic until the FilamentEnum extractor (S-104) reports the icons of this form.
        yield 'relative name of the enum of Filament' => ['namespace Filament\\Support; $a->icon(namespace\\Icons\\Heroicon::Home);', 'namespace\\Icons\\Heroicon::Home'];
        yield 'relative name of a class in a sub-namespace' => ["namespace App; class A { const B = 'x'; } \$a->icon(namespace\\Sub\\A::B);", 'namespace\\Sub\\A::B'];
        yield 'relative name with two namespaces' => ["namespace App { class A { const B = 'x'; } } namespace N { \$a->icon(namespace\\A::B); }", 'namespace\\A::B'];
        yield 'full name in the global namespace' => ["class A { const B = 'x'; } \$a->icon(\\A::B);", null];
        yield 'alias of a class in the file' => ["namespace App; use App\\A as C; class A { const B = 'x'; } \$a->icon(C::B);", null];
        yield 'full name of a class elsewhere' => ["namespace App; class A { const B = 'x'; } \$a->icon(\\Other\\A::B);", '\\Other\\A::B'];
        yield 'class of a sub-namespace' => ["namespace App; class A { const B = 'x'; } \$a->icon(\\App\\Sub\\A::B);", '\\App\\Sub\\A::B'];
        yield 'full name with two namespaces' => ["namespace App { class A { const B = 'x'; } } namespace N { \$a->icon(\\App\\A::B); }", '\\App\\A::B'];
        yield 'same class name in two namespaces' => ["namespace M { class A { const B = 'x'; } } namespace N { class A { const B = C; } \$a->icon(A::B); }", 'A::B'];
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

        yield 'full name' => ['namespace A; use const V\ICON as null; $a->icon(\null);', null];
        yield 'other literal' => ['namespace A; use const V\ICON as null; $a->icon(true);', null];
        yield 'other constant' => ['namespace A; use const V\ICON; $a->icon(null);', null];
        yield 'trait before a constant' => ['class A { use T { b as c; } const D = null; function e() { $this->icon(null); } }', null];
        yield 'variables of a closure' => ['$f = function () use ($b) { return null; }; $a->icon(null);', null];
    }

    #[DataProvider('enums')]
    public function test_recognises_the_filament_enum_by_its_import(string $code, ?string $expression): void
    {
        $this->assertSame($expression === null ? [] : [$expression], $this->dynamicUsages($code));
    }

    /**
     * @return iterable<string, array{string, string|null}>
     */
    public static function enums(): iterable
    {
        yield 'import' => ['use Filament\Support\Icons\Heroicon; $a->icon(Heroicon::Home);', null];
        yield 'import ended by a closing tag' => ['use Filament\Support\Icons\Heroicon ?><?php $a->icon(Heroicon::Home);', null];
        yield 'import with a leading backslash' => ['use \Filament\Support\Icons\Heroicon; $a->icon(Heroicon::Home);', null];
        yield 'alias' => ['use Filament\Support\Icons\Heroicon as Icon; $a->icon(Icon::Home);', null];
        yield 'list' => ['use A\B, Filament\Support\Icons\Heroicon; $a->icon(Heroicon::Home);', null];
        yield 'group' => ["use Filament\Support\Icons\{\n  Other,\n  Heroicon as Icon,\n}; \$a->icon(Icon::Home);", null];
        yield 'group higher up' => ['use Filament\Support\{Colors\Color, Icons\Heroicon}; $a->icon(Heroicon::Home);', null];
        yield 'imported namespace' => ['use Filament\Support\Icons; $a->icon(Icons\Heroicon::Home);', null];
        yield 'full name' => ['$a->icon(\Filament\Support\Icons\Heroicon::Home);', null];
        yield 'in a ternary' => ['use Filament\Support\Icons\Heroicon; $a->icon($b ? Heroicon::Home : Heroicon::OutlinedHome);', null];

        yield 'no import' => ['$a->icon(Heroicon::Home);', 'Heroicon::Home'];
        yield 'other enum' => ['use App\Enums\Heroicon; $a->icon(Heroicon::Home);', 'Heroicon::Home'];
        yield 'other name after an alias' => ['use Filament\Support\Icons\Heroicon as Icon; $a->icon(Heroicon::Home);', 'Heroicon::Home'];
        yield 'import in a comment' => ['// use Filament\Support\Icons\Heroicon;'."\n".'$a->icon(Heroicon::Home);', 'Heroicon::Home'];
        yield 'function import' => ['use function Filament\Support\Icons\Heroicon; $a->icon(Heroicon::Home);', 'Heroicon::Home'];
        yield 'method call' => ['use Filament\Support\Icons\Heroicon; $a->icon(Heroicon::from($b));', 'Heroicon::from($b)'];
        yield 'different imports in two namespaces' => [
            'namespace M { use Filament\Support\Icons\Heroicon; } namespace N { use App\Heroicon; $a->icon(Heroicon::Home); }',
            'Heroicon::Home',
        ];
        yield 'import in another namespace' => [
            'namespace M { use Filament\Support\Icons\Heroicon; } namespace N { $a->icon(Heroicon::Home); }',
            'Heroicon::Home',
        ];
        yield 'class constant' => ['use Filament\Support\Icons\Heroicon; $a->icon(Heroicon::class);', 'Heroicon::class'];
        yield 'trait in a class' => ['class C { use Filament\Support\Icons\Heroicon; function c() { $this->icon(Heroicon::Home); } }', 'Heroicon::Home'];
        yield 'variables of a closure' => ['$f = function () use ($b) {}; $a->icon(Heroicon::Home);', 'Heroicon::Home'];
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
