# ADR-0006: Protect `main` with CI and a CodeRabbit review

- **Status:** accepted
- **Date:** 2026-12-20
- **Affects:** `AGENTS.md`, "Git"

## Context

Nothing stopped a merge with a failed check, or a direct push to `main`. The project has one maintainer, and GitHub does not let authors approve their own pull requests.

## Decision

- A GitHub ruleset protects `main`: changes arrive only by pull request, the check `CI passed` must succeed, review threads must be resolved, and force pushes and deletion are blocked.
- CodeRabbit reviews every pull request when asked by a comment. It requests changes while a major or critical finding is open, and approves when none is left. Smaller findings do not block the approval: with one review an hour, three rounds of minor findings held up the first pull request for hours. Their threads must still be resolved before a merge. One approval is required, and a new push dismisses it.
- The author cannot make CodeRabbit approve with a comment (`allow_author_approval: false`).
- CodeRabbit starts only when asked, by configuration (`auto_review`), since it reviews about once an hour. Its features that commit fixes, tests or conflict resolutions are off, and so are its runs of PHPStan, PHPMD and PHP CodeSniffer: `composer check` runs PHPStan and Pint with our own rules, in CI too.
- `CI passed` is one job that needs all others, so the ruleset does not change when the matrix does. `WorkflowTest` checks that no job is left out.

## Alternatives

- **Require approval by a second person.** There is none.
- **Only the local Fable review.** It stays, but GitHub cannot enforce it.

## Consequences

- `CI passed` proves only what the workflow in the pull request runs. A change to `.github/workflows/`, `.coderabbit.yaml` or the checks needs a careful look at what it removes.
- GitHub requires one approval, not CodeRabbit's in particular. Anyone with write access could give it; today that is only the owner. Review this rule when a second person gets write access.
- CodeRabbit does not approve a pull request that changes `reviews.auto_approvals`; only the settings on `main` count. Such a pull request needs a one-time exception by the owner, as the one that added this file did (PR #8): a temporary bypass for the admin role, removed right after the merge.
- CodeRabbit can withhold its approval because of architecture findings after every finding it listed is fixed, and the author cannot clear that state. The reason it gives is "architecture findings"; it did not say which. This happened on PR #10 on 2026-12-24: its last full review had no findings and `CI passed` was green. The owner approved the same one-time exception as for PR #8. Any other case needs the owner's approval again.
- If CodeRabbit is unavailable, nothing can be merged until it returns or the owner changes the ruleset.
- The owner can approve pull requests by Dependabot, because the owner is not their author.
- CodeRabbit's GitHub App can write to the repository, including workflow files. It is installed on this repository only. The settings keep it from offering commits, but a person can still ask it for one in a comment.
- CodeRabbit would ask for a manual start in this public repository without our setting too; its documentation says this can happen below 10 stars. With one review an hour (2026-12-20), a correction after a review delays the merge.
- The account is on a trial until 2027-01-03. Reviews of public repositories stay free according to CodeRabbit, but its documentation does not say whether automatic approval does. Check this on the first pull request after that date.
