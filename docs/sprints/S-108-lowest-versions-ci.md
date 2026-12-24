# S-108: Test the real lowest Laravel 12 and 13 versions

**Goal:** the `prefer-lowest` jobs install the oldest Laravel version we claim to support, not a recent one.

## Finding

Found in the independent review of the Laravel 11 change and confirmed in CI run 50594799172 on 2026-12-20. Composer drops releases with known security advisories before it picks the lowest one:

| Jobs | Allowed by our constraints | Installed by `prefer-lowest` |
| --- | --- | --- |
| Laravel 12 | 12.0.1 | 12.77.0 |
| Laravel 13 | 13.0.0 | 13.46.0 |

Code that needs a newer Laravel than we declare would pass CI and fail in a user's project. The run of `main` on 2026-12-24 (51573526071) still installs these versions.

Tried on 2026-12-20 in a scratch copy, with the advisories of `laravel/framework` ignored: Composer installs 12.0.1 and 13.0.0, and all 39 tests pass on both (PHP 8.5.4, platform set to 8.2 and 8.3).

## Scope

- `prefer-lowest` jobs ignore the advisories of `laravel/framework` for the tested major version. Advisories of other packages still block.
- `prefer-stable` jobs for Laravel 12 and 13 keep the block.
- The exception to the "clean in `composer audit`" rule is recorded in an ADR, as in [ADR-0003](../adr/0003-support-laravel-11.md).
- Out of scope: the lowest versions of other dependencies, raising or lowering the supported versions.

## Acceptance criteria

- The logs of the `prefer-lowest` jobs show Laravel 12.0.x and 13.0.x.
- A job fails if `prefer-lowest` installs a version far above the declared minimum, so the gap cannot return unnoticed.
- The whole matrix passes.

## Tests

The CI run itself. The version check is shown to fail once with the advisory exception removed.

## Dependencies

None.

## Open questions

- How should the version check define "lowest"? Proposal: the minor version must be 0 for Laravel 12 and 13. Laravel 11 is left out, because our development dependencies start at 11.33.2.
