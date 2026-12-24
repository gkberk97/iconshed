# S-111: Icon arguments in files with a syntax error

**Dropped by the owner on 2026-12-24.** This card was about icon calls of a broken file that still report nothing, such as `$a->icon(,[`, `$a->icon $name);` and `$a icon($name);`. Such a file already gets a warning, and pruning stops while a file could not be scanned completely ([sprint README](README.md), "Pruning after an incomplete scan"), so a call lost there cannot lead to a deleted icon. One file in the 60 projects of [S-103](S-103-php-string-extractor.md) has a syntax error. The number is not used again.

## Scope

None.

## Acceptance criteria

None.

## Tests

None.

## Dependencies

S-103.

## Open questions

None.
