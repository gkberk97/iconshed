# S-107: Corpus test setup

**Goal:** prepare the 20 projects and the method behind the "0 missed icons" release criterion.

## Scope

- Choose 20 projects from `research/repos.txt` using `research/scan-results.json`, covering: mostly Blade, mostly PHP strings, Filament enum, own icon system, many dynamic usages, several icon sets, and small and large projects.
- Record each project with its commit hash, so results can be repeated.
- A script that fetches them outside the repository, on the WSL file system.
- The format of the reference list (icon, file, line, exact or dynamic) and a worked example for one project.
- Out of scope: the other 19 lists and the final measurement, both in the validation phase (22-28 January 2027).

## Method for the reference lists

1. Build a wide candidate list with a plain text search, independent of our extractors.
2. Review each candidate by hand and record the decision.
3. Compare with the scan. Every difference is settled by reading the code, and never by copying the scan output into the list.

## Acceptance criteria

- The 20 projects are listed with commit, category and the reason for choosing them.
- The example list is complete, and a second pass over it finds no change.
- The comparison reports missed icons, false icons and unreported dynamic usages separately.
- Third-party source code is not committed to this repository.

## Tests

The comparison itself is tested with a small made-up project that contains one missed icon, one false icon and one dynamic usage.

## Dependencies

S-101 for the comparison; the selection can start earlier.

## Open questions

- Who prepares and checks the lists by hand?
- Where is the snapshot of all 606 projects stored? The design asks for one, but it may be large.
- Does the corpus run on every push or only before a release?
