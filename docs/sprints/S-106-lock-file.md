# S-106: Lock file reading, writing and validation

**Goal:** read and write `icons.lock.json` safely. Deletion will rely on this file alone.

## Scope

- `readonly` objects in `src/Core/` for the lock file, set and icon entries; an enum for `reason`.
- Reader that validates and reports precise errors; writer with stable output.
- Review `spec/lock.schema.json` from Sprint 0 against the implementation.
- Out of scope: comparing the lock file with the code, pruning, downloading.

## Acceptance criteria

- Reading then writing an unchanged file gives identical bytes.
- Sets and icons are sorted by name, so git diffs stay small.
- A missing file is an empty lock; a malformed file or unknown `version` is an error, never an empty lock.
- `file` cannot leave the project: absolute paths and `..` are rejected. This protects pruning.
- Writing is atomic: an interrupted write leaves the old file intact.
- A hash mismatch can be detected, so hand-edited files are not overwritten later.
- Everything the writer produces passes the JSON Schema.

## Tests

Unit tests: round trip, ordering, each invalid field, path traversal, Windows separators, CRLF input, unknown version.

## Dependencies

None.

## Open questions

- Validating against the schema in tests needs a development dependency such as a JSON Schema validator. Approve one, or keep hand-written checks only?
- Hashes and line endings: if git converts an SVG to CRLF on Windows, its hash changes. Hash normalised content, or document a `.gitattributes` rule?
- The design allows a local Iconify JSON file as a source, but the lock example only shows `"source": "iconify"`. Is another value needed?
