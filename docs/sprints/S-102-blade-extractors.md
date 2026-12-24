# S-102: `BladeComponent`, `BladeDirective` and `BladeString` extractors

**Goal:** find icons written as Blade components, `@svg`, `svg()` and other strings in Blade files.

## First task: a PHP 8.5 job in CI

Assigned by the owner on 2026-12-21, before the extractor work. Some tests of S-103 exist only on PHP 8.5, so the whole CI matrix (PHP 8.2-8.4) never runs them. In `tests/Core/Scanning/Php/PhpIconCallsTest.php`: the pipe `|>` data sets of the dynamic-argument provider and the test `test_a_pipe_outside_the_argument_leaves_it_known` (`#[RequiresPhp]`, reported as skipped). They cover the pipe search in `KnownResults`. A regression there would pass CI unnoticed.

- Add an `include` entry to the test matrix in `.github/workflows/tests.yml`, as for the Windows job: Ubuntu, PHP 8.5, Laravel 13, `prefer-stable`. Not the whole matrix on 8.5. An `include` entry is part of the `tests` job, which `CI passed` already lists in `needs`; a separate job would have to be added there.
- Change the CI matrix line in `AGENTS.md` to say so.
- Before relying on it, check in the `shivammathur/setup-php` docs that the pinned version installs PHP 8.5.
- Acceptance: in the 8.5 job, `test_a_pipe_outside_the_argument_leaves_it_known` runs, and the job runs the extra 8.5 data sets, so it reports 5 more tests than the PHP 8.4 Ubuntu job with the same Laravel version (as of 2026-12-23). Locally, PHP 8.5.4 with Laravel 13.48, Testbench 11.5 and PHPUnit 13.4 passes all tests (2026-12-21).

## Scope

- `BladeComponent`: `<x-heroicon-o-home />`, `<x-icon name="lucide:house" />` in `*.blade.php`. Blade also takes `:` for the first `-` and whitespace after the `<`, as in `<x:icon` and `< x-icon`.
- `BladeDirective`: `@svg('heroicon-o-home')` and `svg('...')` in `*.blade.php` and `*.php`.
- `BladeString`: other quoted names with a known prefix in `*.blade.php`, such as `icon="heroicon-o-home"` ([ADR-0004](../adr/0004-blade-string-extractor.md)).
- `BladeString` also reports dynamic icons: attributes whose name counts as an icon by the name rule of S-103, `IconCalls::isIconName`, so `icon` and `prefix-icon` but not `favicon`, with a dynamic value, such as `:icon="$icon"` and `icon="{{ $icon }}"`, and icon calls. Which values are dynamic follows the rules in [S-103](S-103-php-string-extractor.md), so `:icon="'heroicon-o-home'"` is not, and with S-104 neither is `:icon="Heroicon::OutlinedHome"`. In a Blade file, Filament's enum is recognised by the forms listed in [S-104](S-104-filament-enum-extractor.md).
- The scanner removes an exact usage with the same file, line and name as an earlier one, because an extractor cannot see the results of the others.
- A file whose name ends in `.blade.php` in other letter case, such as `menu.Blade.php`, is read twice: as a Blade file, and as a PHP file by every extractor that reads `*.php` (`PhpString`, `BladeDirective` for `svg()`, and `FilamentEnum` of S-104). Laravel compiles it as Blade only when it finds it by the name of the view, as with `view('menu')` on macOS and Windows, where the case of file names does not count. Opened by its path, as with `View::file()`, it runs as plain PHP on every system. There `{{-- <?php echo svg($name); ?> --}}` is no comment and the call runs. As a PHP file its Blade comments therefore count, which is a usage too many where the file is only used as a view.
- Dynamic forms are reported, not resolved: `:name="$icon"`, `name="{{ $icon }}"`, `@svg($icon)`.
- A view that may not have been read completely gives a warning that marks the scan as incomplete ([S-116](S-116-incomplete-scan-warnings.md)), and the usages found are kept. Which views those are is an open question below, to be answered before the extractors are built.
- Out of scope: rendering, the library component itself.

## Finding: icon names in other Blade strings

This is why `BladeString` was added. The other extractors do not see a name such as `<x-filament::button icon="heroicon-o-home">` or `['icon' => 'heroicon-o-home']` in a Blade file. In a random sample of 30 measured projects (2026-12-20, the seven sets' prefixes, counted with regular expressions):

- 356 of 551 quoted names in Blade files stand outside `svg()`: 199 in attributes, 157 elsewhere.
- 175 of 1,200 names (distinct per project), in 14 of the 30 projects, appear only there. They would have been missed.

Dynamic icons in the same 30 projects that only `BladeString` reports: 147 bound attributes such as `:icon="$icon"` in 11 projects, 7 attributes such as `icon="{{ $icon }}"` in 4 projects, and 1 call such as `->icon($icon)` in a Blade file.

## Acceptance criteria

- No missed static icon and every dynamic usage reported in the card's fixtures. The 20-project targets (0 missed, at most 1 false per project, 100% of dynamic usages reported) are measured in the validation phase.
- `name` is found wherever it stands among the attributes (Unicon regression).
- Attributes spread over several lines work; the reported line is where the string with the icon name starts, as in S-103, or where the name stands in a tag such as `<x-heroicon-o-home />`, or where the tag or call starts if the usage is dynamic. Two extractors then give the same line for the same name.
- Usages inside Blade comments of a Blade file are not counted. Read as a PHP file, `menu.Blade.php` with `{{-- <?php echo svg($name); ?> --}}` gives a dynamic usage.
- An exact usage is reported once, even when two extractors could match it. The same name at another place is another usage. This includes `svg('heroicon-o-home')` in a PHP file, which `BladeDirective` and `PhpString` both match. A dynamic usage such as `svg('heroicon-o-'.$name)` can be listed by two extractors; this does not change what `check` and `--prune` decide.
- `menu.Blade.php` reports the icons of its Blade code.
- A fragment such as `'heroicon-o-'` is reported as dynamic.
- With `PhpString` and the extractors of this card, a view that was read without a warning no longer marks the scan as incomplete, also one named like `menu.Blade.php`.
- A view on which a pattern fails at PCRE's limits gives a warning that marks the scan as incomplete.

## Tests

Unit tests per form, including the three known Unicon regressions, single and double quotes, opening and closing tags, and `<x-` components that are not icons. For `BladeString`: an attribute, an array in `@php`, a fragment, a Blade comment, each dynamic form, and a name another extractor also matches.

## Dependencies

S-101; the prefix list from S-103; the warning kinds of S-116.

## Open questions

- The design uses `<x-icon name="lucide:house" />` in the extractor table but `<x-iconify>` as the working name of the library component. Proposal: recognise both, and take the component name from one constant.
- Do the Blade extractors also read Blade code in the strings of PHP files, in heredocs such as `Blade::render(<<<'BLADE' ... BLADE)` and in ordinary strings such as `Blade::render('<x-heroicon-o-home />')`? S-103 found 4 quoted names in 2 of 60 projects that no extractor finds; no component tag such as `<x-heroicon-o-home />` occurs in their PHP files. Proposal: yes, and settle it before `--prune` is released.
- Is an icon inside `@if (false)` or similar counted? Proposal: yes; the scan does not evaluate code.
- **How are comments and blocks told apart, and when is a view read incompletely?** Found by the reviews of 2026-12-24, checked with `BladeCompiler` of Laravel 13.48; the answer needs a rule for all of these, with a measurement on the views of the 60 projects, and criteria for each:
  - Laravel takes out `@verbatim` blocks first, then `@php` blocks, then comments. In `@php $open = '{{--'; @endphp <x-heroicon-o-home /> {{-- note --}}` the icon is drawn.
  - Its pattern starts a block at any `@php` that is not `@@php` and has an `@endphp` after it, also at `@php($x = 1)`, in a comment or in `info@php.net`. An icon between that and a later `@endphp` must not be lost silently. An icon in a comment around a whole block, as in `{{-- @php echo svg('heroicon-o-home'); @endphp --}}`, must not count.
  - What follows an unclosed `{{--`, `@php` or `@verbatim` is compiled, so its icons count.
  - `<?php ?>` inside `@verbatim` still runs.
  - A stray quote in PHP code of a view can hide a name, as in a PHP file. But Alpine attributes such as `:class="{ 'hidden': ! open }"`, CSS such as `@media (...)` and `@foreach ($a as $b)` are no broken PHP and must give no warning.
  - Broken PHP code in a view needs the 8 KB limit and the memory check of S-103 before it is tokenized.
