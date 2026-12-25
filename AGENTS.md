# AGENTS.md

Rules for any coding agent (and human) working on **iconshed**. `CLAUDE.md` imports this file; keep project rules here, not there.

## Project

iconshed is an open-source Laravel package that finds the icons a project uses in its Blade, PHP and Filament code. The first release has two commands that only read: `icons:list` shows the icons in use and the icon packages without a use, and `icons:check` fails when the code names an icon that does not exist ([ADR-0007](docs/adr/0007-first-release-scope.md)). Today the scanner reads PHP files, and there is no command yet. Writing icons into the project and deleting unused ones (`sync`) is decided after that release.

- **Source of truth:** `docs/design.md`. If code, a card or a request conflicts with it, stop and raise it; do not silently diverge. Changes to the design are proposed to the owner and recorded in `docs/adr/`. Open findings and their evidence stand in `docs/known-findings.md`.
- **Status:** pre-release. Current phase and work items live in `docs/sprints/`.
- **Owner:** Gökberk. Talk to him in Turkish; write code, comments, commit messages and docs in English. `docs/design.md` and `research/README.md` are in Turkish on purpose.

## How we work

1. **Design and measure before building.** A feature starts from the design doc and a sprint card with acceptance criteria. A performance claim needs a measurement (5 runs, median, environment recorded); no guessed numbers in code comments, docs or README.
2. **Priorities, in order:** security, correctness, readability, performance (when measured), brevity. When two options compete, decide by this order and say why. Prefer writing a small, well-tested piece ourselves over pulling in a dependency for convenience. Every new dependency needs a one-line justification in the PR or card.
3. **One sprint card at a time.** Work only inside the current card's scope. Anything else you notice goes into a new card or a note to the owner.
4. **Verify library APIs, do not recall them.** Check current docs (Context7 or official docs) for Laravel, blade-icons, Filament, Iconify, Testbench, Pint and PHPStan before using an API or stating a version.
5. **Ask before irreversible or outward-facing actions:** pushing, tagging, releasing, publishing to Packagist or crates.io, opening issues or PRs, changing repository settings, deleting files outside the working tree.

## Architecture rules

- **Dependencies point inwards.** `src/Laravel/` may use `src/Core/`, never the other way round.
- **Validate at the boundary, trust inside.** Config, command arguments and the sets of blade-icons are validated once and turned into typed values; raw arrays do not travel through the core.
- **Side effects at the edge.** Reading code and comparing results are pure; file system and clock access are injected.
- **No early abstraction.** Extract a shared abstraction at the third repetition, not before.
- **No code for rare forms.** A form that occurs in none of the 60 measured projects gets no code of its own (ADR-0007). It becomes a known limit in the README.
- **Core vs. adapter.** `src/Core/` holds scanning and the comparison with the icon sets, with no `Illuminate\*` dependency, so the logic stays portable. `src/Laravel/` holds the service provider, the config, the access to blade-icons and the Artisan commands.
- **Language-neutral data in `spec/`:** the prefixes of seven icon sets, and a draft of the lock file schema that waits for `sync`.
- **Read only.** The code of the first release makes no network request, and writes and deletes no file. For `sync` these safety rules hold until the owner changes them: production code makes no HTTP request unless the user enables it in the config, nothing is deleted that iconshed did not write, and `--prune` deletes nothing while a dynamic usage is unresolved without an allowlist, while a file could not be scanned completely, or without a terminal unless `--force` is given.
- **One bad file never stops a run.** Unreadable or malformed files become warnings with the file and, where there is one, the line.

## Code standards (PHP)

- PHP 8.2+, `declare(strict_types=1);` in every file.
- `final` classes by default; `readonly` value objects for results; no mutable static state.
- Constructor injection; no facades or global helpers inside `src/Core/`.
- Full parameter, property and return types; no `mixed` without a reason in a comment.
- `composer check` runs every local check: Composer file, Pint, PHPStan/Larastan, architecture rules, dependencies and tests. It must pass before a push and in CI. `composer format` fixes the formatting; `composer hooks` installs a Git hook that runs the check before each push.
- `tests/EndToEnd/install.sh` installs the last commit into a new Laravel application. It needs the network, so it runs in CI and not in `composer check`. Run it after changing `composer.json`, `.gitattributes`, the service provider or the config.
- Do not add a PHPStan baseline. Architecture rules live in `tests/Architecture/`; change them only with a card or ADR.
- Names say what they do (`PhpStringExtractor`, not `Helper`). Comments explain why, not what.
- Booleans start with `is`, `has`, `can` or `should`; functions start with a verb; units go in the name (`timeoutSeconds`).
- Use enums instead of groups of boolean flags. Name constants; no magic values.
- Size limits: function body 40 lines, 4 parameters, 3 levels of nesting, 300 lines per file (tests excluded). Split when exceeded. `SizeLimitsRule` enforces this for `src/`.
- No dead code, no commented-out code. A `TODO` names its card: `TODO(S-101): ...`.
- Any exception to these rules has the narrowest scope and a comment: `// standards-exception(<rule>): <reason>, <card or ADR>`. A PHPStan ignore names its reason where PHPStan looks for it: `// @phpstan-ignore <identifier> (<reason>, <card or ADR>)`.

### Errors

- Expected failures (unreadable file, name without an icon, dynamic usage) are typed results. Exceptions are for programmer errors and broken invariants.
- Never swallow an error: an empty `catch` needs a comment with the reason.
- User-facing messages name the file and line and say what to do; they do not contain stack traces or secrets.

### Dependencies

- Licenses: MIT, Apache-2.0, BSD, ISC or Zlib. No GPL or AGPL.
- Maintained, and clean in `composer audit`. Maintained means a release, or changes by its maintainers that are more than routine updates, within the last 12 months, and not abandoned or archived.
- Works with every PHP and Laravel version in the CI matrix, also when it is only a development dependency.
- Do not add a package for something we can write in about 50 lines.

## Testing

- Every extractor case has a unit test, including three that another package got wrong: a view with no icons, `name` not being the first attribute, `name="{{ $icon }}"`.
- Every behaviour change comes with a test. Write the failing test first, then the fix.
- Test names describe the behaviour: `test_reports_dynamic_name_as_unresolved`.
- Tests are deterministic: no network, fixed clock, fixed order. Cover every branch in `src/Core/`; a coverage percentage is not a goal.
- Never weaken, skip or delete a test to make a build pass.
- Never report a check as passed unless it was run.
- Compare a change to the scanner on the 60 projects of [S-103](docs/sprints/S-103-php-string-extractor.md) before and after, and name in the pull request what changed. The list and the script come into the repository with [S-107](docs/sprints/S-107-corpus-tests.md); until then the owner has them.
- CI matrix: PHP 8.2-8.4 × Laravel 11-13 on Ubuntu, PHP 8.5 and 8.6 with Laravel 13, plus at least one Windows job.

## Environment

- Develop and benchmark on the WSL Linux file system, not under `/mnt/c`.
- Benchmarks: same machine and same files, 5 runs after one warm-up, report the median and the environment (CPU, PHP version, OPcache on/off). Numbers published in the README come from GitHub Actions.

## Git

- Conventional Commits, lowercase, no scope: `feat: add php string extractor`.
- Commits are authored by the owner's identity configured in git. Do not add AI attribution lines (`Co-Authored-By`, `Generated with ...`) to commits or PR descriptions.
- One branch and one PR per card, named after it: `s-101-extractor-contract`. Aim for at most 400 changed lines.
- Merge a pull request only with the owner's approval, when the check `CI passed` is green and CodeRabbit has approved the latest commit ([ADR-0006](docs/adr/0006-protected-main-branch.md)). A local pass does not replace CI: it covers one PHP version and one set of package versions.
- CodeRabbit does not start on its own in this repository. Finish the independent review, push every fix, then comment `@coderabbitai review` on the pull request. Reviews are limited (one an hour on 2026-12-20): if the limit is reached, wait instead of asking again.
- Read the whole CodeRabbit review, not only the inline comments, and also its summary comment: it holds the architecture findings and says when the approval is withheld. Check each finding against the code. Fix the valid ones. Answer the others with the reason. Mention `@coderabbitai` in every answer, since it does not process one without it, and read its reply. The agent may resolve a thread when CodeRabbit has withdrawn the finding or accepted the reason; threads without agreement are left for the owner. An open thread blocks the merge.
- **What a review finding needs,** from any reviewer: a missed form names one of the 60 projects that has it. Until their list is in the repository (S-107), a local reviewer gives an input instead, and the agent looks for it in the 60 projects. A form from another real project or from official documentation becomes a known limit, not code (ADR-0007), and a form without such a source is no finding. Security problems and crashes always count, and so do wrong results in the 60 projects.
- Small, single-purpose commits; never mix formatting-only changes with logic changes.
- Never commit secrets, local paths or `research/` changes unrelated to the current card.
