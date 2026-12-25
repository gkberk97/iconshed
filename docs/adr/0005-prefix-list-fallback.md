# ADR-0005: Use all seven sets when a project has none

- **Status:** accepted
- **Date:** 2026-12-20
- **Affects:** `docs/design.md`, "Bilinen önekler"; card S-103

## Context

The design takes the known prefixes from the blade-icons config and the lock file. A new project without a set package or lock file has neither, so the scan would find no icons and the first `sync` would download nothing.

## Decision

- The extractors receive the prefix list; they do not choose it.
- The list holds the prefixes of the sets in use. If there are none, it holds the prefixes of the seven sets in `spec/`.
- A config key adds further sets to the list.
- `sync` and `check` warn, with file and line, about names that have the prefix of one of the seven sets that is not in the list.

## Alternatives

- **Always include all seven sets.** Strings such as `'bi-weekly'` would count as icons in every project.
- **Only the sets in use.** Finds nothing in a new project.

## Consequences

- The first scan of a new project can have more false matches than later ones.
- The commands phase builds the list. The prefix data must then be part of the released package, so `.gitattributes` must stop excluding it.
- Once a project has a set, a name from another set, such as `'lucide-house'` in a project with only Heroicons, gives a warning and is not downloaded until the set is added. `'bi-weekly'` also gives only a warning.

## Since ADR-0007

Added on 2026-12-25. The first release has no `sync`, so the reason for this decision, a first `sync` that would download nothing, does not apply to it. [S-121](../sprints/S-121-icon-sets.md) proposes to read the sets from the running application instead, without a config key for further sets. Until the owner decides, this ADR holds.
