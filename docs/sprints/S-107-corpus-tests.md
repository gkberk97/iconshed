# S-107: The 60 projects as a repeatable measurement

**Goal:** anyone can repeat the numbers about the scanner and see what a change to it does in real projects.

Settles F-15 of the [known findings](../known-findings.md). Until 2026-12-25 this card planned 20 projects with lists made by hand.

## Scope

- `research/` gets the list of the 60 projects of [S-103](S-103-php-string-extractor.md) with repository and commit.
- A script fetches the whole projects into a folder outside the repository. The numbers so far cover only the views and the PHP files in `app/`, and [S-120](S-120-scanned-folders.md) needs all folders.
- **The icon sets of each project.** Composer resolves the icon packages that a project requires, without plugins and scripts, and also Heroicons where only Filament or Mary UI brings it, as in 35 of the 60 projects. A script downloads the packages and keeps as data their prefixes, their icon names, and who requires them, which [S-122](S-122-icons-list.md) needs. No code of the projects or packages runs. An icon package is one that adds a set with icon files of its own to blade-icons, whatever its name. The trial did it this way, but looked for the packages by name and missed three; one project could not be resolved.
- A third script prints each usage with project, file, line and name, and compares two such results. It takes the prefixes of `spec/icon-prefixes.json`, as for the numbers so far, or those of the project's sets.
- **Missed names,** found without our extractors: a plain search of the PHP files for the real icon names of these sets. Every name that only one side finds is looked at once, and the repository keeps how often each reason occurs, such as a comment or a CSS class. [S-102](S-102-blade-extractors.md) does the same for views.
- Two or three projects get a list made by hand, for what a search cannot show: dynamic usages, and names of a set that the project holds itself.
- From then on, a pull request that changes the scanner names what changed in the 60 projects.
- Out of scope: a run in CI, since the projects are other people's code and need the network, and the acceptance test of the release. [S-124](S-124-first-release.md) runs that with these scripts.

## Acceptance criteria

- The scripts repeat the numbers of S-103 for the files it measured: 7,551 exact and 650 dynamic usages in 8,538 PHP files.
- The comparison lists lost, new and moved usages apart.
- The repository holds no code of the projects, only totals for each project and, for the lists made by hand, the file and line of each usage. No document names a project together with a fault in it.

## Tests

A small made-up project with one missed name, one name too many and one dynamic usage tests the comparison.

## Dependencies

None.

## Open questions

- 11 of the 60 projects require Laravel 8 to 10 and cannot install the package. Proposal: keep them for the numbers of the scanner, and leave them out of the acceptance test.
- Who checks the lists made by hand? Proposal: the agent prepares them, and the owner checks a sample.
