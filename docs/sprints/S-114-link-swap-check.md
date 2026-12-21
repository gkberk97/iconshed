# S-114: Check links again when a file is read

**Goal:** never read a file outside the project, even when a project file is replaced by a link to outside after it was found.

Found by the owner's code review of S-103 on 2026-12-21. Requested by the owner on 2026-12-21.

## Scope

Since S-103, `SourceFinder` skips a symbolic link to a file outside the project with a warning. The check runs when the files are found; `FilesystemSourceReader` opens them later and follows links. If `app/a.php` is replaced by a link to `/etc/...` between the two steps, the outside file is read, and up to 200 bytes of it can appear in a dynamic usage or a syntax-error warning. Doing this needs write access to the project during a scan, so the risk is small; but scan output can end up in a public CI log.

Proposal: a second check in `FilesystemSourceReader`, bound to the opened handle, because the handle is what is read. A check of a path alone is not enough: the path can change between any two calls. CodeRabbit showed on 2026-12-21 (PHP 8.4) that `realpath`, then `stat` of the resolved path, accepts an outside handle when the links are changed between the open, the `realpath` and the `stat`.

- After the open, take the device and inode of the handle with `fstat`.
- Resolve the path with `realpath`, and require it to be inside the project, with the same rule as `SourceFinder`.
- Take the resolved path with `lstat`, which does not follow a link. Require a regular file, not a link, with the same device and inode as the handle. The last part of the resolved path then names the file that is read, without following another link.
- Resolve the path again and require the same result, so that a link changed during the check is caught.
- Otherwise skip the file with the warning that `SourceFinder` gives for a link to outside.
- A directory above the file can still be swapped for a link between the steps. PHP has no `openat` or `O_NOFOLLOW` to close that gap. The card states the window that remains after measuring it, and the owner decides whether that is enough.

Out of scope: hard links, which cannot be told from ordinary files; linked directories, which S-101 handles.

## Acceptance criteria

- A file replaced by a link to outside after it was found is skipped with a warning and its contents appear nowhere in the result.
- Files and links inside the project read as before; results for the 22,888 PHP files and the 60 projects do not change.
- The scan of 1,000 files stays within the measured time of S-103 (5 runs, median).

## Tests

Reader tests that change links between the steps of the check, through a seam that runs a step of the test between them. They cover at least:

- a file replaced by a link to outside after it was found;
- the sequence CodeRabbit reported: open while the path links outside, then link it inside before `realpath`, then link the resolved file outside before the next step.

Each test expects the warning and no outside content in the result. They need symbolic links, so they are skipped where links cannot be made.

## Dependencies

S-103.

## Open questions

- Does PHP give a usable device and inode for an opened handle on Windows? Check it in the Windows CI job before relying on it. If it does not, the check cannot be bound to the handle there, and a check of the path alone is not acceptable. The safe failure is then to skip every linked file on Windows with a warning; the owner decides, since it can hide icons in linked files.
