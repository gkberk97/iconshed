# S-102: `BladeComponent`, `BladeDirective` and `BladeString` extractors

**Goal:** find icons written as Blade components, `@svg`, `svg()` and other strings in Blade files.

## First task: a PHP 8.5 job in CI

Assigned by the owner on 2026-12-21, before the extractor work. Four tests of S-103 run only on PHP 8.5 and are skipped by the whole CI matrix (PHP 8.2-8.4): the pipe `|>` cases, the pipe search in `KnownResults`, and a closure as the value of a class constant. A regression there would pass CI unnoticed.

- Add one job to `.github/workflows/tests.yml`: Ubuntu, PHP 8.5, Laravel 13, `prefer-stable`. Not the whole matrix on 8.5.
- Change the CI matrix line in `AGENTS.md` to say so.
- Before relying on it, check in the `shivammathur/setup-php` docs that the pinned version installs PHP 8.5, and check whether the `CI passed` check lists jobs by name, so that the new job counts.
- Acceptance: the job runs and the four tests are not skipped in it. Locally, PHP 8.5.4 with Laravel 13.48, Testbench 11.5 and PHPUnit 13.4 passes all tests (2026-12-21).

## Scope

- `BladeComponent`: `<x-heroicon-o-home />`, `<x-icon name="lucide:house" />` in `*.blade.php`.
- `BladeDirective`: `@svg('heroicon-o-home')` and `svg('...')` in `*.blade.php` and `*.php`.
- `BladeString`: other quoted names with a known prefix in `*.blade.php`, such as `icon="heroicon-o-home"` ([ADR-0004](../adr/0004-blade-string-extractor.md)).
- `BladeString` also reports dynamic icons: attributes named `icon` or ending in `icon` with a dynamic value, such as `:icon="$icon"` and `icon="{{ $icon }}"`, and icon calls. Which values are dynamic follows the rules in [S-103](S-103-php-string-extractor.md), so `:icon="'heroicon-o-home'"` and `:icon="Heroicon::OutlinedHome"` are not. In a Blade file, Filament's enum is recognised by the forms listed in [S-104](S-104-filament-enum-extractor.md).
- The scanner removes an exact usage with the same file, line and name as an earlier one, because an extractor cannot see the results of the others.
- Dynamic forms are reported, not resolved: `:name="$icon"`, `name="{{ $icon }}"`, `@svg($icon)`.
- Out of scope: rendering, the library component itself.

## Finding: icon names in other Blade strings

This is why `BladeString` was added. The other extractors do not see a name such as `<x-filament::button icon="heroicon-o-home">` or `['icon' => 'heroicon-o-home']` in a Blade file. In a random sample of 30 measured projects (2026-12-20, the seven sets' prefixes, counted with regular expressions):

- 356 of 551 quoted names in Blade files stand outside `svg()`: 199 in attributes, 157 elsewhere.
- 175 of 1,200 names (distinct per project), in 14 of the 30 projects, appear only there. They would have been missed.

Dynamic icons in the same 30 projects that only `BladeString` reports: 147 bound attributes such as `:icon="$icon"` in 11 projects, 7 attributes such as `icon="{{ $icon }}"` in 4 projects, and 1 call such as `->icon($icon)` in a Blade file.

## Acceptance criteria

- No missed static icon and every dynamic usage reported in the card's fixtures. The 20-project targets (0 missed, at most 1 false per project, 100% of dynamic usages reported) are measured in the validation phase.
- `name` is found wherever it stands among the attributes (Unicon regression).
- Attributes spread over several lines work; the reported line is where the icon name is written, or where the tag or call starts if the usage is dynamic. Two extractors then give the same line for the same name.
- Usages inside Blade comments are not counted.
- An exact usage is reported once, even when two extractors could match it. The same name at another place is another usage. This includes `svg('heroicon-o-home')` in a PHP file, which `BladeDirective` and `PhpString` both match. A dynamic usage such as `svg('heroicon-o-'.$name)` can be listed by two extractors; this does not change what `check` and `--prune` decide.
- A fragment such as `'heroicon-o-'` is reported as dynamic.

## Tests

Unit tests per form, including the three known Unicon regressions, single and double quotes, opening and closing tags, and `<x-` components that are not icons. For `BladeString`: an attribute, an array in `@php`, a fragment, a Blade comment, each dynamic form, and a name another extractor also matches.

## Dependencies

S-101; the prefix list from S-103.

## Open questions

- The design uses `<x-icon name="lucide:house" />` in the extractor table but `<x-iconify>` as the working name of the library component. Proposal: recognise both, and take the component name from one constant.
- Is an icon inside `@if (false)` or similar counted? Proposal: yes; the scan does not evaluate code.
