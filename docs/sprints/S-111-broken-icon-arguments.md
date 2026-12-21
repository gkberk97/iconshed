# S-111: Icon arguments in files with a syntax error

**Goal:** report every icon call of a broken file, also one whose argument is cut away. The rule of [S-103](S-103-php-string-extractor.md) is "in doubt, dynamic": a wrong "known" hides an icon, a wrong "dynamic" only reports one usage too many.

Found by the independent review of S-103 on 2026-12-21. Requested by the owner on 2026-12-21.

## Scope

Files with a syntax error up to 8 KB; larger ones are not scanned (S-103). Since S-103, no icon argument of such a file is known: each is reported as dynamic. Decided by the owner on 2026-12-21 after CodeRabbit's review. One case remains, observed on S-103 and in its base:

- **A call left open with no argument before the next open bracket.** `$a->icon(,[` reports nothing: the range before the next open bracket holds no argument at all.

Proposal: report a call left open as dynamic even when the cut range has no argument.

Out of scope: files without a syntax error, whose results must not change.

## Acceptance criteria

- The inputs above give a dynamic usage.
- Results for syntactically valid files do not change: the 22,888 PHP files and the generated inputs used for S-103 give the same output before and after.
- The work stays linear: the generated broken files of S-103, cut to 8 KB, stay within their measured times.

## Tests

A broken-file case in `PhpIconCallsTest` for each input above, written before the fix. A comparison of the output for valid files, before and after.

## Dependencies

S-103.

## Open questions

None.
