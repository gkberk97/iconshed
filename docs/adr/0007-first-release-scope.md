# ADR-0007: First release with `icons:list` and `icons:check` only

- **Status:** accepted
- **Date:** 2026-12-24
- **Affects:** all of `docs/design.md`; `AGENTS.md`, `README.md` and `config/iconshed.php`; the cards in `docs/sprints/`

## Context

The design puts scanning, downloading, deleting and a library mode into v0.1, and names missing demand as the biggest risk. Two reviews on 2026-12-24 found that writing and deleting files still rests on open questions: who owns an icon set, where the SVG files come from, and when a file may be deleted ([known findings](../known-findings.md)). Finding and checking icons needs none of the answers, and it shows whether people want the package before the risky part is built.

## Decision

Approved by the owner on 2026-12-24:

- **Scope.** The first release has two commands, `icons:list` and `icons:check`. It downloads, writes and deletes nothing.
- **Scanned folders.** By default the scan covers the whole project, not only `app/`, `resources/views/`, `routes/` and `config/`. The folders that [ADR-0002](0002-excluded-directories.md) excludes stay excluded.
- **Exit codes.** `icons:check` ends with 0 or 1. Dynamic usages are listed, and fail the check only with `--strict`.
- **Broken names.** `icons:check` calls a name broken only when that is certain. This release deletes nothing, so a false alarm does more harm than a missed icon.
- **Rare forms.** A form that occurs in none of the 60 projects measured in [S-103](../sprints/S-103-php-string-extractor.md) gets no code of its own.
- **Release tags.** Only the owner creates version tags.
- **Laravel Rust.** The crate stays a candidate that can be planned later. Laravel Rust is still in beta.

## Alternatives

- **All of v0.1 as designed.** Demand stays untested until everything is built, and the first users meet deletion while its rules are still new.
- **The four folders as designed.** They miss 136 icon names in 7 of 57 applications, and the scan does not say so.
- **Exit codes 0 to 3 as designed.** Code 3 would fail the check from the first day in about half of the projects measured for the design (287 of 567), and one number cannot say that several things were found.
- **Dropping the Rust crate.** Proposed after the reviews. The owner keeps it as a candidate.

## Consequences

- Where an older ADR, a finished card or the config says otherwise, this ADR counts.
- After the release the owner decides whether `sync` follows, and in which form.
- The rule that a usage too many is better than a missed icon no longer holds for what `icons:check` fails on.

## Follow-up

On 2026-12-25 the owner asked to bring all documents in line with this decision, to add cards for the work and to remove dropped ones. Done with it:

- The [sprint README](../sprints/README.md) has the cards of the first release in order. S-105, S-106 and S-116 wait until `sync` is planned. Four cards are gone: three that had been dropped before, and a resolver for Filament's enum, for which [S-119](../sprints/S-119-missed-php-forms.md) proposes a simpler rule. Git keeps their text.
- The design describes the first release, and its plan has steps instead of dates.
- In the design and in the cards, everything is a proposal until the owner approves it, unless an ADR, a finished card or the text itself names it as decided.
