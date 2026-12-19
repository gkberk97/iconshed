# S-101: Extractor contract, result object and file discovery

**Goal:** one contract every extractor follows, and a scanner that feeds files to it.

## Scope

- `src/Core/`: extractor interface, `readonly` result object (icon name, file, line, exact or dynamic), warning object, scanner.
- A dynamic result has no icon name, only the source expression, file and line.
- File discovery from the configured paths. `vendor/`, `node_modules/` and `storage/` are always excluded, at any depth.
- Out of scope: any concrete extractor, name resolution.

## Acceptance criteria

- An unreadable or malformed file becomes a warning with its path; the scan continues.
- A configured path that does not exist becomes a warning; the scan continues.
- A file without icons yields an empty result, not an error (Unicon regression).
- Reported paths are relative to the project root with forward slashes on every platform.
- Results have a stable order, so repeated scans are identical.
- Nothing in `src/Core/` depends on `Illuminate\*`, and a test enforces it.

## Tests

Unit tests with a fake extractor: empty file, unreadable file, invalid UTF-8, excluded directories, CRLF line numbers, missing configured path.

## Dependencies

None.

## Open questions

None. Decided on 2026-12-19: a configured path that does not exist is a warning.
