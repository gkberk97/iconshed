# S-104: `FilamentEnum` extractor

**Goal:** turn `Heroicon::OutlinedHome` and `Heroicon::Home` into blade-icons names.

## Scope

- Recognise cases of `Filament\Support\Icons\Heroicon` in `*.php`, and in `*.blade.php`, as in `:icon="Heroicon::OutlinedHome"`. A view in other letter case, such as `menu.Blade.php`, is read once as each, as a PHP file with its Blade comments included, as in [S-102](S-102-blade-extractors.md); the scanner removes the names found twice.
- Every name that PHP resolves to the enum counts, whatever its form and wherever it stands, since outside an icon call no other extractor would report it: resolve the name by PHP's rules, with the namespace and the imports that hold at that place, instead of matching a list of forms. The forms include:
  - an import of the enum or of a namespace above it, each also with an alias or in a group, as in `use Filament\Support\Icons as I;` and `I\Heroicon::Home`;
  - the fully qualified name, and the same name without the leading `\` in a file without a namespace, which is every Blade view;
  - a name relative to the namespace of the file, with or without `namespace\`;
  - each of these in a file with several namespaces.
- What follows the `::` of the enum decides the result: a known case gives its icon names, `class` gives nothing, and everything else, such as `from(`, `tryFrom(`, `cases()` and `{$x}`, gives a dynamic usage. A name without a `(` that the enum data does not know, such as a case of a newer Filament, gives a warning too.
- In a file with a syntax error an import can be cut short or swallowed by a string, so there every `::` that does not follow the enum and is not followed by `class` gives a dynamic usage, whatever stands before it: it can be an alias of the enum. That is usages too many, only in broken files, as with the arguments in S-103. When [S-112](S-112-text-scan-fallback.md) is built, the names its text scan gives for the same `::` are reported next to the dynamic usage, since the class can be another one.
- `Heroicon::OutlinedStar` gives `heroicon-o-star`.
- A solid case gives every size variant, because Filament picks one from the context.
- Enum data is generated from the Filament source, so Filament is not a runtime dependency.
- S-103 reports every `X::NAME` that is a result of an icon call as dynamic, also a case of the enum. With this card a known case of the enum, in every form this extractor recognises, is a known result there, so that an icon call does not give a dynamic usage in addition. In a file with a syntax error no argument is known (S-103), so there the dynamic usage stays. On the 60 projects this removes 25 dynamic usages that S-103 gives.
- Out of scope: `FilamentIcon::resolve` aliases (v0.2).

## Finding for the open decision

Checked in the Filament source on 2026-12-18 (`packages/support/src/Icons/Heroicon.php`, `getIconForSize()`, same on branches `4.x` and `5.x`):

| Icon size | Name for `Heroicon::Star` |
| --- | --- |
| ExtraSmall, Small | `heroicon-c-star` |
| Medium | `heroicon-m-star` |
| Large, ExtraLarge, TwoExtraLarge | `heroicon-s-star` |

Proposal: a solid case expands to the `c`, `m` and `s` names. Outlined cases always give one `o` name.

## Acceptance criteria

- Every enum case maps to the name Filament itself produces.
- Another class called `Heroicon` is not matched, in PHP and in Blade files.
- Each form of the scope gives the icon names both in `['icon' => ...]` and in `->icon(...)`, there without a dynamic usage in addition.
- A file with a syntax error and `->icon(Heroicon::OutlinedHome); )` gives `heroicon-o-home` and the dynamic usage of the call. Once [S-111](S-111-broken-icon-arguments.md) or [S-112](S-112-text-scan-fallback.md) is built, each word `Heroicon` in a broken file gives another one, also in the criteria below.
- In a Blade file, each form that a view can hold gives the icon names in `:icon="..."`, those through `@use` of the enum and of a namespace above it included.
- An unknown case of the enum gives a dynamic usage and a warning with file and line, not a crash.
- A file with `use Filament\Support\Icons\Heroicon as H` cut short by a syntax error and `['icon' => H::OutlinedHome]` gives a dynamic usage; so do `H::from($x)` and `H::NoSuchCase` there, and `H::class` gives none.
- `Heroicon::from($x)`, `Heroicon::tryFrom($x)`, `Heroicon::cases()` and `Heroicon::{$x}` are reported as dynamic, without a warning; `Heroicon::class` is not reported.

## Tests

Unit tests per import form, including each `@use` form; a data test over all generated cases.

## Dependencies

S-101.

## Decisions

- **Blade files are included** (owner, 2026-12-20). The 30-project sample in [S-102](S-102-blade-extractors.md) has no such bound attribute, but a missed name could be pruned. The tokenizer sees Blade code as plain HTML, so this part needs another way to find the names. The name of the enum is resolved as in a PHP file without a namespace, with the `use` statements of the file and any form of `@use` that Laravel accepts, each also for a namespace above the enum:
  - `@use('Filament\Support\Icons\Heroicon')`, also without quotes or with a leading backslash;
  - an alias as second argument, `@use('Filament\Support\Icons\Heroicon', 'H')`, or in the string, `'Filament\Support\Icons\Heroicon as H'`;
  - a group, `@use('Filament\Support\Icons\{Heroicon, IconSize}')`.

## Open questions

- Approve the `c`, `m`, `s` expansion? It writes three files per solid case.
- How is the data kept current: a CI job against the latest Filament (as the design's risk table suggests) or a manual script?
