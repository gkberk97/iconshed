# S-117: Small fixes in the scanner, the tests and CI

**Goal:** the tests and CI are a reliable base before the extractor changes.

Approved by the owner on 2026-12-25. Settles F-10 and F-17 of the [known findings](../known-findings.md), F-16 without the two points that [S-118](S-118-simpler-php-extractor.md) covers, F-18 except for CI and the installation test ([S-124](S-124-first-release.md)), and the points of F-22 about warnings and the documentation test. The evidence stands in the [list before this card](https://github.com/gkberk97/iconshed/blob/f099082ade181bbd08e2feb7de5118fad50b5b14/docs/known-findings.md).

## Scope

Scanner:

- `memory_limit=1.5G` no longer ends a scan: `MemoryBudget` silences the warning of `ini_parse_quantity()`. PHP itself runs with this value and reads it as `1G`.
- The six warnings that do not say what to do get a next step: five in `SourceFinder`, and the one of `FilesystemSourceReader` for a link to outside the project.

Tests:

- Output, deprecations and notices from `src/` fail the run. In `phpunit.xml.dist`: `beStrictAboutOutputDuringTests`, `failOnDeprecation` and `failOnNotice`, and `ignoreIndirectDeprecations` on `<source>`. In tests that start Laravel, which handles deprecations before PHPUnit sees them, a service provider of the tests turns those of `src/` into exceptions. Where a class silences PHP's warnings itself, its own deprecations and notices stay hidden (S-118).
- `test_reports_a_string_whose_escapes_exceed_the_limits_of_pcre` uses the limit `0`, so that it also passes in the official images of PHP 8.2 and 8.3.
- New tests: the 512 KB bound of the reader, a project in `/`, publishing the config, and the time for nested code.
- The tests pass with a temporary directory behind a link, and on PHP 8.6, which words a JSON error differently. The two tests that take away a permission are skipped for root, and the test of the Git hook without Git.
- The eight data sets in `brokenFiles()` with `class` or `import` in their name go. They test code that was removed on 2026-12-23.
- The exemptions for `orchestra/testbench-core`, `nikic/php-parser` and `ext-posix` in `composer-dependency-analyser.php` hold for `tests/` only.
- A test beside `CoreIndependenceTest` finds network, clock, environment, output, static state and included code in `src/Core/`. PHPStan reports an ignore without a reason.
- `DocumentationTest` also looks for unknown cards and ADRs in `tests/`, `.github/`, `research/`, `spec/`, `.coderabbit.yaml` and the PHP files of the root. `tests/Docs/` stays out, because its cases hold made-up numbers.

Local checks:

- `composer hooks` copies `pre-push` into the hook folder of the clone, instead of setting `core.hooksPath` to `.githooks/`. Another `pre-push` hook stays as it is. [S-109](S-109-static-analysis.md) describes it.

CI:

- Two more jobs in the matrix, both on Ubuntu with Laravel 13 and `prefer-stable`: PHP 8.5, which the owner asked for on 2026-12-21, and PHP 8.6 as a thread-safe build. `AGENTS.md` and the design then name them. They are `include` entries of the `tests` job, which `CI passed` already needs. The pinned version of `shivammathur/setup-php` installs both. Its log does not tell a thread-safe build from a normal one, so that job checks it.
- A cache for Composer's downloads, and a time limit for every job. Each job keeps its own archives, because most jobs need a set of their own, and saves them even when its tests fail.
- `policy.cooldown` with two days in `composer.json`. It needs Composer 2.11 and makes `composer update` wait before it installs a new release. After a security fix this can leave nothing to install for up to two days: Composer refuses the versions with the problem, and the fix is still too new. The README names the way out. CI, which holds no secrets, switches the two days off. Replayed every six hours from 2026-12-15 to 2026-12-25 with the packages of that time, at least one job would have failed at 23 of 40 moments with the two days, and none without them.

## Acceptance criteria

- With `memory_limit=1.5G` a scan gives the same result as with `1G`, also where warnings become exceptions, as in Laravel.
- `test_a_pipe_outside_the_argument_leaves_it_known` runs in the PHP 8.5 job. Today every job skips it.
- Each new check is shown to fail once: output from `src/`, an opened URL in `src/Core/`, Testbench used in `src/`, and an unknown card named in a test.
- The results in the 60 projects of [S-103](S-103-php-string-extractor.md) do not change. Until [S-107](S-107-corpus-tests.md) brings their list, the owner has the projects and the script.

## Tests

As in the scope. CI itself shows the new jobs.

## Dependencies

None.

## Open questions

Decided by the owner on 2026-12-25: PHP 8.6 is a supported version, and CI may use `actions/cache`. Not decided yet: that CI does not wait the two days. [S-124](S-124-first-release.md) asks.
