# S-113: Constants of a class behind a guard

**Goal:** never judge `ClassName::NAME` as known when the class in the file may not be the one used at runtime. The rule of [S-103](S-103-php-string-extractor.md) is "in doubt, dynamic": a wrong "known" hides an icon, a wrong "dynamic" only reports one usage too many.

Found by the independent review of S-103 on 2026-12-21; both cases are older than that review. Requested by the owner on 2026-12-21.

## Scope

Since S-103, a class declared only inside blocks, such as `if (! class_exists('I')) { class I { ... } }`, is not known, however many times it is declared there. The owner chose this on 2026-12-21 after CodeRabbit's review of S-103 showed that two separate guards, `if (! class_exists('I')) { class I { ... } } if (! class_exists('I')) { class I { ... } }`, can both be skipped. It costs one usage too many for a genuine `if (...) { class I { ... } } else { class I { ... } }`, where one branch always runs.

Two things remain:

- **A guard that leaves the file before the class.** In `if (class_exists('I')) { return; } class I { const F = 'bi-x'; } $a->icon(I::F);` the class stands outside any block, but when another file declared `I` first, this file stops at the `return` and `I::F` is the other file's value. The same holds without braces (`if (...) return;`) and for `exit` or `die`.
- **Both branches of one condition.** The `if`/`else` above can be known again, but only when the two declarations are the branches of one `if`/`else` (or `if (...): else: endif;`) that itself stands outside any block. Two separate guards, a guarded block around both branches (`if (! class_exists('I')) { if ($v) { class I { ... } } else { class I { ... } } }`) and a declaration in a function stay not known.

Proposal:

- Treat a class as not known when a `return`, `exit` or `die` outside any function or class body comes before its declaration. `Blocks` needs to tell the bodies of functions, methods, closures and classes from the blocks of statements such as `if`.
- Know the constants of a class declared in both branches of one top-level `if`/`else`, as described above.

Out of scope: classes from other files, which are never known.

## Acceptance criteria

- The guards that leave the file, with and without braces, and with `exit` and `die`, give a dynamic usage; so do the declarations that stay not known.
- Both branches of one top-level `if`/`else` with string constants give no dynamic usage.
- A `return` inside a function or method before the class does not change the result.
- Results for the 22,888 PHP files and the 60 projects are reviewed before and after; any change is explained.
- The work stays linear on the generated inputs of S-103.

## Tests

A case in `PhpIconCallsTest::constants` for each input above, written before the fix.

## Dependencies

S-103.

## Open questions

None.
