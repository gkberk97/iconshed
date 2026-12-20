# S-102: `BladeComponent` and `BladeDirective` extractors

**Goal:** find icons written as Blade components, `@svg` and `svg()`.

## Scope

- `BladeComponent`: `<x-heroicon-o-home />`, `<x-icon name="lucide:house" />` in `*.blade.php`.
- `BladeDirective`: `@svg('heroicon-o-home')` and `svg('...')` in `*.blade.php` and `*.php`.
- Dynamic forms are reported, not resolved: `:name="$icon"`, `name="{{ $icon }}"`, `@svg($icon)`.
- Out of scope: rendering, the library component itself.

## Finding: icon names in other Blade strings

No planned extractor sees a name such as `<x-filament::button icon="heroicon-o-home">` or `['icon' => 'heroicon-o-home']` in a Blade file: `PhpString` covers only plain PHP files. In a random sample of 30 measured projects (2026-12-20, the seven sets' prefixes, counted with regular expressions):

- 356 of 551 quoted names in Blade files stand outside `svg()`: 199 in attributes, 157 elsewhere.
- 175 of 1,200 names (distinct per project), in 14 of the 30 projects, appear only there. They would be missed.

## Acceptance criteria

- No missed static icon and every dynamic usage reported in the card's fixtures. The 20-project targets (0 missed, at most 1 false per project, 100% of dynamic usages reported) are measured in the validation phase.
- `name` is found wherever it stands among the attributes (Unicon regression).
- Attributes spread over several lines work; the reported line is where the tag starts.
- Usages inside Blade comments are not counted.

## Tests

Unit tests per form, including the three known Unicon regressions, single and double quotes, opening and closing tags, and `<x-` components that are not icons.

## Dependencies

S-101; the prefix list from S-103.

## Open questions

- The design uses `<x-icon name="lucide:house" />` in the extractor table but `<x-iconify>` as the working name of the library component. Proposal: recognise both, and take the component name from one constant.
- Who finds the names above? Proposal: a third extractor in this card, `BladeString`, for quoted known-prefix names in `*.blade.php`. It skips names that `BladeDirective` or `BladeComponent` already report, so no usage is listed twice, and reports a fragment such as `'heroicon-o-'` as dynamic. This adds a row to the extractor table in the design, so it needs the owner's approval and an ADR. The ADR also states that `PhpString` does not read Blade files, which the design's `*.php` leaves open.
- Is an icon inside `@if (false)` or similar counted? Proposal: yes; the scan does not evaluate code.
