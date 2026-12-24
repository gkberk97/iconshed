# S-116: Mark warnings that mean an incomplete scan

**Goal:** a command can tell that a scan did not see all code, so that it never treats an icon as unused, or a project as in order, on the strength of a file it could not read.

The owner decided on 2026-12-24 that pruning stops while a file could not be scanned, and dropped [S-111](S-111-broken-icon-arguments.md) and [S-112](S-112-text-scan-fallback.md) on that basis. The rule does not exist in the code yet: `ScanWarning` has only a file, a message and a line. This card comes before [S-102](S-102-blade-extractors.md), which adds more warnings, and must be done before the commands phase, which adds `--prune`.

## Scope

- `ScanWarning` gets a kind, an enum, that tells a warning that can hide a used icon from one that cannot. `ScanResult` says whether the scan is complete.
- Every existing warning gets its kind. These mean an incomplete scan:
  - a file or directory that could not be read, or that changed during the scan;
  - a file above 512 KB, or one skipped for memory;
  - a file with a syntax error, also one up to 8 KB that was scanned: a stray quote or comment can hide a call from the tokenizer;
  - a file with short open tags that the scan did not read as code.
- An ADR records the rule for the commands, since `docs/design.md` has none.
- Out of scope: the commands themselves.

## Acceptance criteria

- Each warning of the finder, the reader, the scanner and `PhpString` has a kind, and a test for each checks it.
- A broken file with `$x = 'oops; $a->icon('heroicon-o-home');` gives an incomplete scan.
- A scan without warnings is complete.
- Which usages are found, and the text of the warnings, do not change.

## Tests

One case for each warning in the tests of the class that gives it, and tests of `ScanResult` for a complete and an incomplete scan.

## Dependencies

S-103.

## Open questions

- Do these mean an incomplete scan too: a skipped link to outside the project, a configured path that is missing, a file that is not a regular file, and a file that is not valid UTF-8 but was scanned?
- What do `check` and `sync` do after an incomplete scan? An icon used only in such a file is not found: `check` would pass although its SVG is missing, or call its SVG unused. The exit codes 0-3 of the design have no case for this. Proposal: `check` does not pass and reports no icon as unused; `sync` downloads what it found and shows the warnings.
