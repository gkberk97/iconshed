# S-114: Check links again when a file is read

**Goal:** never read a file outside the project, even when a project file is replaced by a link to outside after it was found.

Found by the owner's code review of S-103 on 2026-12-21. Requested by the owner on 2026-12-21.

## Scope

Since S-103, `SourceFinder` skips a symbolic link to a file outside the project with a warning. The check runs when the files are found; `FilesystemSourceReader` opens them later and follows links. If `app/a.php` is replaced by a link to `/etc/...` between the two steps, the outside file is read, and up to 200 bytes of it can appear in a dynamic usage or a syntax-error warning. Doing this needs write access to the project during a scan, so the risk is small; but scan output can end up in a public CI log.

Proposal: a second check in `FilesystemSourceReader`, after the file is opened, so that no gap remains between the check and the read:

- Resolve the path with `realpath` and require it to be inside the project, with the same rule as `SourceFinder`.
- Compare the device and inode of the opened handle (`fstat`) with those of the resolved path (`stat`). If they differ, the file changed between the open and the check, and it is skipped.
- Skip the file with the warning that `SourceFinder` gives for a link to outside.

Out of scope: hard links, which cannot be told from ordinary files; linked directories, which S-101 handles.

## Acceptance criteria

- A file replaced by a link to outside after it was found is skipped with a warning and its contents appear nowhere in the result.
- Files and links inside the project read as before; results for the 22,888 PHP files and the 60 projects do not change.
- The scan of 1,000 files stays within the measured time of S-103 (5 runs, median).

## Tests

A reader test that finds a file, replaces it with a link to a file outside the project, and expects the warning. It needs symbolic links, so it is skipped where they cannot be made.

## Dependencies

S-103.

## Open questions

- Does PHP give a usable device and inode on Windows? Check it in the Windows CI job before relying on it. If it does not, check only the resolved path there, and say so in the card.
