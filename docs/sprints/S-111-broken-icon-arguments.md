# S-111: Icon arguments in files with a syntax error

**Goal:** report every icon call of a broken file, also one whose argument is cut away. The rule of [S-103](S-103-php-string-extractor.md) is "in doubt, dynamic": a wrong "known" hides an icon, a wrong "dynamic" only reports one usage too many.

Found by the independent review of S-103 on 2026-12-21. Requested by the owner on 2026-12-21.

## Scope

Files with a syntax error up to 8 KB; larger ones are not scanned (S-103). Since S-103, no icon argument of such a file is known: each is reported as dynamic. Decided by the owner on 2026-12-21 after CodeRabbit's review. Two kinds of calls remain, observed on S-103: **an icon call with no argument**, and **an icon method name followed by a variable instead of its opening bracket**. Both report nothing. A file cut open by an unclosed quote or comment, such as `$x = 'oops; $a->icon($name);`, hides every call after it from the tokenizer; that case needs a text scan and belongs to [S-112](S-112-text-scan-fallback.md).

- **Left open with no argument:** `$a->icon(,[`, `$a->icon(;`, `$a->icon(,;`, and `$a->icon(` or `$a->icon(,` at the end of the file. The range before the next bracket or statement holds no argument.
- **Closed with only commas:** `$a->icon(,);` and `$a->icon(, );`. The empty ranges between the commas are dropped. Found by CodeRabbit's review of S-103 on 2026-12-21.
- **Closed without arguments:** `$a->icon()$name);`. A stray bracket can leave the icon outside the call.
- **No opening bracket after the name:** `$a->icon $name);`. Only a call with `(` right after the name is read as a call. A literal or fragment there is still found by the string scan; a variable is lost.

Proposal: in a broken file, report as dynamic every icon call with no argument, and every icon method name followed directly by a variable, which valid PHP never has. A name followed by anything else, such as `$this->icon;`, `$a->icon[$x]` or `self::ICON`, stays a property or constant read and gives no usage: in valid code these are common, and reporting each would block `--prune` for every broken file that has one. So `$a->icon[$name);` and `$a->icon)$name(;` stay unreported; they look like property reads followed by a syntax error.

The expression starts at the method name and does not depend on the range, which can be empty: `icon(` for `->icon(;`, `->icon(` at the end of the file and `->icon()$name);`, `icon(,` for `->icon(,[`, `->icon(,;`, `->icon(,` at the end of the file and `->icon(,);`, `icon(, ` is not used: whitespace is dropped, so `->icon(, );` gives `icon(,` too, and `icon` for `->icon $name);`. This follows the S-103 rule that no argument of a broken file is known, and costs one usage too many only in files that already get a warning. In a valid file `$a->icon()` keeps giving no usage.

Out of scope: files without a syntax error, whose results must not change.

## Acceptance criteria

- Each input above, in a broken file, gives one dynamic usage with the expression the proposal gives for it.
- In a broken file, `$this->icon;`, `$a->icon[$x];` and `self::ICON;` give no usage.
- `$a->icon()` in a valid file still gives no usage.
- Results for syntactically valid files do not change: the 22,888 PHP files and the generated inputs used for S-103 give the same output before and after.
- The work stays linear: the generated broken files of S-103, cut to 8 KB, stay within their measured times.

## Tests

A broken-file case in `PhpIconCallsTest` for each input above, written before the fix. A comparison of the output for valid files, before and after.

## Dependencies

S-103.

## Open questions

None.
