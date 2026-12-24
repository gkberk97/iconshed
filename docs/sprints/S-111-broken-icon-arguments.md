# S-111: Icon arguments in files with a syntax error

**Goal:** report every icon call of a broken file, also one whose argument is cut away. The rule of [S-103](S-103-php-string-extractor.md) is "in doubt, dynamic": a wrong "known" hides an icon, a wrong "dynamic" only reports one usage too many.

Found by the independent review of S-103 on 2026-12-21. Requested by the owner on 2026-12-21.

## Scope

Files with a syntax error up to 8 KB; larger ones are not scanned (S-103). Since S-103, no icon argument of such a file is known: each is reported as dynamic. Decided by the owner on 2026-12-21 after CodeRabbit's review. Some icon calls still report nothing, observed on S-103: calls with no argument, and icon names that lost their bracket or their `->`. A misplaced quote or an unclosed comment can hide calls from the tokenizer altogether; quoted names there are found by the text scan of [S-112](S-112-text-scan-fallback.md), and a call there, such as in `$x = 'oops; $a->icon($name);`, is reported by that scan as a dynamic usage and covered by the warning that blocks pruning.

- **Left open with no argument:** `$a->icon(,[`, `$a->icon(;`, `$a->icon(,;`, and `$a->icon(` or `$a->icon(,` at the end of the file. The range before the next bracket or statement holds no argument.
- **Closed with only commas:** `$a->icon(,);` and `$a->icon(, );`. The empty ranges between the commas are dropped. Found by CodeRabbit's review of S-103 on 2026-12-21.
- **Closed without arguments:** `$a->icon()$name);`, and an ordinary getter call such as `$a->icon(); )`, which cannot be told apart from it.
- **No opening bracket after the name:** `$a->icon $name);`, `$a->icon getName());`, `$a->icon Foo::BAR);`, `$a->icon 'home');`, `$a->icon[$name);` and `$a->icon)$name(;`. Only a call with `(` right after the name is read as a call. A name with a known prefix there is still found by the string scan; anything else is lost.
- **No `->` before the name:** `$a icon($name);`, `$a icon $name);`, and a chain whose `->` was lost before `icon($name);`. In a broken file every icon name followed by `(` counts as a call, so `function icon(` gives one usage too many.
- **Property and constant reads**, such as `$this->icon;`, `"$a->icon$name"` and `self::ICON;`: they cannot be told from a call that lost its bracket.

Proposal: in a broken file, report as dynamic every icon call with no argument, and every other identifier the name rule of `IconCalls::isIconName` accepts, wherever it stands: followed by `(`, with its argument as for any call, and otherwise with the name alone. This covers names that lost their bracket, their `->`, or both, such as `$a icon $name);`. A broken file cannot tell a property or constant read, such as `$this->icon;` or `self::ICON`, from a call that lost its bracket, so each such read gives one usage too many as well, and so does the class name in `Heroicon::OutlinedHome` or in its import. There the name is one token with its namespace, `Filament\Support\Icons\Heroicon`, and the rule looks at its last part. That follows the owner's priority, a missed icon being worse than a usage too many, and costs only in files that already get a syntax warning.

A call with an argument keeps its expression, the argument, as S-103 gives it. For the inputs above the expression is built from the tokens, from the method name to the end of the range without a closing bracket, so it does not depend on the range, which can be empty:

- `icon(` for `->icon(;`, `->icon(` at the end of the file, `->icon()$name);` and `->icon(); )`;
- `icon(,` for `->icon(,[`, `->icon(,;`, `->icon(,` at the end of the file and `->icon(,);`; inner whitespace stays, so `->icon(, );` gives `icon(,` and `->icon( ,);` gives `icon( ,`;
- the method name alone for a name without `(`: `icon` for `->icon $name);`, `$a icon $name);`, `->icon getName());`, `->icon Foo::BAR);`, `->icon 'home');`, `->icon[$name);`, `->icon)$name(;`, `$this->icon;` and `"$a->icon$name"`, and `ICON` for `self::ICON;`.

This follows the S-103 rule that no argument of a broken file is known. In a valid file `$a->icon()` keeps giving no usage.

Out of scope: files without a syntax error, whose results must not change.

## Acceptance criteria

- Each input in the bullets above, in a broken file, gives one dynamic usage with the expression the proposal gives for it.
- In a valid file, `$this->icon;` and `self::ICON;` still give no usage.
- `$a->icon()` in a valid file still gives no usage.
- Results for syntactically valid files do not change: the 22,888 PHP files and the generated inputs used for S-103 give the same output before and after.
- The work stays linear: the generated broken files of S-103, cut to 8 KB, stay within their measured times.

## Tests

A broken-file case in `PhpIconCallsTest` for each input above, written before the fix. A comparison of the output for valid files, before and after.

## Dependencies

S-103.

## Open questions

None.
