# ADR-0001: Support Laravel 12 and later

- **Status:** superseded by [ADR-0003](0003-support-laravel-11.md)
- **Date:** 2026-12-18
- **Affects:** `docs/design.md`, "Desteklenecek sürümler" and the CI matrix (both said Laravel 11-13, updated on 2026-12-19)

## Context

The design document targeted Laravel 11-13 and left the lower bound as an open decision. Checked on 2026-12-18:

- Security support for Laravel 11 ended on 2026-03-12 ([Laravel release table](https://laravel.com/docs/13.x/releases)).
- Every Laravel 11 release is affected by published advisories that are fixed only in 12 and 13. Composer 2.9 refuses to install them by default, so every Laravel 11 job in the CI matrix failed to resolve.
- blade-icons 1.11.0 dropped Laravel 11.

## Decision

Require `illuminate/support: ^12.0 || ^13.0`. Keep PHP `^8.2`. CI excludes PHP 8.2 with Laravel 13, which requires PHP 8.3.

## Alternatives

- **Keep Laravel 11.** Needs Composer's advisory blocking turned off in CI and keeps users on an old blade-icons.
- **Laravel 13 only.** Simpler matrix, but drops Laravel 12, which gets security fixes until 2027-02-24.

## Consequences

Projects on Laravel 11 must upgrade before they can use iconshed.
