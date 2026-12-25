# S-124: First release

**Goal:** somebody who does not know the project can install the package, understand its results and report a problem.

Settles F-18 and F-23 of the [known findings](../known-findings.md).

## Scope

In the repository:

- **README:** installation, both commands with real output, the known limits, and a short comparison with other tools that names [Symfony UX Icons](https://github.com/symfony/ux-icons). It recommends `composer require --dev`, because nothing of this release runs in production. It promises no speed: `php artisan optimize` already caches the list of icons.
- **`composer.json`:** the keyword `static analysis`. With it, Composer asks whether the package belongs in `require-dev`.
- A short `SECURITY.md` in `.github/`, which the released package leaves out, and the first version in `CHANGELOG.md`.
- `tests/EndToEnd/install.sh` runs on the commit that gets the tag, before the tag is set.
- The acceptance test on the 60 projects, with the scripts of [S-107](S-107-corpus-tests.md). They give the sets of each project to `src/Core/` in place of those of a running application.

By the owner:

- In the settings of the repository: a ruleset for `v*` tags, immutable releases, private vulnerability reporting, and a description that fits the package.
- A run of the `SourceFinder` tests on a Mac, and a fix if the case is real, decided by the owner on 2026-12-21. On a volume that ignores letter case, an absolute link target in other letter case than the project path may be taken as outside the project ([S-103](S-103-php-string-extractor.md)). It needs a test with such a link: the one of today compares only drive letters, on Windows. CI has no macOS runner.
- The version tag. Only the owner creates one ([ADR-0007](../adr/0007-first-release-scope.md)).

## Acceptance criteria

- The acceptance test passes on the commit of the release: no name wrongly called broken, no package wrongly called unused, and no name missed without a known limit that explains it.
- Someone who follows only the README gets a result in a new Laravel application with an icon package.
- Every number in the README comes from GitHub Actions or names the measurement behind it.
- README, config and changelog describe no command, option or setting that the release does not have. Elsewhere `sync` appears only as a plan.

## Tests

The installation test and the acceptance test, on the commit that gets the tag.

## Dependencies

All cards of the first release in the [sprint README](README.md).

## Open questions

- Does the release support PHP 8.2? Its security support [ends on 2026-12-31](https://www.php.net/supported-versions.php). Proposal: yes, as long as it costs only the CI jobs, because Laravel 11 and 12 run on it.
- CI installs new Composer packages on the day they appear (F-18). Is that acceptable while it holds no secrets? Proposal: yes.
- What comes after the release? The owner decides then whether `sync` follows, and in which form.
