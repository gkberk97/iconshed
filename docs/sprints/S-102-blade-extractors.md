# S-102: `BladeComponent`, `BladeDirective` and `BladeString` extractors

**Goal:** find icons written as Blade components, `@svg` and `svg()`.

## Scope

- `BladeComponent`: `<x-heroicon-o-home />`, `<x-icon name="lucide:house" />` in `*.blade.php`.
- `BladeDirective`: `@svg('heroicon-o-home')` and `svg('...')` in `*.blade.php` and `*.php`.
- `BladeString`: other quoted names with a known prefix in `*.blade.php`, such as `icon="heroicon-o-home"` ([ADR-0004](../adr/0004-blade-string-extractor.md)).
- Dynamic forms are reported, not resolved: `:name="$icon"`, `name="{{ $icon }}"`, `@svg($icon)`.
- Out of scope: rendering, the library component itself.

## Finding: icon names in other Blade strings

This is why `BladeString` was added. The other extractors do not see a name such as `<x-filament::button icon="heroicon-o-home">` or `['icon' => 'heroicon-o-home']` in a Blade file. In a random sample of 30 measured projects (2026-12-20, the seven sets' prefixes, counted with regular expressions):

- 356 of 551 quoted names in Blade files stand outside `svg()`: 199 in attributes, 157 elsewhere.
- 175 of 1,200 names (distinct per project), in 14 of the 30 projects, appear only there. They would have been missed.

## Acceptance criteria

- No missed static icon and every dynamic usage reported in the card's fixtures. The 20-project targets (0 missed, at most 1 false per project, 100% of dynamic usages reported) are measured in the validation phase.
- `name` is found wherever it stands among the attributes (Unicon regression).
- Attributes spread over several lines work; the reported line is where the tag starts.
- Usages inside Blade comments are not counted.
- A usage is reported once, even when two extractors could match it.
- A fragment such as `'heroicon-o-'` is reported as dynamic.

## Tests

Unit tests per form, including the three known Unicon regressions, single and double quotes, opening and closing tags, and `<x-` components that are not icons.

## Dependencies

S-101; the prefix list from S-103.

## Open questions

- The design uses `<x-icon name="lucide:house" />` in the extractor table but `<x-iconify>` as the working name of the library component. Proposal: recognise both, and take the component name from one constant.
- Is an icon inside `@if (false)` or similar counted? Proposal: yes; the scan does not evaluate code.
