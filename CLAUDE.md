# CLAUDE.md

@AGENTS.md

## Claude Code specifics

- Read `docs/design.md` and the current card in `docs/sprints/` before changing code.
- Use Context7 for library documentation; say which docs you checked when you rely on them.
- For changes touching more than three files, outline the plan first and wait for approval.
- At the start of a session, run `git config core.hooksPath` and compare `pre-push` in the folder from `git rev-parse --git-path hooks` with `.githooks/pre-push`. Nothing printed, the same content and executable: every push is checked. If the setting is `.githooks`, or it is empty and there is no `pre-push`, run `composer hooks`. In every other case ask first, because the setting or the hook may be the owner's.
- Run `composer check` after each finished step and before declaring a task done, and report its results. Fix what it finds; never push with `--no-verify`.
- **Independent review, every session.** Before the closing report, have a fresh subagent on Fable (`model: "fable"`) review the session's work. After hard or complex work, do it right away instead of waiting for the end of the session.
  - Give the reviewer the diff, the card and the relevant rules. Do not give it your conclusions or your own list of suspected problems.
  - Check every finding against the code. Fix the valid ones, with a test where behaviour changes, then rerun all checks. Report rejected findings with the reason.
  - Before each `@coderabbitai review`, run both a Fable review and `/code-review` on the work since the last CodeRabbit review. Fix what they find and repeat both after the fixes, until no finding is left that counts by the rule for review findings in `AGENTS.md`. Then ask CodeRabbit, since it reviews about once an hour.
- End each working session with a short report in Turkish: what changed, test results, decisions made, open questions.
