# S-116: Mark warnings that mean an incomplete scan

**Goal:** a command can tell that a scan did not see all code, so that it never treats an icon as unused, or a project as in order, on the strength of a file it could not read.

The owner decided on 2026-12-24 that pruning stops while a file could not be scanned, and dropped [S-111](S-111-broken-icon-arguments.md) and [S-112](S-112-text-scan-fallback.md) on that basis. The rule does not exist in the code yet: `ScanWarning` has only a file, a message and a line. This card comes before [S-102](S-102-blade-extractors.md), which adds more warnings, and must be done before the commands phase, which adds `--prune`.

## Scope

- `ScanWarning` gets a kind, an enum with one value for each reason, such as a syntax error or a file above 512 KB. Each value says whether it can hide a used icon. A command can then tell two warnings on one path apart without reading the message. `ScanResult` says whether the scan is complete.
- **In doubt, incomplete.** A warning counts as harmless only if it cannot hide a used icon. One warning that covers several cases, such as the finder's for an entry without access, a broken link or a pipe, takes the effect of the worst of them.
- **Source file:** a file whose name ends in `.php` in any letter case, Blade views included. The finder decides this by the name alone. [S-105](S-105-annotation-custom-extractors.md) adds the other files its extractors read, so the definition stays in one place that a later card can extend.
- A link to a file outside the project has two values of the enum: one for a source file, incomplete, and one for another file, harmless, such as `logo.png`. That holds only where the scan knows that the path is a file. A broken link or an entry without access can stand for a directory with views, so it stays incomplete whatever its name; the project removes the link or accepts the path (see the open questions).
- Every warning the code gives on 2026-12-24, with the proposed effect: "incomplete" marks the scan as incomplete, "harmless" does not. The four warnings this card adds, below the table, are incomplete too:

| Warning | Given by | Effect on the scan |
| --- | --- | --- |
| File or directory could not be read, or the file changed during the scan | finder, reader | incomplete |
| Entry that is not a readable file or directory (no access, broken link, pipe) | finder | incomplete |
| File above 512 KB | reader, `PhpString` | incomplete |
| File skipped for memory | `PhpString` | incomplete |
| Syntax error, also in a file up to 8 KB that was scanned: a stray quote or comment can hide a call from the tokenizer | `PhpString` | incomplete |
| Short open tags the scan did not read as code | `PhpString` | incomplete |
| Configured path that is empty, absolute or outside the project, in an excluded directory, or missing | finder | incomplete, see the open questions |
| Linked directory, inside the project or not | finder | incomplete, see the open questions |
| Linked file that leads outside the project | finder, reader | two values: incomplete for a source file, see the open questions; harmless for another file |
| Path that is not a regular file when it is read | reader | incomplete, see the open questions |
| File that is not valid UTF-8 but was scanned | scanner | harmless: the extractors may not rely on valid UTF-8 (S-101); a file in UTF-16 gets the warning below too |

- For every extractor, those of later cards too: a pattern that PCRE gives up on must not lose usages silently. It gives a warning that marks the scan as incomplete, also where it gives a dynamic usage in its place: by the design a dynamic usage stops pruning only while the allowlist is empty. The warning is given where the pattern fails, for every pattern in `src/Core/Scanning/`, and not where a usage is made: today a failure mostly gives a dynamic usage without a warning, as for `"bi-\x78"` or `'bi-y'`, but it can also give nothing, as for `'bi-y'` in `->icon('bi-y' === $b ? 'x' : 'y')`. A failure of the encoding check is reported as incomplete too, not as invalid UTF-8.
- An empty list of paths, and each configured path in which the scan finds no source file, gives a warning that marks the scan as incomplete, also when other paths have files: an empty directory such as a submodule that was not checked out, or one with only excluded folders. Today each gives no files and no warning, so the icons used there would look unused. For a path that is empty on purpose, see the open questions.
- A source file with a zero byte gives a warning that marks the scan as incomplete. In UTF-16 a zero byte stands between the letters, so no name can be found, and without a byte order mark such a file is valid UTF-8 and gives no warning today.
- A source file that no extractor supports, and a file whose name ends in `.blade.php` in any letter case in a scan whose extractors do not read its Blade code, marks the scan as incomplete. The mark ends by itself once they do. How the scanner knows this is an open question. One warning for the scan names the first such file and their number, instead of one for each. Today the scanner skips such a file without a warning. `PhpString` supports `menu.Blade.php` and reads it as PHP, without seeing its Blade code.
- An ADR records the rule for the commands, since `docs/design.md` has none.
- Out of scope: the commands themselves.

## Acceptance criteria

- Each warning in the table has its own value and the effect given there, and a test for each checks it.
- A `ScanWarning` cannot be made without a kind, so a later extractor has to choose one.
- A link `logo.png` to a file outside the project leaves the scan complete; a link `Menu.php` to one does not.
- A UTF-16 file, with and without a byte order mark, gives an incomplete scan; a file with one Latin-1 `é` in a comment leaves it complete.
- With only `PhpString`, a scan that finds `home.blade.php` or `menu.Blade.php` is incomplete, with one warning also for several such files.
- A broken file with `$x = 'oops; $a->icon('heroicon-o-home');` gives an incomplete scan.
- A scan that found a source file in each configured path and has no warnings is complete. One with an empty list of paths is incomplete and has a warning, and so is one with a filled and an empty directory.
- With `pcre.backtrack_limit` set so low that the pattern in question fails (0 fails them all; at 1 the one for getters still works with JIT), `PhpString` itself gives the warning for `"bi-\x78"`, for `'bi-y'`, for `->icon('bi-y' === $b ? 'x' : 'y')` and for `$a->getIcon($b)`. The test calls the extractor directly, because the encoding check of the scanner fails at the same limit and would hide a missing warning.
- The usages found do not change.

## Tests

One case for each warning in the tests of the class that gives it, and tests of `ScanResult` for a complete and an incomplete scan.

## Dependencies

S-103.

## Open questions

- How does the scanner know that a Blade view was read for all its icons? `Extractor::supports()` is not enough: `PhpString` supports `menu.Blade.php` without reading its Blade code, and the extractors of S-104 and S-105 will support Blade views but find only their own forms. To be answered with the design of this card.
- Is the proposed effect right for the rows of the table that point here? They are certain to block a project that has such a path or link on purpose, until its config or the link is changed. Proposal: yes, since each can hide a used icon.
- What about a configured path that is empty on purpose? The design's default paths are `app/`, `resources/views/`, `routes/` and `config/`, and an application without views would never get a complete scan. Who set a path cannot be told, since publishing the config copies the defaults into the project. Proposal: no exception; the project removes the path from its config or accepts it as in the next question.
- What about an empty directory below a configured path, such as a submodule `packages/admin` that was not checked out, next to a filled `packages/shop`? The configured path has source files, so the rule above does not notice it. Proposal: an empty submodule listed in `.gitmodules` marks the scan as incomplete; other empty directories do not.
- How does a project accept a path that can never be scanned completely, such as a code template with `class {{ name }}` or a PHP file with `<?mso-application x?>`? Without a way out, `--prune` refuses there for good, although the warnings say to check the icons by hand. The same goes for a linked directory whose target is scanned under its own path, a broken link, and an empty configured path. Proposal: a config key for accepted paths, designed in the commands phase and named in the ADR. It has to meet two conditions: a new problem on an accepted path blocks again, also one of the same kind after the file changed, and accepting a directory does not accept the files in it.
- Does one name in the allowlist, from `keep` or from an `icons:` annotation, still lift the block of all dynamic usages? By the design `--prune` refuses on them only while the allowlist is empty, so adding the icons of one accepted file to `keep` would also let every other dynamic usage pass, and icons reached only through these could be deleted. Proposal: both protect the names they list and lift no block; each dynamic usage is accepted on its own, by an annotation next to it. S-105 builds that annotation if the owner agrees. This changes `docs/design.md` and needs the owner's approval.
- What do `check` and `sync` do after an incomplete scan? An icon used only in such a file is not found: `check` would pass although its SVG is missing, or call its SVG unused. The exit codes 0-3 of the design have no case for this. Proposal: `check` does not pass and reports no icon as unused; `sync` downloads what it found and shows the warnings.
