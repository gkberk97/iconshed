# S-114: Check links again when a file is read

**Goal:** a file that is replaced by a link to outside the project after it was found is not read. The limits that remain are named below: a parent directory swapped at the right moments, hard links, and Windows if it cannot identify an opened file.

Found by the owner's code review of S-103 on 2026-12-21. Requested by the owner on 2026-12-21.

## Scope

Since S-103, `SourceFinder` skips a symbolic link to a file outside the project with a warning. The check runs when the files are found; `FilesystemSourceReader` opens them later and follows links. If `app/a.php` is replaced by a link to `/etc/...` between the two steps, the outside file is read, and up to 200 bytes of it can appear in a dynamic usage or a syntax-error warning. Doing this needs write access to the project during a scan, so the risk is small; but scan output can end up in a public CI log.

Proposal: a second check in `FilesystemSourceReader`, bound to the opened handle and run before the contents are read (`stream_get_contents`). A check of a path alone is not enough: the path can change between any two calls. CodeRabbit showed on 2026-12-21 (PHP 8.4) that `realpath`, then `stat` of the resolved path, accepts an outside handle when the links are changed between the open, the `realpath` and the `stat`.

- After the open, take the device and inode of the handle with `fstat`. A device and inode of 0, as some network and FUSE file systems give, means the handle cannot be identified; it is handled as in the Windows question below, not by skipping every file.
- Call `clearstatcache(true)` before each `realpath` and `lstat` of the check. PHP keeps resolved paths in its realpath cache (120 seconds by default) and does not notice when another process changes a link. The independent review showed on 2026-12-21 that without the clear, the check passes on a stale path after `app/` is swapped for a link to outside, and reads the outside file.
- Resolve the path with `realpath` to R, and require R to be inside the project, with the same rule as `SourceFinder`.
- Take R with `lstat`, which does not follow a link in its last part. Require a regular file, not a link, with the same device and inode as the handle.
- Require `realpath(R) === R`, so that R is still a path without links after the comparison.
- If R is inside and a regular file but its inode differs, the file was most likely saved or checked out during the scan, which replaces the inode. Open it once more and check again. If it still differs, skip the file with its own warning, such as "The file changed during the scan and was skipped. Run the scan again.", not the warning for a link to outside.
- If R is outside or a link, skip the file with the warning that `SourceFinder` gives for a link to outside.
- What remains: an attacker who swaps a directory above the file for a link, and back, at the right moments between the calls of the check. Weigh one way to close it before building: `chdir` into the file's directory, require `getcwd()` inside the project, then open, `lstat` and `fstat` the base name relative to it. The independent review found that `getcwd()` still names the real directory after the parent is swapped. It changes process-wide state, which must be restored, and works differently in thread-safe builds; Windows is untested. The owner decides between this and accepting the remaining window.

Out of scope: hard links, which cannot be told from ordinary files; linked directories, which S-101 handles.

## Acceptance criteria

- A file replaced by a link to outside after it was found is skipped with a warning and its contents appear nowhere in the result.
- A file saved by an editor or changed by `git checkout` during the scan is read, or skipped with the "changed during the scan" warning; never with the warning for a link to outside.
- Files and links inside the project read as before; results for the 22,888 PHP files and the 60 projects do not change.
- The scan of 1,000 files stays within the measured time of S-103 (5 runs, median), measured with the cache clears in place.

## Tests

Reader tests that change links between the steps of the check, through a seam that runs a step of the test between them. They cover at least:

- a file replaced by a link to outside after it was found;
- the sequence CodeRabbit reported: open while the path links outside, then link it inside before `realpath`, then link the resolved file outside before the next step;
- a parent directory swapped for a link to outside after another file of it was resolved, so that the realpath cache holds the old path. The swap must be made by another process: PHP's own `unlink` and `symlink` clear the cache and would hide the bug;
- a file whose inode changes between the open and the check, as an atomic save does.

Each test expects the right warning and no outside content in the result. They need symbolic links, so they are skipped where links cannot be made.

## Dependencies

S-103.

## Open questions

- Does PHP give a usable device and inode for an opened handle on Windows? Check it in the Windows CI job before relying on it. If it does not, the check cannot be bound to the handle there, and no check made at read time closes the gap: skipping files that were links when they were found does not catch a regular file replaced by a link later. The choices are then a check of the path made just before the open, which narrows the gap but does not close it, with the owner accepting in writing that Windows stays partly unprotected; or not scanning on Windows while the risk is open. Creating a symbolic link on Windows needs administrator rights or developer mode, which lowers the risk.
