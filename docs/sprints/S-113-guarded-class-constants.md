# S-113: Constants of a class behind a guard

**Goal:** never judge `ClassName::NAME` as known when the class in the file may not be the one used at runtime. The rule of [S-103](S-103-php-string-extractor.md) is "in doubt, dynamic": a wrong "known" hides an icon, a wrong "dynamic" only reports one usage too many.

Found by the independent review of S-103 on 2026-12-21; both cases are older than that review. Requested by the owner on 2026-12-21. The first case, a guard that leaves the file before the class, was built in S-103 on the owner's request of 2026-12-23; what is left only removes a usage too many.

## Scope

Since S-103, a class declared only inside blocks, such as `if (! class_exists('I')) { class I { ... } }`, is not known, however many times it is declared there. The owner chose this on 2026-12-21 after CodeRabbit's review of S-103 showed that two separate guards, `if (! class_exists('I')) { class I { ... } } if (! class_exists('I')) { class I { ... } }`, can both be skipped. It costs one usage too many for a genuine `if (...) { class I { ... } } else { class I { ... } }`, where one branch always runs.

One thing remains:

- **Both branches of one condition.** The `if`/`else` above can be known again, but only when the two declarations are the branches of one `if`/`else` (or `if (...): else: endif;`) that itself stands outside any block. Two separate guards, a guarded block around both branches (`if (! class_exists('I')) { if ($v) { class I { ... } } else { class I { ... } } }`) and a declaration in a function stay not known.

Proposal:

- Know the constants of a class declared in both branches of one top-level `if`/`else`, as described above.

Out of scope: classes from other files, which are never known.

## Acceptance criteria

- The declarations that stay not known give a dynamic usage, also both branches after a guard that leaves the file.
- Both branches of one top-level `if`/`else` with string constants give no dynamic usage.
- Results for the 22,888 PHP files and the 60 projects are reviewed before and after; any change is explained.
- The work stays linear on the generated inputs of S-103.

## Tests

A case in `PhpIconCallsTest::constants` for each input above, written before the fix.

## Dependencies

S-103.

## Open questions

None.
