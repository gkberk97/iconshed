# Sprint cards

The work for the first release, `icons:list` and `icons:check`. Its scope is decided in [ADR-0007](../adr/0007-first-release-scope.md), and the [design document](../design.md) (in Turkish) describes the whole. A card names the [known findings](../known-findings.md) it settles: the finding holds the evidence, the card the work.

A **proposed** card waits for the owner's approval. What neither an ADR nor the card itself names as decided is a proposal, also outside "Open questions". The open questions, and any decision of the owner that the card would change, need an answer before the work starts.

## First release, in this order

| Card | Title | Depends on | Status |
| --- | --- | --- | --- |
| [S-107](S-107-corpus-tests.md) | The 60 projects as a repeatable measurement | - | proposed, next |
| [S-118](S-118-simpler-php-extractor.md) | A simpler `PhpString` extractor | S-107 | proposed |
| [S-119](S-119-missed-php-forms.md) | Icon forms that PHP files still hide | S-107, S-118 | proposed |
| [S-102](S-102-blade-extractors.md) | Icons in Blade views | S-107, S-118, S-119 | proposed |
| [S-120](S-120-scanned-folders.md) | Scan the whole project | S-107, S-102 | proposed |
| [S-121](S-121-icon-sets.md) | Icon sets of the running application | - | proposed |
| [S-122](S-122-icons-list.md) | The command `icons:list` | S-102, S-119, S-120, S-121 | proposed |
| [S-123](S-123-icons-check.md) | The command `icons:check` | S-122 | proposed |
| [S-108](S-108-lowest-versions-ci.md) | Test the real lowest Laravel 12 and 13 versions | - | proposed |
| [S-124](S-124-first-release.md) | First release | all above | proposed |

Why this order: S-107 shows what each later change does in real projects. S-118 comes before S-119 and S-102, because both build on the extractor. S-108 and S-121 need no other card and can move forward.

## Waiting for `sync`

The first design also wrote the used icons into the project and deleted the others. After the first release the owner decides whether that follows, and in which form. Findings F-24 to F-33 come first: some of them change these cards.

| Card | Title | Depends on | Status |
| --- | --- | --- | --- |
| [S-105](S-105-annotation-custom-extractors.md) | `Annotation` and `Custom` extractors | S-116 | waits for `sync` |
| [S-106](S-106-lock-file.md) | Lock file reading, writing and validation | - | waits for `sync` |
| [S-116](S-116-incomplete-scan-warnings.md) | Mark warnings that mean an incomplete scan | - | waits for `sync` |

## Done

| Card | Title | Depends on | Status |
| --- | --- | --- | --- |
| [S-101](S-101-extractor-contract.md) | Extractor contract, result object and file discovery | - | done, PR #1 |
| [S-103](S-103-php-string-extractor.md) | Known prefixes and `PhpString` extractor | S-101 | done, PR #10 |
| [S-109](S-109-static-analysis.md) | Local static analysis and architecture checks | - | done, PR #6 |
| [S-110](S-110-system-checks.md) | Checks for the package as a whole | S-109 | done, PR #7 |
| [S-114](S-114-link-swap-check.md) | Check links again when a file is read | S-103 | done, PR #10 |
| [S-117](S-117-small-fixes.md) | Small fixes in the scanner, the tests and CI | - | done, PR #14 |

Laravel 11 support was added without a card ([ADR-0003](../adr/0003-support-laravel-11.md), PR #2).

A number that is missing here belonged to a card that was dropped or never opened. It is not used again; Git keeps the text of the dropped cards.
