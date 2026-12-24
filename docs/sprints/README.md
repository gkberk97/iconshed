# Sprint cards: core phase

25 December 2026 - 7 January 2027. Source: [design document](../design.md). A **proposed** card waits for the owner's approval of its open questions; parts already decided are in the ADRs.

| Card | Title | Depends on | Status |
| --- | --- | --- | --- |
| [S-101](S-101-extractor-contract.md) | Extractor contract, result object and file discovery | - | done, PR #1 |
| [S-102](S-102-blade-extractors.md) | `BladeComponent`, `BladeDirective` and `BladeString` extractors | S-101, S-103 (prefix list), S-116 | proposed |
| [S-103](S-103-php-string-extractor.md) | Known prefixes and `PhpString` extractor | S-101 | done, PR #10 |
| [S-104](S-104-filament-enum-extractor.md) | `FilamentEnum` extractor | S-101, S-116 | proposed |
| [S-105](S-105-annotation-custom-extractors.md) | `Annotation` and `Custom` extractors | S-101, S-116 | proposed |
| [S-106](S-106-lock-file.md) | Lock file reading, writing and validation | - | proposed |
| [S-107](S-107-corpus-tests.md) | Corpus test setup | S-101 to pin results; selection can start earlier | proposed |
| [S-108](S-108-lowest-versions-ci.md) | Test the real lowest Laravel 12 and 13 versions | - | proposed |
| [S-109](S-109-static-analysis.md) | Local static analysis and architecture checks | - | done, PR #6 |
| [S-110](S-110-system-checks.md) | Checks for the package as a whole | S-109 | done, PR #7 |
| [S-111](S-111-broken-icon-arguments.md) | Icon arguments in files with a syntax error | S-103 | dropped, the warning is enough |
| [S-112](S-112-text-scan-fallback.md) | Text scan for files the tokenizer cannot read | S-103 | dropped, the warning is enough |
| [S-113](S-113-guarded-class-constants.md) | Constants of a class behind a guard | S-103 | dropped, no constant is known |
| [S-114](S-114-link-swap-check.md) | Check links again when a file is read | S-103 | done, PR #10 |
| [S-116](S-116-incomplete-scan-warnings.md) | Mark warnings that mean an incomplete scan | S-103 | proposed, next |

The number after S-114 was planned for a card that was not opened and is not used again; its subject is the known limit in [S-103](S-103-php-string-extractor.md).

Suggested order: S-101, S-109, S-103, S-116, S-102, S-104, S-105. S-116, S-102 and S-104 must be done before the commands phase, and S-105 too if the owner accepts the proposal of S-116: until S-102, no extractor reads Blade files, so every project with views has an incomplete scan, and S-105 brings the annotations that S-116 proposes for accepting a dynamic usage. Until S-104, S-103 reports a case of Filament's `Heroicon` enum in an icon call as dynamic, and no extractor reports one elsewhere, as in `['icon' => Heroicon::Home]`. S-106, S-108 and the selection part of S-107 are independent and can run alongside.

## Changes from the split in the handoff

- **File discovery is part of S-101.** Included paths, excluded directories and "a bad file becomes a warning" had no card.
- **S-103 comes before S-102.** `<x-heroicon-o-home />` can only be told apart from an ordinary component by a known prefix.

## Not covered by any card

The per-set mapping from blade-icons names to Iconify names (`heroicon-o-home` to `heroicons:home`) is needed by the downloader. It is proposed for the commands phase; S-103 only creates the prefix data.

Laravel 11 support was added outside the cards (PR #2, [ADR-0003](../adr/0003-support-laravel-11.md)).

Questions for the commands phase, found while reviewing S-101 and planning S-103:

- **Pruning after an incomplete scan.** An unreadable file, a skipped link or a missing path can hide a used icon, and so can a file skipped because it is too large or could need more memory than is left, a PHP file with short open tags that the scan did not read as code, and any file with a syntax error, where a stray quote or comment can hide a call from the tokenizer. The design has no rule for this. Decided by the owner on 2026-12-24: `--prune` refuses while a file could not be scanned completely; no second scan tries to read such a file ([S-112](S-112-text-scan-fallback.md)). [S-116](S-116-incomplete-scan-warnings.md) marks these warnings and holds what is still open: some kinds, how a project accepts such a path or a dynamic usage, and what `check` and `sync` do.
- **Names the scan misses without a warning.** `$i = 'bi-up'; $i . '-fill'` outside an icon call, a prefix that is put together or comes from a variable, such as `'bi' . '-' . $n` or `"{$set}-home"`, placeholders such as `'bi-{n}'`, and Blade code in PHP strings (below). Proposal: settle these open questions of [S-103](S-103-php-string-extractor.md) and [S-102](S-102-blade-extractors.md) before `--prune` is released.
- **Absolute paths in config.** The scanner accepts only paths relative to the project, so `app_path()` gives a warning. Should the Laravel adapter convert them?
- **Prefixes of installed set packages.** Set packages register themselves with the blade-icons `Factory`, so their prefixes are not in the `blade-icons` config, where the design looks for them. `Factory::all()` lists them but is marked `@internal`. Should the adapter use it, or read each set's own config, such as `blade-heroicons.prefix`? Fixed data from `spec/` is not enough, because a project can change the prefix.
- **The project's own sets.** A prefix from a set the project made itself is an icon, but must not be downloaded from Iconify or reported as missing.

Question for S-102, found while measuring S-103:

- **Blade code in PHP strings.** A heredoc such as `Blade::render(<<<'BLADE' ... icon="tabler-plus" ... BLADE)` contains icons that no extractor finds: 4 quoted names in 2 of 60 projects. An ordinary string such as `Blade::render('<x-heroicon-o-home />')` has the same gap, but no such tag occurs in the PHP files of these projects. The design allows no missed icon. Proposal: `BladeString` and `BladeComponent` also read the strings of PHP files, heredocs included.

Work the commands phase must include, decided in [ADR-0005](../adr/0005-prefix-list-fallback.md):

- Build the prefix list: the sets in use, or the seven sets in `spec/` if there are none.
- Add a config key for further sets, and let `sync` and `check` warn about names with the prefix of one of the seven sets that is not in the list.
- Remove the `export-ignore` of the prefix data in `.gitattributes`, so that the released package contains it.

A test on a macOS machine, decided by the owner on 2026-12-21:

- **Links and letter case.** On a case-insensitive volume, an absolute link target spelled with other letter case than the project path may be taken as outside the project, so the linked file is skipped with a warning ([S-103](S-103-php-string-extractor.md)). CI has no macOS runner, so this is unverified. Run the `SourceFinder` tests on a Mac, with such a link, and fix it if the case is real.

Checks the commands phase must add, from [S-110](S-110-system-checks.md):

- Run the commands in `tests/EndToEnd/install.sh` and check their exit codes.
- Test that production makes no network request and that `--prune` deletes only files in the lock file.
- Measure the time and memory targets of the design.
