# ADR-0003: Support Laravel 11

- **Status:** accepted
- **Date:** 2026-12-19
- **Supersedes:** [ADR-0001](0001-support-laravel-12-and-later.md)

## Context

ADR-0001 dropped Laravel 11 because its security support ended on 2026-03-12 and Composer refuses to install it. Trying it showed that the cost is smaller than assumed:

- The test suite passes on Laravel 11 with the lowest (11.33.2) and the newest (11.57.2) version our development dependencies allow, without code changes.
- Composer's block does not affect existing projects: with the block on, iconshed installs into a project that already has Laravel 11 locked. Only commands that resolve Laravel itself again are refused: a fresh install, which is what CI does, a full `composer update`, or `composer require -W`.

## Decision

Require `illuminate/support: ^11.0 || ^12.0 || ^13.0`. CI runs Laravel 11 on PHP 8.2-8.4 and, in those jobs only, tells Composer to ignore the advisories of `laravel/framework` 11. Advisories of other packages still block. This needs Composer 2.10 or later. The README recommends Laravel 12 or later.

## Alternatives

- **Laravel 12 and later (ADR-0001).** A smaller matrix, but shuts out projects that have not upgraded yet.

## Consequences

- Six more CI jobs.
- These jobs are an exception to the "clean in `composer audit`" rule in `AGENTS.md`, for `laravel/framework` 11 only.
- Laravel 11.0 to 11.33.1 can be installed but is not tested.
- Laravel 11 projects stay on blade-icons 1.10, because 1.11 dropped Laravel 11. Code must work with both.
- If Laravel 11 starts to hold back the package, a new ADR drops it.
