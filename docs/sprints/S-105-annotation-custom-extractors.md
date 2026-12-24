# S-105: `Annotation` and `Custom` extractors

**Goal:** let developers declare icons the scan cannot see, and support projects with their own icon helpers (14% of those measured).

## Scope

- `Annotation`: `{{-- icons: lucide:sun lucide:moon --}}` in Blade and `// icons: ...` in PHP. The syntax is documented in `spec/`, since the Rust crate shares it.
- `Custom`: patterns from config, for example `@icon('lock')`, with the files they apply to.
- Results record where they came from, so the lock file can store the reason `annotation`.
- Every file these extractors read counts as a source file for the rules of [S-116](S-116-incomplete-scan-warnings.md), and no other file is opened for them.
- Out of scope: the `keep` list, which is read from config and not scanned.

## Acceptance criteria

- One annotation can list several icons, separated by whitespace; each gets its own result.
- An invalid name in an annotation is a warning with file and line. It marks the scan as incomplete ([S-116](S-116-incomplete-scan-warnings.md)): the developer declared an icon that the scan cannot see, and its name is lost.
- A pattern that PCRE gives up on while it reads a file gives a warning with the file that marks the scan as incomplete.
- An invalid custom pattern fails with a message naming the config key, before the scan starts.
- A custom call with a variable argument is reported as dynamic.
- With a custom pattern for `*.vue`, a link `Menu.vue` to a file outside the project marks the scan as incomplete, and a configured path with only `.vue` files gives no warning.
- A 600 KB image in a scanned folder gives no warning.

## Tests

Unit tests: one and several icons, multi-line Blade comment, `#` and `/* */` comments, ordinary comments containing the word "icons", custom pattern with and without a prefix, invalid pattern.

## Dependencies

S-101; the warning kinds of S-116.

## Open questions

- Does an annotation next to a dynamic usage also accept that usage for `--prune`? S-116 asks the owner whether each dynamic usage is accepted this way instead of by `keep`. If so, this card defines what "next to" means and records in the result which usage was accepted, with criteria for both. To be answered before this card starts.
- Which files does `Annotation` read? The design says all, so the scan would open every image, and a large one would mark it as incomplete. Proposal: PHP and Blade files, and those a custom pattern names. This changes `docs/design.md` and needs the owner's approval.
- Custom pattern format: a full regular expression, or a simple form such as `@icon(*)`? Proposal: the simple form. It is safer, because a badly written expression cannot hang the scan.
- Config key name and shape; the design leaves the format of the config file open.
- Are `#` and `/* */` comments allowed as annotations? The design shows only `//`.
