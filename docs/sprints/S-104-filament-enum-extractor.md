# S-104: `FilamentEnum` extractor

**Goal:** turn `Heroicon::OutlinedHome` and `Heroicon::Home` into blade-icons names.

## Scope

- Recognise cases of `Filament\Support\Icons\Heroicon` in `*.php`, including imports with an alias and fully qualified names, and in `*.blade.php`, as in `:icon="Heroicon::OutlinedHome"`.
- `Heroicon::OutlinedStar` gives `heroicon-o-star`.
- A solid case gives every size variant, because Filament picks one from the context.
- Enum data is generated from the Filament source, so Filament is not a runtime dependency.
- Out of scope: `FilamentIcon::resolve` aliases (v0.2), and names relative to the namespace of the file, such as `namespace\Icons\Heroicon::Home`, which only code in Filament's own namespace can use. `PhpString` reports those as dynamic in an icon call.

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
- An unknown case is a warning with file and line, not a crash.
- `Heroicon::from($x)` and `Heroicon::{$x}` are reported as dynamic.

## Tests

Unit tests per import form, including each `@use` form; a data test over all generated cases.

## Dependencies

S-101.

## Decisions

- **Blade files are included** (owner, 2026-12-20). The 30-project sample in [S-102](S-102-blade-extractors.md) has no such bound attribute, but a missed name could be pruned. The tokenizer sees Blade code as plain HTML, so this part needs another way to find the names. The enum is recognised by a `use` statement in the file, the fully qualified name, or any form of `@use` that Laravel accepts:
  - `@use('Filament\Support\Icons\Heroicon')`, also without quotes or with a leading backslash;
  - an alias as second argument, `@use('Filament\Support\Icons\Heroicon', 'H')`, or in the string, `'Filament\Support\Icons\Heroicon as H'`;
  - a group, `@use('Filament\Support\Icons\{Heroicon, IconSize}')`.

## Open questions

- Approve the `c`, `m`, `s` expansion? It writes three files per solid case.
- How is the data kept current: a CI job against the latest Filament (as the design's risk table suggests) or a manual script?
