# ADR-0006: Protect `main` with CI and a CodeRabbit review

- **Status:** accepted
- **Date:** 2026-12-20
- **Affects:** `AGENTS.md`, "Git"

## Context

Nothing stopped a merge with a failed check, or a direct push to `main`. The project has one maintainer, and GitHub does not let authors approve their own pull requests.

## Decision

- A GitHub ruleset protects `main`: changes arrive only by pull request, the check `CI passed` must succeed, and force pushes and deletion are blocked.
- CodeRabbit reviews every pull request. It requests changes while a finding is open, and approves when none is left. One approval is required, and a new push dismisses it.
- The author cannot make CodeRabbit approve with a comment (`allow_author_approval: false`).
- `CI passed` is one job that needs all others, so the ruleset does not change when the matrix does.

## Alternatives

- **Require approval by a second person.** There is none.
- **Only the local Fable review.** It stays, but GitHub cannot enforce it.

## Consequences

- If CodeRabbit is unavailable, nothing can be merged until it returns or the owner changes the ruleset.
- The owner can approve pull requests by Dependabot, because the owner is not their author.
- CodeRabbit's GitHub App can write to the repository, including workflow files. It is installed on this repository only.
- A small public repository may have to ask for a review with the comment `@coderabbitai review`.
