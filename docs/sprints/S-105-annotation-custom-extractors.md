# S-105: `Annotation` and `Custom` extractors

**Waits for `sync`.** Finding F-34 of the [known findings](../known-findings.md) proposes to leave the `Custom` patterns out until a project asks for them. For the first release, [S-123](S-123-icons-check.md) plans one list in the config for what a project accepts.

**Goal:** let developers declare icons the scan cannot see, and support projects with their own icon helpers.

## Scope

- `Annotation`: `{{-- icons: heroicon-o-sun heroicon-o-moon --}}` in Blade and `// icons: ...` in PHP.
- `Custom`: patterns from config, for example `@icon('lock')`, with the files they apply to.
- Results record where they came from, if the lock file keeps the reason `annotation` ([S-106](S-106-lock-file.md)).
- Out of scope: the `keep` list, which is read from config and not scanned.

## Acceptance criteria

- One annotation can list several icons, separated by whitespace; each gets its own result.
- An invalid name in an annotation is a warning with file and line. It marks the scan as incomplete ([S-116](S-116-incomplete-scan-warnings.md)): the developer declared an icon that the scan cannot see, and its name is lost.
- A pattern that PCRE gives up on while it reads a file gives a warning with the file that marks the scan as incomplete.
- An invalid custom pattern fails with a message naming the config key, before the scan starts.
- A custom call with a variable argument is reported as dynamic.

## Tests

Unit tests: one and several icons, multi-line Blade comment, `#` and `/* */` comments, ordinary comments containing the word "icons", custom pattern with and without a prefix, invalid pattern.

## Dependencies

S-116.

## Open questions

- Does an annotation next to a dynamic usage also accept that usage for `--prune`? If so, this card defines what "next to" means. The same question stands in S-116.
- Which files does `Annotation` read? The first design said all, so the scan would open every image. Proposal: PHP and Blade files, and those a custom pattern names.
- Custom pattern format: a full regular expression, or a simple form such as `@icon(*)`? Proposal: the simple form. A badly written expression cannot hang the scan then.
- Are `#` and `/* */` comments allowed as annotations? The first design shows only `//`.
