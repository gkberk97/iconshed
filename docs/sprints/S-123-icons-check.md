# S-123: The command `icons:check`

**Goal:** CI fails when the code names an icon that does not exist.

Settles F-06 and F-07 of the [known findings](../known-findings.md). Decided by the owner on 2026-12-24 ([ADR-0007](../adr/0007-first-release-scope.md)): the command ends with 0 or 1, a name is called broken only when that is certain, and dynamic usages are listed but fail the check only with `--strict`.

## Scope

- **Broken, ends with 1.** Proposal for what is certain. All of it has to hold:
  - the code uses the name as an icon ([S-119](S-119-missed-php-forms.md), [S-102](S-102-blade-extractors.md)). `'frequency' => 'bi-weekly'` does not;
  - the set is installed and has no such icon;
  - no code can still complete the name. That holds for a tag, and for a name that is the whole argument of `svg()` or `@svg()`. Elsewhere no longer name of the set may begin with it: `'icon' => 'ri-home-2'` is not certain, because `.=` can make it `ri-home-2-line`;
  - a tag is no other Blade component. `<x-icon-button />` can be one in a project whose own set has the prefix `icon`, as in the example of the blade-icons config.
- **Doubtful, only listed:** every other name without an icon.
- **`--strict`** also fails on dynamic usages.
- One list in the config holds what a project accepts: names, dynamic usages, and paths that cannot be scanned completely. They are neither reported nor counted.
- The command uses the result and the escaped output of [S-122](S-122-icons-list.md), no network, and writes nothing.
- The README shows the step for GitHub Actions.

## Acceptance criteria

- In the projects of [S-107](S-107-corpus-tests.md) no name is wrongly called broken. In the trial 14 names had no icon, and 7 of them were false alarms. The rule above removes all 7 and keeps the 7 real cases. One of them is `<x-heroicon-o-x />`, although `heroicon-o-x-mark` exists.
- `tests/EndToEnd/install.sh` checks both exit codes: 0 in a new Laravel application with an icon package, 1 after a view with a name that the package does not have is added.
- A project with dynamic usages gets 0, and 1 with `--strict` until each is accepted.
- An accepted usage does not hide one with another expression in the same file.

## Tests

Unit tests for broken, doubtful and accepted names and usages. Testbench tests for the exit codes with and without `--strict`.

## Dependencies

[S-122](S-122-icons-list.md).

## Open questions

- Is the rule for a certain name right? It prefers a broken name that is only listed over a false alarm that stops CI.
- How does a project name what it accepts? Proposal: a name as it stands, such as `bi-weekly`, a path as the warning names it, and a dynamic usage by its file and expression, because lines move. The extractor cuts an expression after 200 bytes to save memory, so the comparison needs a hash of the whole one.
- What does an incomplete scan mean ([S-116](S-116-incomplete-scan-warnings.md)), a scan without any file that an extractor reads, and a project without an icon set? Proposal: the first is listed and fails the check only with `--strict`; the second always fails, because nothing was checked; the third ends with 0 and says so. For the first, `ScanWarning` has to say whether it means an incomplete scan, because a harmless warning, such as the one for a file that is not valid UTF-8, must not fail the check.
- Does an unused package fail the check? Proposal: no. It breaks nothing, and `icons:list` shows it.
