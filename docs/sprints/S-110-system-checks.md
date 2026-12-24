# S-110: Checks for the package as a whole

**Goal:** find problems that unit tests and static analysis cannot see: a release that does not work in a real application, and documents that do not agree.

Approved by the owner on 2026-12-20.

## Scope

- `tests/EndToEnd/install.sh` installs the files of the last commit, as a release would contain them, into a new Laravel application. It checks the released files, loading every class without development packages, service provider discovery, publishing the config and starting the application with cached config.
- CI runs it on Laravel 12 and 13. Composer refuses a new Laravel 11 application because of security advisories ([ADR-0003](../adr/0003-support-laravel-11.md)), so Laravel 11 is covered by the test matrix only.
- `DocumentationTest` checks links, references to cards and ADRs, the card list, the required sections of a card, ADR status and date, duplicate card or ADR numbers, that superseded ADRs name each other, JSON files in `spec/`, and that CI tests the Laravel versions in `composer.json`. A card must have a file before another document names it.
- Out of scope: validating against the JSON Schema (S-106), scan results on real projects (S-107), and the checks below.

## Later checks

These had no code to check yet. The cards of the commands hold them now:

- `icons:list` and `icons:check` in the installation test, with their exit codes: [S-122](S-122-icons-list.md) and [S-123](S-123-icons-check.md).
- No network request and no written file, and the time and memory targets of the design: S-122.
- `sync` gets its checks with its cards, such as that `--prune` deletes only files in the lock file.

## Acceptance criteria

- The installation test passes on Laravel 12 and 13, and fails if a released file is missing, the default config is not loaded, or a class extends or implements something from a development package. `composer-dependency-analyser` finds other uses of such packages.
- Each documentation check has a test with an inconsistent document.
- `composer check` does not need the network. The installation test is a separate command.

## Tests

`DocumentationTest` for the documentation checks, in the group `tooling` from S-109; deliberate faults for the installation test.

## Dependencies

S-109.

## Open questions

None.
