# AGENTS.md

Rules for any coding agent (and human) working on **iconshed**. `CLAUDE.md` imports this file; keep project rules here, not there.

## Project

iconshed is an open-source Laravel package: use any Iconify icon by name, write only the icons the project actually uses into the repository as SVG, and remove the rest. It scans Blade, PHP and Filament code, keeps an `icons.lock.json`, and never touches the network in production.

- **Source of truth:** `docs/design.md`. If code, a card or a request conflicts with it, stop and raise it; do not silently diverge. Changes to the design are proposed to the owner and recorded in `docs/adr/`.
- **Status:** pre-release. Current phase and work items live in `docs/sprints/`.
- **Owner:** Gökberk. Talk to him in Turkish; write code, comments, commit messages and docs in English.

## How we work

1. **Design and measure before building.** A feature starts from the design doc and a sprint card with acceptance criteria. A performance claim needs a measurement (5 runs, median, environment recorded); no guessed numbers in code comments, docs or README.
2. **Priorities, in order:** security, correctness, readability, performance (when measured), brevity. When two options compete, decide by this order and say why. Prefer writing a small, well-tested piece ourselves over pulling in a dependency for convenience. Every new dependency needs a one-line justification in the PR or card.
3. **One sprint card at a time.** Work only inside the current card's scope. Anything else you notice goes into a new card or a note to the owner.
4. **Verify library APIs, do not recall them.** Check current docs (Context7 or official docs) for Laravel, blade-icons, Filament, Iconify, Testbench, Pint and PHPStan before using an API or stating a version.
5. **Ask before irreversible or outward-facing actions:** pushing, tagging, releasing, publishing to Packagist or crates.io, opening issues or PRs, changing repository settings, deleting files outside the working tree.

## Architecture rules

- **Dependencies point inwards.** `src/Laravel/` may use `src/Core/`, never the other way round.
- **Validate at the boundary, trust inside.** Config, lock file JSON, Iconify responses and command arguments are validated once and turned into typed values; raw arrays do not travel through the core.
- **Side effects at the edge.** Scanning, resolving and diffing are pure; file system, network and clock access are injected.
- **No early abstraction.** Extract a shared abstraction at the third repetition, not before.

- **Core vs. adapter.** `src/Core/` holds scanning, name resolution, diffing, the lock file and the downloader contract, with no `Illuminate\*` dependency, so the logic stays portable and maps cleanly to the Rust crate. `src/Laravel/` holds the service provider, Artisan commands, the Blade component and config.
- **Shared spec.** `spec/` (lock file JSON Schema, set-name mappings, annotation syntax, corpus fixtures) is shared with the future Rust crate. A change to the lock format updates the schema, bumps the lock `version` and adds a migration note.
- **Network only in `sync`.** Production code paths never make HTTP requests unless the user explicitly enables it in config. Library-mode downloads at render time run only in the local environment.
- **Never delete what we did not write.** `--prune` acts only on files recorded in the lock file, refuses when unresolved dynamic usages exist without an allowlist, and never runs non-interactively without `--force`.
- **One bad file never stops a run.** Unreadable or malformed files become warnings with file and line; exit codes follow the design doc (0-3).

## Code standards (PHP)

- PHP 8.2+, `declare(strict_types=1);` in every file.
- `final` classes by default; `readonly` value objects for scan results and lock entries; no mutable static state.
- Constructor injection; no facades or global helpers inside `src/Core/`.
- Full parameter, property and return types; no `mixed` without a reason in a comment.
- `composer check` runs every local check: Composer file, Pint, PHPStan/Larastan, architecture rules, dependencies and tests. It must pass before a push and in CI. `composer format` fixes the formatting; `composer hooks` runs the check before each push.
- `tests/EndToEnd/install.sh` installs the last commit into a new Laravel application. It needs the network, so it runs in CI and not in `composer check`. Run it after changing `composer.json`, `.gitattributes`, the service provider or the config.
- Do not add a PHPStan baseline. Architecture rules live in `tests/Architecture/`; change them only with a card or ADR.
- Names say what they do (`FilamentEnumExtractor`, not `Helper`). Comments explain why, not what.
- Booleans start with `is`, `has`, `can` or `should`; functions start with a verb; units go in the name (`timeoutSeconds`).
- Use enums instead of groups of boolean flags. Name constants; no magic values.
- Size limits: function body 40 lines, 4 parameters, 3 levels of nesting, 300 lines per file (tests excluded). Split when exceeded. `SizeLimitsRule` enforces this for `src/`.
- No dead code, no commented-out code. A `TODO` names its card: `TODO(S-101): ...`.
- Any exception to these rules, including a PHPStan ignore, has the narrowest scope and a comment: `// standards-exception(<rule>): <reason>, <card or ADR>`.

### Errors

- Expected failures (unreadable file, icon missing at the source, unresolved usage) are typed results. Exceptions are for programmer errors and broken invariants.
- Never swallow an error: an empty `catch` needs a comment with the reason.
- User-facing messages name the file and line and say what to do; they do not contain stack traces or secrets.

### Dependencies

- Licenses: MIT, Apache-2.0, BSD, ISC or Zlib. No GPL or AGPL.
- Maintained, and clean in `composer audit`. Maintained means a release, or changes by its maintainers that are more than routine updates, within the last 12 months, and not abandoned or archived.
- Works with every PHP and Laravel version in the CI matrix, also when it is only a development dependency.
- Do not add a package for something we can write in about 50 lines.

## Testing

- Every extractor case has a unit test, including the known Unicon regressions: a view with no icons, `name` not being the first attribute, `name="{{ $icon }}"`.
- Every behaviour change comes with a test. Write the failing test first, then the fix.
- Test names describe the behaviour: `test_reports_dynamic_name_as_unresolved`.
- Tests are deterministic: no network, fixed clock, fixed order. Cover every branch in `src/Core/`; a coverage percentage is not a goal.
- Never weaken, skip or delete a test to make a build pass.
- Never report a check as passed unless it was run.
- HTTP is always faked (`Http::fake`, `Http::preventStrayRequests`); tests never reach Iconify.
- The corpus (`research/`, `spec/` fixtures) is a regression suite: a change in scan output must be reviewed, not just re-snapshotted.
- CI matrix: PHP 8.2-8.4 × Laravel 11-13 on Ubuntu, plus at least one Windows job.

## Environment

- Develop and benchmark on the WSL Linux file system, not under `/mnt/c`.
- Benchmarks: same machine, 5 runs, report the median and the environment (CPU, PHP version, OPcache on/off). Numbers published in the README come from GitHub Actions.

## Git

- Conventional Commits, lowercase, no scope: `feat: add php string extractor`.
- Commits are authored by the owner's identity configured in git. Do not add AI attribution lines (`Co-Authored-By`, `Generated with ...`) to commits or PR descriptions.
- One branch and one PR per card, named after it: `s-101-extractor-contract`. Aim for at most 400 changed lines.
- Merge a pull request only with the owner's approval, when the check `CI passed` is green and CodeRabbit has approved the latest commit ([ADR-0006](docs/adr/0006-protected-main-branch.md)). A local pass does not replace CI: it covers one PHP version and the newest packages.
- CodeRabbit does not start on its own in this repository. Finish the independent review, push every fix, then comment `@coderabbitai review` on the pull request. Reviews are limited (one an hour on 2026-12-20): if the limit is reached, wait instead of asking again.
- Read the whole CodeRabbit review, not only the inline comments, and also its summary comment: it holds the architecture findings and says when the approval is withheld. Check each finding against the code. Fix the valid ones. Answer the others with the reason. Mention `@coderabbitai` in every answer, since it does not process one without it, and read its reply. The agent may resolve a thread when CodeRabbit has withdrawn the finding or accepted the reason; threads without agreement are left for the owner. An open thread blocks the merge.
- Small, single-purpose commits; never mix formatting-only changes with logic changes.
- Never commit secrets, local paths or `research/` changes unrelated to the current card.
