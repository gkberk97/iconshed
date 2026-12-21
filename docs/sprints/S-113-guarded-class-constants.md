# S-113: Constants of a class behind a guard

**Goal:** never judge `ClassName::NAME` as known when the class in the file may not be the one used at runtime. The rule of [S-103](S-103-php-string-extractor.md) is "in doubt, dynamic": a wrong "known" hides an icon, a wrong "dynamic" only reports one usage too many.

Found by the independent review of S-103 on 2026-12-21; both cases are older than that review. Requested by the owner on 2026-12-21.

## Scope

Since S-103, a class declared only once and inside a block, such as `if (! class_exists('I')) { class I { ... } }`, is not known. Two shapes still are:

- **A guard that leaves the file before the class.** In `if (class_exists('I')) { return; } class I { const F = 'bi-x'; } $a->icon(I::F);` the class stands outside any block, but when another file declared `I` first, this file stops at the `return` and `I::F` is the other file's value. The same holds without braces (`if (...) return;`) and for `exit` or `die`.
- **Two or more declarations that may all not run.** Any two declarations count as the two branches of a condition and are known, but neither may run:
  - inside one guarded block: `if (! class_exists('I')) { if ($v) { class I { ... } } else { class I { ... } } }`;
  - in two separate guards: `if (! class_exists('I')) { class I { ... } } if (! class_exists('I')) { class I { ... } }`;
  - one in a guard and one in a function: `if (! class_exists('I')) { class I { ... } } function boot() { class I { ... } }`.
  Found by the independent review and the owner's code review of S-103 on 2026-12-21.

Proposal:

- Treat a class as not known when a `return`, `exit` or `die` outside any function or class body comes before its declaration. `Blocks` needs to tell the bodies of functions, methods, closures and classes from the blocks of statements such as `if`.
- Count two or more declarations as known only when one of them stands outside any block, or when they are the branches of one `if`/`else` (or `if (...): else: endif;`) that itself stands outside any block.

Out of scope: classes from other files, which are never known.

## Acceptance criteria

- The inputs above, with and without braces, and with `exit` and `die`, give a dynamic usage.
- A `return` inside a function or method before the class does not change the result.
- Results for the 22,888 PHP files and the 60 projects are reviewed before and after; any change is explained.
- The work stays linear on the generated inputs of S-103.

## Tests

A case in `PhpIconCallsTest::constants` for each input above, written before the fix.

## Dependencies

S-103.

## Open questions

None.
