# S-120: Scan the whole project

**Goal:** no icon is missed because its folder is not in a list. Decided by the owner on 2026-12-24 ([ADR-0007](../adr/0007-first-release-scope.md)); the details below are proposals.

Settles F-01 and F-19 of the [known findings](../known-findings.md).

## Scope

- The default of `paths` in `config/iconshed.php` is the whole project. A project can still name folders instead.
- Left out by default, besides the folders of [ADR-0002](../adr/0002-excluded-directories.md): `public/`, `bootstrap/`, `tests/`, hidden folders and files directly in the root. An ADR extends ADR-0002.
- `config/iconshed.php` is never read, also if `paths` names `config`: a name that the project accepts there holds the prefix of its set, whose package would then never be called unused.
- An empty list, and a path without any file that an extractor reads, give a warning that means an incomplete scan ([S-116](S-116-incomplete-scan-warnings.md)). Today `'paths' => []` ends without a sign, and `icons:check` would pass without having read a file.
- `api`, `download` and `keep` leave the config. They belong to downloading and deleting.
- All keys stay flat. Laravel merges only the first level, so a nested key gets no default once a project has published the file.

## Acceptance criteria

- The 136 names that stand only outside today's four folders, in 7 of 57 applications, are found.
- A new Laravel application gives no warning, also after `php artisan optimize` and `php artisan storage:link`.
- A folder that is named in `paths` is scanned even if the default leaves it out. For the folders of ADR-0002 the warning stays.
- The time for a whole project is measured in the 60 projects and stays below the target of the design.

## Tests

`SourceFinderTest` for each folder that is left out. The installation test for the new application, since the config changes.

## Dependencies

[S-107](S-107-corpus-tests.md) for the whole projects, not only `app/` and the views. [S-102](S-102-blade-extractors.md), because many of the 136 names stand in views.

## Open questions

- At which depth do `public/`, `bootstrap/` and `tests/` count? Proposal: `tests/` where it stands beside a `composer.json`, as in the root, in a module and in a package, because names in tests are often made up and could raise a false alarm. A view folder of that name is still read. The other two only in the root. To be checked in the 60 projects.
- Should the Laravel adapter accept absolute paths such as `app_path()` in `paths`? Today they give a warning. Proposal: no, the warning is enough if it says what to write.
