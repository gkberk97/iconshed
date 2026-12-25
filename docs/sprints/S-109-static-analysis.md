# S-109: Local static analysis and architecture checks

**Goal:** one command checks the rules in `AGENTS.md` that a tool can check, with the same result locally and in CI.

Approved by the owner on 2026-12-20.

## Scope

- `composer check` runs, in order: `composer validate`, Pint, PHPStan, the dependency check and the tests.
- PHPStan goes from level 8 to 10, with the strict, deprecation and PHPUnit rules and a dead code check.
- Architecture rules in `tests/Architecture/`: `src/Core/` depends only on PHP and itself, classes are `final`, and the size limits hold for `src/`.
- The nesting limit counts control structures, not `match` or ternaries, and starts again at zero in a closure.
- An optional git hook runs `composer check` before a push. `composer hooks` copies it into the hook folder of the clone, unless another `pre-push` hook is there, and has to run again when `.githooks/pre-push` changes. The hook checks the working tree, not the pushed commits; CI covers that.
- CI runs `composer check` and `composer audit`, and checks the workflow file with zizmor. Actions are pinned to a commit hash.
- Dependabot opens one pull request a month with updates of the pinned actions.
- Out of scope: mutation testing.

## New development dependencies

| Package | Why |
| --- | --- |
| `phpstan/phpstan-strict-rules` | Finds loose comparisons and conditions that are not booleans |
| `phpstan/phpstan-deprecation-rules` | Finds deprecated APIs across the supported Laravel versions |
| `phpstan/phpstan-phpunit` | Understands PHPUnit assertions |
| `shipmonk/dead-code-detector` | Finds unused methods and constants |
| `phpat/phpat` | Layer rules inside PHPStan, with no second tool to run |
| `shipmonk/composer-dependency-analyser` | Finds missing and unused dependencies |

`phpstan/phpstan` was already installed through Larastan and is now listed because our own rule uses it. zizmor runs only in CI and is not a Composer package.

The latest release of `shipmonk/composer-dependency-analyser` is from 2025-11-25. It still counts as maintained (checked on 2026-12-20): 18 commits in the last 12 months, the last one on 2026-12-08, with bug fixes waiting for a release, and 1.7 million downloads a month.

## Tools compared

Checked on Packagist and in the projects' documentation on 2026-12-20.

| Tool | Decision |
| --- | --- |
| Deptrac, PHPArkitect | Not used. phpat covers two layers and runs inside PHPStan. |
| Mago (`mago guard`, linter, analyzer) | Not used. One fast binary, but it would replace Larastan and PHPStan rules we already rely on. |
| `gboquizosanchez/phpstan-code-limits`, `haspadar/phpstan-rules`, `orrison/meliorstan` | Not used. They could check size limits, but need PHP 8.3 or 8.4 and we test on 8.2. `SizeLimitsRule` does it instead. |
| `icanhazstring/composer-unused` with `maglnet/composer-require-checker` | Not used. Together they find unused and undeclared packages, but not development packages used in production code, which `composer-dependency-analyser` also finds. They bring more packages, and they need PHP 8.3 and 8.4. |
| `tomasvotruba/cognitive-complexity` | Not used. Abandoned. |
| Infection | Later, when the extractors exist. Needs PHP 8.3. |
| `roave/backward-compatibility-check` | Later, after the first release. There is no released API to compare with yet. |

## Acceptance criteria

- `composer check` passes on the current code without a baseline or ignored errors.
- A deliberate violation of each architecture rule and each size limit makes it fail.
- The test matrix still passes, including the lowest versions.
- None of the new files are part of the released package.

## Tests

`SizeLimitsRuleTest` covers each limit. It belongs to the group `tooling`, which only the quality job runs: it tests our checks, and PHPStan does not start with the lowest Laravel 11 dependencies on PHP 8.2-8.4. The layer rules are tried with a deliberate violation.

## Dependencies

None. S-103 should start after this card.

## Open questions

None.
