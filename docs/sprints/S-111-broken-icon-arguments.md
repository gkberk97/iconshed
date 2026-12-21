# S-111: Icon arguments in files with a syntax error

**Goal:** never judge the icon argument of a call in a broken file as known when the code around it is cut or mixed with other code. The rule of [S-103](S-103-php-string-extractor.md) is "in doubt, dynamic": a wrong "known" hides an icon, a wrong "dynamic" only reports one usage too many.

Found by the independent review of S-103 on 2026-12-21. Requested by the owner on 2026-12-21.

## Scope

Files with a syntax error up to 16 KB; larger ones are not scanned (S-103). Each case below was observed on S-103 and behaves the same in its base:

- **A bracket left open inside the argument.** In `$a->icon($c[$b ? 'bi-x' : 'bi-y');` the `[` is never closed, so the call's `)` closes the call. The argument is read as a ternary with two known results, and no dynamic usage is reported. The code meant is most likely `$c[...]`.
- **A statement end inside the argument.** In `$a->icon($c; return $d ? 'bi-x' : 'bi-y');` a later `)` closes the call. The real argument `$c` is never reported.
- **A call left open with no argument before the next open bracket.** `$a->icon(,[` and `$a->icon(...[` report nothing. A call left open is never judged known since S-103, but here the range before the next open bracket holds no argument at all.

Proposal:

- Return the results of an argument as unknown when its range holds a bracket left open or a `;` outside brackets. `PhpTokens` already lists the brackets left open; one lookup of the first one at or after the start of the range is enough.
- Report a call left open as dynamic even when the cut range has no argument.

Out of scope: files without a syntax error, whose results must not change.

## Acceptance criteria

- The three inputs above give a dynamic usage.
- Results for syntactically valid files do not change: the 22,888 PHP files and the generated inputs used for S-103 give the same output before and after.
- The work stays linear: the generated broken files of S-103, cut to 16 KB, stay within their measured times.

## Tests

A broken-file case in `PhpStringExtractorTest` for each input above, written before the fix. A comparison of the output for valid files, before and after.

## Dependencies

S-103.

## Open questions

None.
