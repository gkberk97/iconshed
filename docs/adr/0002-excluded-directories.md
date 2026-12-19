# ADR-0002: Which directories the scan excludes

- **Status:** accepted
- **Date:** 2026-12-19
- **Affects:** `docs/design.md`, "Taranacak yerler"

## Context

The design excluded `vendor/`, `node_modules/` and `storage/` without saying at which depth. Excluding them everywhere would skip `resources/views/vendor/`, where Laravel publishes package views, and folders such as `resources/views/storage/`. Icons used there would be missed and could later be pruned.

## Decision

- `vendor/` and `storage/` in the project root are excluded.
- A `vendor/` directory deeper in the tree is excluded only if it contains `autoload.php`, which marks a Composer install.
- `node_modules/` is excluded at any depth.

Configuring a path inside an excluded directory gives a warning. Names are compared case-sensitively on every platform: scanning too much is safe, missing a file is not.

## Alternatives

- **Exclude all three at any depth.** Simpler, but misses icons in published views.
- **Exclude only in the root.** Would scan Composer installs inside `packages/*/vendor`.
