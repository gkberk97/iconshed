# S-116: Mark warnings that mean an incomplete scan

**Goal:** a command can tell that a scan did not see all code, so that it never treats an icon as unused, or a project as in order, on the strength of a file it could not read.

The owner decided on 2026-12-24 that pruning stops while a file could not be scanned, and dropped [S-111](S-111-broken-icon-arguments.md) and [S-112](S-112-text-scan-fallback.md) on that basis. The rule does not exist in the code yet: `ScanWarning` has only a file, a message and a line. This card comes before [S-102](S-102-blade-extractors.md), which adds more warnings, and must be done before the commands phase, which adds `--prune`.

## Scope

- `ScanWarning` gets a kind, an enum, that tells a warning that can hide a used icon from one that cannot. `ScanResult` says whether the scan is complete.
- **In doubt, incomplete.** A warning counts as harmless only if it cannot hide a used icon. One warning that covers several cases, such as the finder's for an entry without access, a broken link or a pipe, takes the kind of the worst of them.
- Every warning the code gives on 2026-12-24, with the proposed kind. The two warnings this card adds, below the table, are incomplete too:

| Warning | Given by | Kind |
| --- | --- | --- |
| File or directory could not be read, or the file changed during the scan | finder, reader | incomplete |
| Entry that is not a readable file or directory (no access, broken link, pipe) | finder | incomplete |
| File above 512 KB | reader, `PhpString` | incomplete |
| File skipped for memory | `PhpString` | incomplete |
| Syntax error, also in a file up to 8 KB that was scanned: a stray quote or comment can hide a call from the tokenizer | `PhpString` | incomplete |
| Short open tags the scan did not read as code | `PhpString` | incomplete |
| Configured path that is empty, absolute or outside the project, in an excluded directory, or missing | finder | incomplete, see the open questions |
| Linked directory, inside the project or not | finder | incomplete, see the open questions |
| Linked file that leads outside the project | finder, reader | incomplete, see the open questions |
| Path that is not a regular file when it is read | reader | incomplete, see the open questions |
| File that is not valid UTF-8 but was scanned | scanner | incomplete, see the open questions |

- For every extractor, those of later cards too: a pattern that PCRE gives up on must not lose usages silently. It gives a warning that marks the scan as incomplete, also where it gives a dynamic usage in its place: by the design a dynamic usage stops pruning only while the allowlist is empty. S-103 gives only the dynamic usage for a string whose escapes PCRE cannot read, and for a text whose `sprintf` conversions it cannot judge, so this card adds the warning there.
- An empty list of paths gives a warning that marks the scan as incomplete. Today it gives no files and no warning, so every icon would look unused.
- An ADR records the rule for the commands, since `docs/design.md` has none.
- Out of scope: the commands themselves.

## Acceptance criteria

- Each warning in the table has its kind, and a test for each checks it.
- A `ScanWarning` cannot be made without a kind, so a later extractor has to choose one.
- A broken file with `$x = 'oops; $a->icon('heroicon-o-home');` gives an incomplete scan.
- A scan of at least one path without warnings is complete; one with an empty list of paths is incomplete and has a warning.
- With `pcre.backtrack_limit` set so low that the escapes of a string cannot be read, the scan is incomplete.
- The usages found do not change.

## Tests

One case for each warning in the tests of the class that gives it, and tests of `ScanResult` for a complete and an incomplete scan.

## Dependencies

S-103.

## Open questions

- Is the proposed kind right for the last five rows of the table? They are certain to block a project that has such a path or link on purpose, until its config or the link is changed. Proposal: yes, since each can hide a used icon.
- How does a project accept a file that can never be scanned completely, such as a code template with `class {{ name }}` or a PHP file with `<?mso-application x?>`? Without a way out, `--prune` refuses there for good, although the warnings say to check the icons by hand. Proposal: a config key that lists such files; their warnings no longer block, and the icons they use go into `keep`. The commands phase builds it, and the ADR names it.
- Does one name in `keep` still lift the block of all dynamic usages? By the design `--prune` refuses on them only while the allowlist is empty, so adding the icons of one accepted file to `keep` would also let every other dynamic usage pass, and icons reached only through these could be deleted. Proposal: `keep` protects names and lifts no block; each dynamic usage is accepted on its own, by an annotation next to it. This changes `docs/design.md` and needs the owner's approval.
- What do `check` and `sync` do after an incomplete scan? An icon used only in such a file is not found: `check` would pass although its SVG is missing, or call its SVG unused. The exit codes 0-3 of the design have no case for this. Proposal: `check` does not pass and reports no icon as unused; `sync` downloads what it found and shows the warnings.
