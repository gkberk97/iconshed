# Known findings

Two reviews on 2026-12-24 read the design, the cards, the code and the documents of `main` at 889c20f. After them, `icons:list` and `icons:check` were tried as a prototype on 60 real projects. This list holds what is still open. A finding holds the evidence; the card named behind its number holds the work and the questions for the owner. What the owner has decided is in [ADR-0007](adr/0007-first-release-scope.md) and marked "Decided" here.

- The pull request that settles a finding names its number and removes it from this list. A new finding gets the next free number, and no number is used twice.
- Security problems do not belong here before they are fixed. Tell the owner in private; a form for that on GitHub comes with S-124 (F-23).
- "The 60 projects" are those of [S-103](sprints/S-103-php-string-extractor.md): 57 applications and 3 packages. "The research projects" are the 582 projects in [`research/`](../research/README.md) that call icons by name, 567 without copies.
- Not covered: Windows and macOS, and icon names that stand only in a database.

## First release: finding icons

- **F-01 (high, [S-120](sprints/S-120-scanned-folders.md)): The default folders miss icons.** 136 names in 7 of 57 applications stand only in modules, themes, seeders or language files, and the scan does not say so. Decided: the scan covers the whole project.
- **F-02 (medium, [S-119](sprints/S-119-missed-php-forms.md) and [S-102](sprints/S-102-blade-extractors.md)): Some forms are missed without a sign.** For these forms, which real projects use, there is neither a name nor a dynamic usage:
  - names in the components of Mary UI: `tabler.plus` for `tabler-plus` (in at least 14 of the 23 repositories in `research/` with Mary UI) and `o-key` for `heroicon-o-key` (in about 20 of them);
  - a name from a variable or an enum in `svg()` or Filament's `generate_icon_html()`, as in `svg($record->icon)` (10 places in the PHP files of 3 of the 60 projects);
  - a stored name that `.=` completes, as in `$route['icon'] .= '-fill';` (1 of the 60 projects);
  - a case of another icon enum outside an icon call, as in `['icon' => Phosphor::ChartBarLight]` or returned by `getIcon()` (about 160 uses, nearly all in 2 of the 60 projects);
  - `<x-dynamic-component :component="$icon" />` (about 30 places in 8 of the 60 projects);
  - Blade code in a PHP string (7 places in 4 of the 60 projects).
- **F-03 (medium, [S-102](sprints/S-102-blade-extractors.md)): One extractor for each spelling does not fit views.** The first plan had three extractors that have to share rules, checks and duplicates. A prototype with one extractor, which turns a view into PHP code of the same length, found every icon name in 4,908 views that Laravel's own compiler finds.
- **F-04 (medium, [S-121](sprints/S-121-icon-sets.md)): The prefix data covers seven icon sets.** The 60 projects use at least 41 set packages with 45 prefixes, and `spec/icon-prefixes.json` has nine prefixes. An icon of any other set gives no sign.
- **F-05 (high, [S-122](sprints/S-122-icons-list.md)): "Unused" is easily said wrongly.** The trial could check 139 set packages that the projects require themselves. 28 of them, in 15 of the 60 projects, had no icon in use. A first count that used only the names found by the scan said 44.
- **F-06 (high, [S-123](sprints/S-123-icons-check.md)): `icons:check` can raise false alarms.** In the trial it called 14 names broken. Seven were. The other seven were names in one project that `.=` completes, so only their first part was found, such as `ri-home-2`. Decided: only a certain case counts as broken.
- **F-07 (high, [S-123](sprints/S-123-icons-check.md)): A project cannot accept a result.** About half of the research projects have dynamic usages, so with `--strict` one that cannot be avoided fails the check for good.
- **F-08 (medium, [S-119](sprints/S-119-missed-php-forms.md)): A case of Filament's `Heroicon` counts as dynamic.** There are 25 in icon calls in 3 of the 60 projects, and `--strict` would fail on them.
- **F-09 (low, [S-122](sprints/S-122-icons-list.md)): Results hold raw text of the scanned files.** File names and expressions can contain line breaks and control characters, and GitHub Actions reads `::error::` at the start of a line and `##[error]` anywhere in a line as a command.
- **F-10 (medium, [S-117](sprints/S-117-small-fixes.md)): `memory_limit=1.5G` stops every scan.** PHP runs with this value, but `ini_parse_quantity()` in `MemoryBudget` warns about it, and Laravel turns the warning into an exception.

## First release: size of the scanner

- **F-11 (high, [S-118](sprints/S-118-simpler-php-extractor.md)): Much of the extractor serves forms that do not occur.** Nine versions of it were compared, from the first commit to today's. All find the same 7,551 usages in the 60 projects. A version with 644 instead of 1,437 lines (`src/Core/Scanning/Php/` and `KnownPrefixes`) finds them too and reports 6 more dynamic usages. These are ternaries of two plain names, whose rule S-118 keeps. Decided: no code for forms that do not occur.
- **F-12 (medium, [S-118](sprints/S-118-simpler-php-extractor.md)): Files with a syntax error cost more than they give.** Scanning them up to 8 KB takes about 85 lines and 38 tests and finds nothing in the 60 projects. A small file of closing brackets can also take far more memory than the check reserves, which can end the run.
- **F-13 (low, [S-118](sprints/S-118-simpler-php-extractor.md)): Three things are done twice.** The reader and the extractor both check the 512 KB limit, every PHP file is tokenized twice, and the finder and the reader both check where a link leads.

## First release: tests and CI

- **F-15 (medium, [S-107](sprints/S-107-corpus-tests.md)): The 60 projects are not recorded here.** Nearly every number about the scanner rests on them, but the repository has neither their list with commits nor the script that reads them.
- **F-16 (medium, [S-117](sprints/S-117-small-fixes.md)): Tests and CI overlook some faults.**
  - `test_reports_a_string_whose_escapes_exceed_the_limits_of_pcre` fails in the official images of PHP 8.2 and 8.3.
  - PHP 8.5 and 8.6 run in no job, although `composer.json` allows both. Only a thread-safe build notices when `SourceFinder` no longer clears the realpath cache.
  - PHPUnit passes when `src/` raises a deprecation or a notice, or prints something.
  - Three exemptions in `composer-dependency-analyser.php` are meant for `tests/` but also hold for `src/`.
  - Two tests fail when PHPUnit runs as root, and two others when the temporary directory lies behind a link.
  - No test covers the 512 KB bound of the reader, a project in `/`, the time for nested code, and publishing the config on Laravel 11. In 14 places of the extractor a change that hides an icon or stops the scan passes all tests ([S-118](sprints/S-118-simpler-php-extractor.md)).
  - Eight data sets in `brokenFiles()` test code that was removed on 2026-12-23.
  - Nothing checks the rules of `AGENTS.md` on network, clock, static state and reasons for PHPStan ignores.
- **F-17 (low, [S-117](sprints/S-117-small-fixes.md)): CI downloads every package in every run.** Four of the eight failed runs were refused downloads (HTTP 429), all within 15 minutes, and no job has a time limit.
- **F-18 (low, [S-117](sprints/S-117-small-fixes.md)): New Composer packages are installed on the day they appear.** Dependabot waits seven days for Actions, but nothing waits for the Composer packages that run in every check.

## First release: package, documents and release

- **F-19 (low, [S-120](sprints/S-120-scanned-folders.md)): The config has settings that this release does not need.** `api`, `download` and `keep` belong to downloading and deleting. A nested key also gets no default once a project has published the file, because Laravel merges only the first level.
- **F-22 (low, [S-117](sprints/S-117-small-fixes.md) and [S-118](sprints/S-118-simpler-php-extractor.md)): Three rules of the project are not followed everywhere.**
  - Six warnings do not say what to do: five of `SourceFinder` and one of `FilesystemSourceReader`.
  - 29 of 104 methods do not start with a verb, and seven that return a bool lack `is`, `has`, `can` or `should`.
  - The documentation test looks for unknown cards and ADRs only in the Markdown files of the root, `docs/`, `src/` and `config/`. S-103 mixes its rules with their history, so that they are hard to find.
- **F-23 (medium, [S-124](sprints/S-124-first-release.md)): Steps before the first tag.** Version tags, releases and reports of security problems have no settings yet, and nothing makes sure that the installation test ran on the commit that gets the tag. Decided: only the owner creates version tags.

## With `sync`

"The first design" is the [design as it stood until 2026-12-24](https://github.com/gkberk97/iconshed/blob/889c20ff2f11179f20652228bc90f5b43e195c94/docs/design.md). Decide F-24 to F-33 together, starting with F-24 and F-25: accepted one by one, some of the proposals cancel each other out.

- **F-24 (critical): Who owns an icon set.** The first design enters each used set in `config/blade-icons.php`. While a package that registers the same prefix is installed, every page then fails. In 319 of the 582 research projects another package, such as Filament or Mary UI, requires Heroicons, so it cannot be removed. Every page also fails when the folder of a set is missing. Proposal: register the sets at run time, after all packages, only for free prefixes and existing folders, and leave a set alone that another package requires. Tried in an application with Filament 5.
- **F-25 (high): Where the SVG files come from.** Iconify's files are not those of the packages: 2,880 of 2,888 Font Awesome 7 icons have another canvas. 173 of 296 Iconify sets, Lucide included, have no version, so one lock file does not always give the same SVGs. Proposal: copy the used files from the installed packages, which become development dependencies. Iconify and the library mode come later.
- **F-26 (high): When a file may be deleted.** In the first design a single entry in the allowlist lifts the block of all dynamic usages. Proposal: delete a file only if its name stands in no text file of the project. [S-116](sprints/S-116-incomplete-scan-warnings.md) then only has to mark files that could not be read, which changes the decision of the owner of 2026-12-24 that stands there. The command also has to check that a terminal is there before it asks, because without one `Laravel\Prompts\confirm()` answers yes. The largest deletion is `composer remove` itself: in 4 of the 44 sample projects that could remove a set package, names of icons in use are put together at run time or chosen by people. So iconshed should say for each set package whether it can go.
- **F-27 (high): The lock file.** `spec/lock.schema.json` accepts paths outside the project, such as `../../x.svg`, and requires a version, which Iconify does not give for Lucide. No rule exists for several cases, such as a used file without an entry, an entry without its file, an edited file that is no longer used, and an older format. Proposal: derive the path from the checked name, keep a hash, and never overwrite or delete a file that was edited by hand. [S-106](sprints/S-106-lock-file.md) comes after F-24 and F-25.
- **F-28 (high): What an SVG file may hold.** An SVG file can hold more than a drawing, and the first design has no rule for that. Proposal: refuse a file that is not a plain drawing, when writing and in `icons:check`, and never clean one.
- **F-29 (medium): A missing icon is an error page.** The first design promises a fallback icon and a log entry in production. For tags such as `<x-heroicon-o-home />` Laravel throws, and `@svg` and `svg()` throw unless blade-icons has a fallback, which logs nothing. Proposal: limit the promise to a component of our own, and name `icons:check` in CI as the protection.
- **F-30 (high): The package becomes a production dependency.** Once it registers sets, an installation with `--dev` works everywhere but in production. After `icons:cache` the tag of a new icon, such as `<x-lucide-house />`, fails until `icons:clear`. Class and size from the config of a set package are lost when the package goes. Proposal: say in the README that it belongs in `require`, warn when it registers sets as a development dependency, clear the cache after writing, and take over the settings.
- **F-31 (medium): Names between blade-icons and Iconify.** This matters only if Iconify is a source. 126 of 296 Iconify prefixes have a dash, which blade-icons cannot find. Names depend on the set package and its major version. Iconify returns an alias under the name of its parent and leaves out default sizes. Proposal: rules as data in `spec/`, and no class for each set.
- **F-32 (high): Downloading while a page renders.** Requests that run at the same time overwrite each other's lock file, and an icon known only from rendering looks unused. The first design also says that only `sync` uses the network. Proposal: only `sync` writes files. Leave the library mode out until somebody asks for it.
- **F-33 (medium): Names without a source, and licences.** A name that the source does not have stays an error for good. Proposal: the list of accepted names of S-123. The planned `LICENSES.md` lacks the notices that MIT and ISC ask for, and nothing warns about sets under the GPL or for non-commercial use only.
- **F-34 (low, [S-105](sprints/S-105-annotation-custom-extractors.md)): Patterns of a project's own.** None of the 60 projects needs the `Custom` patterns. Proposal: leave them out until a project asks.

## With the Laravel Rust crate

- **F-35 (low): What the two packages can share.** The views of Laravel Rust are MiniJinja templates, where `{{-- icons: ... --}}` is a syntax error. Its configuration is typed code, and each scanner reads its own language, so they cannot share corpus tests. Proposal: share the lock file format, the name data and the text of a note without its comment marks. No work on this before the crate is planned.

## Looked at and fine

- `src/Core/` without Laravel, the link check of [S-114](sprints/S-114-link-swap-check.md), and the protection of `main` in [ADR-0006](adr/0006-protected-main-branch.md).
- The rules of ADR-0002 for `vendor/`, `node_modules/` and `storage/`, and reading all strings of a view (ADR-0004).
- Counting a closure as dynamic (S-103), and no second scan of files that cannot be read as PHP.
