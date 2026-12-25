# S-118: A simpler `PhpString` extractor

**Goal:** the PHP extractor holds only the rules that real projects need, before views and commands build on it.

Settles F-11, F-12, F-13 and F-16 of the [known findings](../known-findings.md), and the points of F-22 about method names and about S-103.

## Scope

- **An ADR first.** It changes decisions of the owner of 2026-12-21 and 2026-12-23 in [S-103](S-103-php-string-extractor.md), so it needs the owner's approval. It lists the rules that go and those that stay, and weighs our own reading of PHP's tokens against nikic/php-parser.
- **One rule at a time,** each in its own commit with the comparison of [S-107](S-107-corpus-tests.md). The largest candidates are the known icon arguments (`KnownResults`), names in brackets that a concatenation continues (`ContinuedGroups`), escapes in strings (`StringEscapes`) and the `sprintf` patterns of `KnownPrefixes`.
- **What stays in any case:** a plain string, and a ternary whose results are plain strings or `null`, are not dynamic. S-102 needs that for bound attributes. The escapes that PHP reads in a double-quoted string are still read, also with a capital `\X41`.
- A file with a syntax error gives a warning and is not scanned, whatever its size.
- The 512 KB limit stands in `SourceFile` alone, the tokens of the syntax check are used for the scan, and only the reader checks where a link leads. A link to a file outside the project then gives a warning only if the scan reads such a file: `Menu.php` does, `logo.png` no longer. That changes [ADR-0002](../adr/0002-excluded-directories.md) and the design, so the ADR of this card names both.
- S-102 can use the name rule `IconCalls::isIconName` and the checks that run before a file is tokenized. Both are private today.
- The rules that remain are written down once, short and without their history, in place of the decisions in S-103.

## Acceptance criteria

- In the 60 projects no icon name and no dynamic usage is lost, and no usage becomes dynamic. The trial version, 644 lines instead of 1,437, lost nothing either. It lacks the rule for ternaries, so six usages became dynamic.
- What the package no longer finds because a rule is gone, such as a pattern of `sprintf`, becomes a known limit in the [README](../../README.md).
- Every place where a change can hide an icon or stop the scan without failing a test is gone or has a test. The reviews found 14: in `IconCalls` two in `hasIconName()` and one each in `nameAt()` and `isIconName()`; in `PhpTokens` two in `matchPairs()` and one each in `splitAtCommas()` and `takeOpening()`; and `KnownPrefixes::FORMAT`, `KnownResults::hasInMatch()`, `StringEscapes::inSingleQuotes()`, `ImportedLiterals::findImported()`, `ContinuedGroups::endOfElement()` and `StringTexts::heredocText()`.
- Time and memory are measured again and replace the tables in S-103.

## Tests

The tests of the rules that stay do not change. A test goes only together with its rule, and the commit names it.

## Dependencies

S-107.

## Open questions

- Our own reading of the tokens, or nikic/php-parser? Proposal: our own. The parser gives the same results in the 60 projects, but takes two to three times the memory for dense files. It would be a new package for few projects: 56 of the 60 already have it through `laravel/tinker`.
- 29 methods do not start with a verb, as `AGENTS.md` asks. Proposal: allow a name such as `lineAt()` for a method that only returns something, and give the seven methods that return a bool `is`, `has`, `can` or `should`.
- Four classes silence PHP's warnings with the same handler: `SourceFinder`, `FilesystemSourceReader`, `PhpStringExtractor` and `MemoryBudget`. Proposal: one helper, since `AGENTS.md` asks for it at the third repetition. The handler also hides deprecations and notices of our own code from the tests (F-16).
