# S-102: Icons in Blade views

**Goal:** find the icons in Blade views with the rules that already hold for PHP files.

Settles F-03 of the [known findings](../known-findings.md), and the points of F-02 about views, Mary UI and Blade code in PHP strings.

## Scope

- **One extractor for views** instead of three. It reads tags and plain attributes itself. The PHP of a view, in `<?php` tags, `@php` blocks, `{{ }}`, `{!! !!}`, directives and bound attributes, becomes PHP code of the same length, and the PHP extractor reads that. So a rule about strings or icon calls stands in one place, and every line keeps its number. It follows the order of Laravel's compiler: `@verbatim` blocks, then `@php` blocks, then comments. If the owner agrees, an ADR replaces that part of [ADR-0004](../adr/0004-blade-string-extractor.md). Its decision that every quoted name with a known prefix counts stays.
- **Names:** component tags such as `<x-heroicon-o-home />`, `<x-icon name="heroicon-o-home" />`, `@svg()` and `svg()`, attributes such as `icon="heroicon-o-home"`, and strings in the PHP of the view. A case of Filament's `Heroicon`, as in `:icon="Heroicon::OutlinedHome"`, is a used icon as in [S-119](S-119-missed-php-forms.md) (owner, 2026-12-20).
- **Dynamic usages:** icon calls, `svg($icon)` and `@svg($icon)` included; `name` on `<x-icon>`; attributes whose name counts as an icon by the name rule of [S-103](S-103-php-string-extractor.md), such as `:icon="$icon"` and `icon="{{ $icon }}"`; and `<x-dynamic-component>` if its `:component` is a variable, property or array key that counts as an icon by the same rule.
- **Short names of Mary UI:** in a project that requires it, `o-key` counts as `heroicon-o-key` and `tabler.plus` as `tabler-plus`. This holds in every place that S-119 counts as an icon, such as the named argument in `$this->toast(..., icon: 'o-check')`; in attributes that count as an icon; in `icon-right`; and in `name` on `<x-icon>` and `<x-mary-icon>`. Elsewhere `m-4` is a Tailwind class. In the 60 projects all such names stand in views or in Blade code.
- **Blade code in the strings of PHP files,** in ordinary strings and in heredocs. The reviews found 7 places in 4 of the 60 projects.
- Whitespace after the `<`, as in `< x-mary-header`, occurs and is read. Forms that none of the 60 projects has get no code: `<x:icon`, `menu.Blade.php` as the name of a view, attributes without quotes, and `:$icon`. They become known limits in the [README](../../README.md).
- Out of scope: `<x-icon name="lucide:house" />`. blade-icons cannot draw it.

## Finding

A random sample of 30 projects (2026-12-20, prefixes of the seven sets) shows why every string counts: 175 of 1,200 names, in 14 projects, stand only in attributes and arrays of views, where neither a component tag nor `svg()` shows them.

A prototype of the approach read the 4,908 views of the 60 projects. It found the same names as in the code that Laravel's own compiler makes of these views (2,511, counted once for each view), but gave a wrong line for 4% of the usages with a name and for nearly all dynamic ones. The two causes are known, and each is a change of one line: it writes a `;` over the character after a directive, often a line break, and it reports a bound attribute at the token before it.

## Acceptance criteria

- In the views of the 60 projects the names are those that stand in the views compiled by Laravel, apart from the short names of Mary UI. The search of [S-107](S-107-corpus-tests.md) covers the views too, and each name that only one side finds is looked at once.
- Every usage has the line on which it stands: the string with the name, the tag of a component, or the dynamic attribute.
- `name` is found wherever it stands among the attributes, also in a tag over several lines. A view without icons gives an empty result.
- The same usage is reported once. The same name on another line is another usage.
- `heroicon-o-{{ $name }}` is reported as dynamic, also outside an icon attribute.
- `icon="o-key"` gives `heroicon-o-key` in a project with Mary UI and nothing in a project without it. The Laravel adapter decides which one it is, and `src/Core/` gets that as a value.
- A name in a tag, in `svg()` or in an icon attribute is marked as used as an icon, as in S-119.
- A view with broken PHP code gives a warning and does not stop the scan. Its PHP is not read then, as in a PHP file ([S-118](S-118-simpler-php-extractor.md)), but the names in its tags and plain attributes are still found. One view of the 60 projects has such code. Alpine's `:class="{ ... }"` and CSS such as `@media` give no warning.
- A view on which a pattern fails, as at the limits of PCRE, gives a warning. Its icons are not lost without a sign.
- 1,000 Blade and 1,000 PHP files stay below 2 seconds (5 runs, median, environment recorded).

## Tests

Unit tests for each form with single and double quotes, and for components that are not icons. Every test compares lines as well as names. Three cases that another package got wrong: a view without icons, `name` not being the first attribute, and `name="{{ $icon }}"`.

## Dependencies

[S-107](S-107-corpus-tests.md) for the comparison, [S-118](S-118-simpler-php-extractor.md) and [S-119](S-119-missed-php-forms.md) for the shared rules.

## Open questions

- Does the owner agree to one extractor for views instead of the three of ADR-0004?
- Does a name count that stands only in a Blade comment? Proposal: no, as in PHP files. In the 60 projects 3 names stand only there, and one of them does not exist in the installed set, so counting it would give a false alarm.
- Does an icon inside `@if (false)` count? Proposal: yes. The scan does not run code.
