# S-117: Small fixes in the scanner, the tests and CI

**Goal:** the tests and CI are a reliable base before the extractor changes.

Settles F-10, F-17 and F-18 of the [known findings](../known-findings.md), F-16 without the 14 places that [S-118](S-118-simpler-php-extractor.md) covers, and the points of F-22 about warnings and the documentation test. The findings hold the evidence.

## Scope

Scanner:

- `memory_limit=1.5G` no longer ends a scan: `MemoryBudget` silences the warning of `ini_parse_quantity()`. PHP itself runs with this value and reads it as `1G`.
- The six warnings that do not say what to do get a next step: five in `SourceFinder`, and the one of `FilesystemSourceReader` for a link to outside the project.

Tests:

- Output, deprecations and notices from `src/` fail the run. In `phpunit.xml.dist`: `beStrictAboutOutputDuringTests`, `failOnDeprecation` and `failOnNotice`, and `ignoreIndirectDeprecations` on `<source>`.
- `test_reports_a_string_whose_escapes_exceed_the_limits_of_pcre` uses the limit `0`, so that it also passes in the official images of PHP 8.2 and 8.3.
- New tests: the 512 KB bound of the reader, a project in `/`, publishing the config, and the time for nested code.
- The tests pass with a temporary directory behind a link. The two tests that take away a permission are skipped for root.
- The eight data sets in `brokenFiles()` with `class` or `import` in their name go. They test code that was removed on 2026-12-23.
- The exemptions for `orchestra/testbench-core`, `nikic/php-parser` and `ext-posix` in `composer-dependency-analyser.php` hold for `tests/` only.
- A test beside `CoreIndependenceTest` finds network, clock, environment, output and static state in `src/Core/`. PHPStan reports an ignore without a reason.
- `DocumentationTest` also looks for unknown cards and ADRs in `tests/`, `.github/`, `research/`, `spec/` and the PHP files of the root. `tests/Docs/` stays out, because its cases hold made-up numbers.

Local checks:

- `composer hooks` copies `pre-push` into the hook folder of the clone, instead of setting `core.hooksPath` to `.githooks/`. [S-109](S-109-static-analysis.md) describes it.

CI:

- Two more jobs in the matrix, both on Ubuntu with Laravel 13 and `prefer-stable`: PHP 8.5, which the owner asked for on 2026-12-21, and PHP 8.6 as a thread-safe build. `AGENTS.md` and the design then name them. They are `include` entries of the `tests` job, which `CI passed` already needs. Check first in the documentation of `shivammathur/setup-php` that the pinned version installs both.
- A cache for Composer's downloads, and a time limit for every job.
- `policy.cooldown` with two days in `composer.json`. It needs Composer 2.11 and makes `composer update` wait before it installs a new release.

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

- Is PHP 8.6 a supported version? `composer.json` allows it. Proposal: yes, as long as its job is green.
- Is `actions/cache` acceptable as one more pinned action? Proposal: yes. GitHub maintains it, and Dependabot updates it like the others.
