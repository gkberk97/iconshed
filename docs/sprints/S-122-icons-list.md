# S-122: The command `icons:list`

**Goal:** a developer sees which icons a project uses, where, and which icon packages it does not need.

Settles F-05 and F-09 of the [known findings](../known-findings.md).

## Scope

- `php artisan icons:list` prints the icons in use by set, then the dynamic usages, the warnings of the scan, and the set packages without a use. Each usage has its file and line.
- **A package is called unused only if both conditions hold:**
  - the project itself requires it, and no other package does. So Heroicons is never called unused next to Filament or Mary UI. The same covers an icon enum such as `Phosphor`, whose cases hold no prefix: the package that brings it requires the set package;
  - none of its prefixes, followed by `-`, `.` or `:`, stands in a text file of the project. Font Awesome has three: `fas`, `far` and `fab`. The search covers all folders that [S-120](S-120-scanned-folders.md) scans by default, and every folder that the project names in `paths`. Files in the root do not count, because `composer.json` holds the prefix in the name of the package, and neither does `config/iconshed.php`. The search has no size limit, and a file that cannot be read is named beside the list.
- A name that its set does not have is not counted as in use. `icons:check` judges it.
- The output says that icon names in a database are not seen.
- Text from scanned files, file names included, is printed on one line, with line breaks, control characters and the markup of Symfony's console, such as `<info>`, escaped. GitHub Actions must not take it for a command: the runner reads `::error::` at the start of a line, also after spaces, and `##[error]` anywhere in a line.
- The command uses no network and writes nothing. It ends with 0 when the scan has run.
- The result is a value object in `src/Core/`, so that `icons:check` can use the same one.

## Acceptance criteria

- In the 60 projects no package that is in use is called unused. In the trial, 28 of 139 packages in 15 projects had no use. Its search looked only for names that exist, so this rule can give fewer.
- `tests/EndToEnd/install.sh` runs the command in a new Laravel application.
- 1,000 Blade and 1,000 PHP files take less than 2 seconds and 128 MB, as the design asks (5 runs, median, environment recorded).
- A file name and an expression with a line break, an escape sequence, a leading `::error::` and a `##[error]` are printed on one line each. No line of the output starts with `::`, also after spaces, or holds `##[`.

## Tests

Unit tests for the rule on unused packages, with one case for each condition, one for a package with several prefixes, and two for `paths`: with fewer folders than the default, and with a folder that the default leaves out. Testbench tests for the output, and one test that fails on any network request or written file.

## Dependencies

[S-102](S-102-blade-extractors.md), [S-119](S-119-missed-php-forms.md), [S-120](S-120-scanned-folders.md) and [S-121](S-121-icon-sets.md). Before the views are read, nearly every package would look unused.

## Open questions

- Is the rule for an unused package right? Of two mistakes it prefers the harmless one: a package without a use can be missing from the list.
- How much does the output show? The median project uses 23 icons, one in ten more than 121. Proposal: each icon with the number of its places, and every place with `-v`.
- Is a machine-readable form needed, such as `--json`? Proposal: not in the first release.
