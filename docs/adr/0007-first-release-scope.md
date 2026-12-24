# ADR-0007: First release with `icons:list` and `icons:check` only

- **Status:** accepted
- **Date:** 2026-12-24
- **Affects:** `docs/design.md`, "Kapsam", "Komutlar", "Taranacak yerler", "Laravel Rust ve ortak spesifikasyon" and "Yol haritası"; `AGENTS.md`, `README.md` and `config/iconshed.php`; cards S-102 to S-107 and S-116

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

- Where the design, a card, an older ADR, `AGENTS.md`, the README, the config or a review rule says otherwise, this ADR counts until they are corrected.
- The rule that a usage too many is better than a missed icon no longer holds for what `icons:check` fails on.

## Proposals, not decided yet

- S-105, S-106 and S-116 wait until `sync` is planned. S-102 then no longer depends on S-116.
- The roadmap in the design gets new dates.
- The README recommends `composer require --dev`, because nothing of this release runs in production. That ends when a release registers icon sets.
- The list of the 60 projects and the script that reads them go into `research/`, so that anyone can check the rule on rare forms. A rare form becomes a known limit in the README.
- After the first release the owner decides whether `sync` follows, and in which form.
