# S-119: Icon forms that PHP files still hide

**Goal:** the forms that real projects use in PHP files are listed, as a name or as a dynamic usage. What stays hidden is a known limit in the [README](../../README.md).

Settles F-08 of the [known findings](../known-findings.md), and the points of F-02 about PHP files. [S-102](S-102-blade-extractors.md) covers those about views, Mary UI and Blade code.

## Scope

- **`svg()` and Filament's `generate_icon_html()` count as icon calls,** so `svg($record->icon)` is dynamic.
- **Also reported as dynamic,** where a variable, property, array key or named argument counts as an icon by the name rule of [S-103](S-103-php-string-extractor.md):
  - `.=` on it, as in `$route['icon'] .= '-fill';`
  - a class constant or enum case given to it, as in `['icon' => Phosphor::ChartBarLight]`, or returned by a method with such a name, also in a ternary or a `match` arm, and here also by a getter such as `getIcon()`.
- **Filament's `Heroicon`:** a case such as `Heroicon::OutlinedHome` is a used icon wherever it stands, and not dynamic. The short class name decides. It is listed as it stands in the code, because the icon of a solid case depends on the size: `Heroicon::Star` gives `heroicon-c-star`, `heroicon-m-star` or `heroicon-s-star`. `IconUsage` gets a third kind for it, beside name and dynamic. Filament requires the Heroicons package, so the case needs no lookup.
- **A name says whether the code uses it as an icon,** in an icon call or at one of the places above. [S-123](S-123-icons-check.md) needs that: any other string with a known prefix, such as `'frequency' => 'bi-weekly'`, may be no icon.
- Out of scope: following values through variables, properties and calls, as in `['icon' => $item->icon]`.

## Acceptance criteria

- In the 60 projects the 25 icon calls whose argument is a single `Heroicon` case are no longer dynamic. The new reports are counted by project. Expected are six for `svg()`, four for `generate_icon_html()`, two for `.=`, and about 160 for constants and enum cases, nearly all in two projects.
- `Heroicon::from($x)` and `Heroicon::{$x}` in an icon call stay dynamic.
- `'icon' => 'bi-house'` and `->icon('bi-house')` are marked as used as an icon, `'frequency' => 'bi-weekly'` is not.

## Tests

Unit tests for each form, at a key, a property, a variable, a named argument and a `return`, and for each counterexample above.

## Dependencies

S-107 for the comparison, S-118 for the extractor.

## Open questions

- May another class named `Heroicon` count too? Proposal: yes. In the 60 projects the short name gives the same result as following all imports. Until 2026-12-25 a separate card planned a full resolver by the owner's decision of 2026-12-20; this would replace it.
