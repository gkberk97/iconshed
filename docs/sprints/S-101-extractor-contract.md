# S-101: Extractor contract, result object and file discovery

**Goal:** one contract every extractor follows, and a scanner that feeds files to it.

## Scope

- `src/Core/`: extractor interface, `readonly` result object (icon name, file, line, exact or dynamic), warning object, scanner.
- A dynamic result has no icon name, only the source expression, file and line.
- File discovery from the configured paths. Excluded directories follow [ADR-0002](../adr/0002-excluded-directories.md).
- Out of scope: any concrete extractor, name resolution.

## Acceptance criteria

- An unreadable file becomes a warning with its path; the scan continues.
- A file with invalid UTF-8 becomes a warning and is still scanned, so its icons are not missed.
- A symbolic link to a directory is not followed and becomes a warning.
- A configured path that does not exist becomes a warning; the scan continues.
- A file without icons yields an empty result, not an error (Unicon regression).
- Reported paths are relative to the project root with forward slashes on every platform.
- Results have a stable order, so repeated scans are identical.
- Nothing in `src/Core/` depends on `Illuminate\*`, and a test enforces it.

## Tests

Unit tests with a fake extractor: empty file, unreadable file, invalid UTF-8, excluded directories, CRLF line numbers, missing configured path, overlapping paths, linked directories.

## Dependencies

None.

## Open questions

None. Decided on 2026-12-19: a missing configured path is a warning; invalid UTF-8 is a warning but the file is scanned; linked directories are skipped with a warning; excluded directories as in ADR-0002.
