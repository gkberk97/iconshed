# Sprint cards: core phase

25 December 2026 - 7 January 2027. Source: [design document](../design.md). Status of every card: **proposed**, waiting for the owner's approval.

| Card | Title | Depends on |
| --- | --- | --- |
| [S-101](S-101-extractor-contract.md) | Extractor contract, result object and file discovery | - |
| [S-102](S-102-blade-extractors.md) | `BladeComponent` and `BladeDirective` extractors | S-101, S-103 (prefix list) |
| [S-103](S-103-php-string-extractor.md) | Known prefixes and `PhpString` extractor | S-101 |
| [S-104](S-104-filament-enum-extractor.md) | `FilamentEnum` extractor | S-101 |
| [S-105](S-105-annotation-custom-extractors.md) | `Annotation` and `Custom` extractors | S-101 |
| [S-106](S-106-lock-file.md) | Lock file reading, writing and validation | - |
| [S-107](S-107-corpus-tests.md) | Corpus test setup | S-101 to pin results; selection can start earlier |

Suggested order: S-101, S-103, S-102, S-104, S-105. S-106 and the selection part of S-107 are independent and can run alongside.

## Changes from the split in the handoff

- **File discovery is part of S-101.** Included paths, excluded directories and "a bad file becomes a warning" had no card.
- **S-103 comes before S-102.** `<x-heroicon-o-home />` can only be told apart from an ordinary component by a known prefix.

## Not covered by any card

The per-set mapping from blade-icons names to Iconify names (`heroicon-o-home` to `heroicons:home`) is needed by the downloader. It is proposed for the commands phase; S-103 only creates the prefix data.

Two questions for the commands phase, found while reviewing S-101:

- **Pruning after an incomplete scan.** An unreadable file, a skipped link or a missing path can hide a used icon. The design has no rule for this. Proposal: `--prune` refuses while such warnings exist, and `ScanWarning` gets a kind that marks them.
- **Absolute paths in config.** The scanner accepts only paths relative to the project, so `app_path()` gives a warning. Should the Laravel adapter convert them?
