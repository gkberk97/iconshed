# ADR-0003: Support Laravel 11

- **Status:** accepted
- **Date:** 2026-12-19
- **Supersedes:** [ADR-0001](0001-support-laravel-12-and-later.md)

## Context

ADR-0001 dropped Laravel 11 because its security support ended on 2026-03-12 and Composer refuses to install it. Trying it showed that the cost is smaller than assumed:

- The test suite passes on Laravel 11 with the lowest and the newest dependencies, without code changes.
- Composer's block does not affect existing projects: with the block on, iconshed installs into a project that already has Laravel 11 locked. Only a fresh install of Laravel 11 is refused, which is what CI does.

## Decision

Require `illuminate/support: ^11.0 || ^12.0 || ^13.0`. CI runs Laravel 11 on PHP 8.2-8.4 and turns off `audit.block-insecure` in those jobs only. The README recommends Laravel 12 or later.

## Alternatives

- **Laravel 12 and later (ADR-0001).** A smaller matrix, but shuts out projects that have not upgraded yet.

## Consequences

- Six more CI jobs.
- Laravel 11 projects stay on blade-icons 1.10, because 1.11 dropped Laravel 11. Code must work with both.
- If Laravel 11 starts to hold back the package, a new ADR drops it.
