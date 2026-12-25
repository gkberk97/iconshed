# S-116: Mark warnings that mean an incomplete scan

**Waits for `sync`.** The first release deletes nothing, so it does not need the whole list below. If the owner agrees to the proposal in [S-123](S-123-icons-check.md), it only has to tell a warning that means an incomplete scan from a harmless one. Finding F-26 of the [known findings](../known-findings.md) proposes a simpler rule for deleting, which would leave less for this card. Git keeps the longer version of the card, last changed on 2026-12-24.

**Goal:** a command can tell that a scan did not see all code, so that it never treats an icon as unused because of a file it could not read.

Decided by the owner on 2026-12-24: `--prune` refuses while a file could not be scanned completely, and no second scan tries to read such a file as text.

## Scope

- `ScanWarning` gets a kind, an enum with one value for each reason. Each value says whether it can hide a used icon. In doubt it can. `ScanResult` says whether the scan is complete.
- The warnings of today with the proposed effect:

| Warning | Effect on the scan |
| --- | --- |
| File or directory that could not be read, or a file that changed during the scan | incomplete |
| Entry that is not a readable file or directory, such as a broken link or a pipe | incomplete |
| File above 512 KB, or skipped for memory | incomplete |
| Syntax error, or short open tags that were not read as code | incomplete |
| Configured path that is empty, absolute, missing, excluded or outside the project | incomplete |
| Linked directory, or linked file that leads outside the project | incomplete, but harmless for a linked file that no extractor reads, such as `logo.png`. A file named by a `Custom` pattern of [S-105](S-105-annotation-custom-extractors.md) is read |
| File that is not valid UTF-8 but was scanned | harmless |

- New warnings that mark the scan as incomplete: a file that an extractor reads and that holds a zero byte, as in UTF-16, and a pattern that PCRE gives up on. The first release does without the one for the zero byte: none of the 60 projects has such a file, and with PHP's default settings a UTF-16 file runs neither as PHP nor as a Blade view. [S-102](S-102-blade-extractors.md) brings the one for patterns in views. [S-120](S-120-scanned-folders.md) adds two more, which mark it too: an empty list of paths, and a path without any file that an extractor reads.
- An ADR records the rule for the commands. Out of scope: the commands themselves.

## Acceptance criteria

- Every warning has its own kind with the effect above, and a `ScanWarning` cannot be made without one.
- A link `Menu.php` to a file outside the project gives an incomplete scan, a link `logo.png` does not.
- A UTF-16 file gives an incomplete scan, a file with one Latin-1 `é` in a comment does not.
- The usages found do not change.

## Tests

One case for each warning in the tests of the class that gives it, and tests of `ScanResult` for a complete and an incomplete scan.

## Dependencies

None.

## Open questions

- How does a project accept a path that can never be scanned completely, such as a code template with `class {{ name }}`? Proposal: the list in the config that S-123 plans, but with the kind of the problem beside the path. Then a new problem on such a path blocks again, and accepting a directory does not accept the files in it.
- Does one name in `keep` or in an `icons:` annotation lift the block of all dynamic usages, as in the first design? Proposal: no, each protects only the names it lists, and each dynamic usage is accepted on its own, by an annotation next to it ([S-105](S-105-annotation-custom-extractors.md)). F-26 proposes a rule that needs no such block.
- What does `sync` do after an incomplete scan? Proposal: it writes the icons it found and shows the warnings.
