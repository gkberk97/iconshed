# S-114: Check links again when a file is read

**Goal:** a file that is replaced by a link to outside the project after it was found is not read. The limits that remain are named below: a parent directory swapped at the right moments, hard links, and file systems, possibly Windows, that cannot identify an opened file.

Found by the owner's code review of S-103 on 2026-12-21. Requested by the owner on 2026-12-21.

## Scope

Since S-103, `SourceFinder` skips a symbolic link to a file outside the project with a warning. The check runs when the files are found; `FilesystemSourceReader` opens them later and follows links. If `app/a.php` is replaced by a link to `/etc/...` between the two steps, the outside file is read, and up to 200 bytes of it can appear in a dynamic usage or a syntax-error warning. Doing this needs write access to the project during a scan, so the risk is small; but scan output can end up in a public CI log.

Proposal: a second check in `FilesystemSourceReader`, bound to the opened handle and run before the contents are read (`stream_get_contents`). A check of a path alone is not enough: the path can change between any two calls. CodeRabbit showed on 2026-12-21 (PHP 8.4) that `realpath`, then `stat` of the resolved path, accepts an outside handle when the links are changed between the open, the `realpath` and the `stat`.

- After the open, the existing `fstat` check for a regular file runs first. Then take the device and inode of the handle from the same `fstat`. An inode of 0, whatever the device, as some network and FUSE file systems give, means the handle cannot be identified, since any two files would compare equal. Its result is decided by the owner in the open question below; the check is not built before that answer.
- Call `clearstatcache(true)`, without a path, before each `realpath` and `lstat` of the check. PHP keeps resolved paths in its realpath cache (120 seconds by default) and does not notice when another process changes a link. The independent review showed on 2026-12-21 that without the clear, the check passes on a stale path after `app/` is swapped for a link to outside, and reads the outside file. Clearing only the file's own entry is not enough: the stale entry of its directory still answers.
- Resolve the path with `realpath` to R, after following its links as `SourceFinder` does, since `realpath` fails on a chain of 33 to 40 links that PHP can still open, and require R to be inside the project, with the same rule as `SourceFinder`. The project root is resolved once per pass, as `SourceFinder` does, here after the first clear and before the path, so that a root reached through a link that is repointed during the scan, such as a deploy's `current` link, is not taken for outside.
- Take R with `lstat`, which does not follow a link in its last part. Require a regular file, not a link, with the same device and inode as the handle.
- Require `realpath(R) === R`, so that R is still a path without links after the comparison.

Each pass of the check ends in one of four results:

- **Pass:** every step above holds. The contents are read.
- **Outside:** R, or the second `realpath`, lies outside the freshly resolved project root.
- **Not regular:** the handle is not a regular file, or R is inside but neither a regular file nor a link.
- **Change:** anything else: the device or inode differs, R is a link, or a `realpath` or `lstat`, of the path or of the root, fails for any reason. A failure cannot tell a saved, renamed, deleted or checked-out file from a lost permission or a link loop, but nothing is read in any of them. This takes precedence over the rule of `SourceFinder` that a link which cannot be resolved counts as outside.

A first pass that does not end in Pass, Outside included, gets one retry: close the handle, open the file again and run a second pass with the same rules, from the `fstat` of the new handle on. A harmless change during the scan, such as an atomic save, a tracked link made by `git checkout`, or a deploy that repoints the root's `current` link between two calls, then reads correctly; a lasting swap to outside is still outside. The second pass decides:

- Pass: the contents are read.
- Outside: the warning that `SourceFinder` gives for a link to outside.
- Not regular: the existing warning for a file that is not regular.
- Change, or the reopen fails: "The file changed during the scan and was skipped. Run the scan again." A file deleted during the scan gets this warning, not "could not be read", since its first open succeeded.

What remains: an attacker who swaps a directory above the file for a link, and back, at the right moments between the calls of the check. Several swaps within one pass are needed, but attempts cost nothing: a loop can try on every file of every scan, and a failure only gives a warning.

The owner decided on 2026-12-21 to accept this window if the remaining risk is acceptable, and to close it if it can be used with bad intent. The assessment: winning the race needs a process that runs during the scan and can rename a directory above the file, which may also lie above the project root. The scan is an Artisan command that boots the project and runs its code, so for anyone with the scanning user's rights the window gives nothing new: whoever can write to `app/` or `vendor/`, or run code in a CI job, already runs code as that user and can read the outside file directly. A fork's pull request in CI is fixed at checkout, and `SourceFinder` skips a tracked link to outside. The one case left: a scan run by a more privileged user, such as root or a deploy user, where a less privileged local user can rename a directory above a scanned file, such as a shared `/var/www` or a releases directory, but cannot change the code that runs, and can see the scan output. That setup is a misconfiguration, and its exposure, for each file the race wins, is the icon names found in it and up to 200 bytes for each dynamic usage or syntax-error warning, so several kilobytes for a file with many dynamic calls. The owner was shown this case and accepted the remaining risk on 2026-12-21, so the window is accepted. The plain file swap is not accepted on the same grounds: a single change at any time between finding a file and reading it wins it, so this card closes it.

One way to close it was considered and not taken: `chdir` into the file's directory, require `getcwd()` inside the project, then `lstat` the base name relative to it and compare it with the handle. The independent review found that `getcwd()` still names the real directory after the parent is swapped, and that a relative `fopen` is expanded from `getcwd()` and walked from the root again, so after a swap it still opens the file in the real directory and a mismatch is caught by the comparison: the approach would work. It changes process-wide state, which must be restored, works differently in thread-safe builds, and is untested on Windows, for a gain only in the misconfigured setup above.

`SourceFinder` has the same stale paths. It reads each link of a file with `readlink`, which is not cached, but resolves the project root and the last target with `realpath`. When this process resolved a path before and another process has since repointed a linked directory on it, or the link that is the root, the old answer comes back. A link to outside can then pass as inside, which the check above catches when the file is read, or a link to a file inside can be skipped as outside, which hides its icons behind a warning. The finder therefore calls `clearstatcache(true)` too: at the start of a scan, since thread-safe builds of PHP can also answer `is_file`, `is_dir` and `scandir` from that cache, and for each linked file before it resolves the root and again before it resolves the last target. If the target then lies outside, the finder resolves the root and the target once more in the same way, since a deploy can repoint the root between the two; only a second result outside gives the warning. A root or target that `realpath` cannot resolve twice is not outside: as in the reader, it gets the "changed during the scan" warning, unless the links form a loop or are more than the finder follows, which stays the warning for a link to outside. Decided by the owner on 2026-12-22.

Out of scope: hard links, which cannot be told from ordinary files; linked directories, which S-101 handles.

## Acceptance criteria

- A file replaced by a link to outside after it was found is skipped with a warning and its contents appear nowhere in the result. The accepted window above and hard links are the exceptions; files whose handle cannot be identified wait for the open question below.
- A single harmless change to a file during the scan (saved by an editor, renamed, deleted, changed by `git checkout` to anything but a link to outside, or a deploy that repoints the root's `current` link) ends in its contents, the "changed during the scan" warning, the not-regular warning if the file became a directory or a pipe, or the existing "could not be read" warning if it was already gone at the first open; never in the warning for a link to outside. Two changes during the check of one file may end there; nothing outside is read either way.
- A linked file whose target lies below a linked directory is judged by where that directory points now, also when another process repointed it after this process resolved it: to inside, the file is found and read; to outside, it is skipped with the warning for a link to outside. A linked file inside the project is still found after another process repoints the link that is the project root.
- Files and links inside the project read as before; results for the 22,888 PHP files and the 60 projects do not change.
- The scan of 1,000 files stays within the measured time of S-103 (5 runs, median), measured with the cache clears in place.

## Tests

Reader tests that change links between the steps of the check, through a seam that runs a step of the test between them. Every change a test makes between steps is made by another process, for example through `exec`: PHP's own `unlink`, `rename` and `rmdir` clear the realpath cache and would hide a missing clear. These tests are skipped where links cannot be made or the commands they run are missing, as on Windows. They cover at least:

- a file replaced by a link to outside after it was found;
- the sequence CodeRabbit reported: open while the path links outside, then link it inside before `realpath`, then link the resolved file outside before the next step and leave it so. The first pass ends in Change, the second in Outside;
- a parent directory swapped for a link to outside after another file of it was resolved, so that the realpath cache holds the old path;
- a parent directory that links outside at the open, is the real directory before `realpath`, and links outside again before `lstat`; only the `realpath(R) === R` step catches it;
- an atomic save between the open and the check, which gives the new contents with no warning after the retry; a tracked link to a file inside the project put in place by a checkout, which is read after the retry; and a file deleted after the open, or changed again during the retry, which gives the "changed during the scan" warning;
- a project root reached through a link that is repointed during the scan, between the `realpath` of the root and that of the path, so that the first pass ends in Outside; the file is read after the retry;
- a path that is a directory at the first `lstat` and a regular file again at the reopen, which is read after the retry; and a path that stays a directory through the retry, which gives the warning for a file that is not regular;
- for `SourceFinder`, a link whose target is deleted while it is resolved, which gives the "changed during the scan" warning;
- for `SourceFinder`, after a first scan in the same process: a linked directory on the target's path repointed by another process, from outside to inside and the other way round, and a project root that is a link repointed to another release, whose linked file has an absolute target in that release; and, through the seam, a root repointed between the resolving of the root and that of a relative target, which is still found;
- a handle whose inode is 0, through the seam, once the open question below is answered;
- files that are still read, with their contents and no warning: a plain file, a link to a file in `vendor/`, a chain of links, and a project root reached through a linked directory, as `/tmp` is on macOS.

Each test expects the right contents or the right warning, and no outside content in the result.

## Dependencies

S-103.

## Open questions

- The rules above were sharpened in several review rounds of S-103 on 2026-12-21; the last rounds found only wording. Settle the remaining wording, such as which step comes first and which warning each case gives, against the code when the card is built, and have the reviews check it there. Decided by the owner on 2026-12-21.

- What happens where an opened handle cannot be identified: on Windows if PHP gives no usable device and inode there, and on any file system that gives an inode of 0? Skipping every file there would hide all icons, so the owner decides. Does PHP give a usable device and inode for an opened handle on Windows? Check it in the Windows CI job before relying on it. If it does not, the check cannot be bound to the handle there, and no check made at read time closes the gap: skipping files that were links when they were found does not catch a regular file replaced by a link later. The choices are then a check of the path made just before the open, which narrows the gap but does not close it, with the owner accepting in writing that Windows stays partly unprotected; or not scanning on Windows while the risk is open. Creating a symbolic link on Windows needs administrator rights or developer mode, which lowers the risk. Check also the form `realpath` gives there: `SourceFinder` notes that Windows can resolve a link to its target as written, for example with a short 8.3 name, which could make a link inside the project look outside, or fail `realpath(R) === R`.
- Do inodes stay the same between `fstat` and `lstat` on the file systems projects use? WSL's drvfs (`/mnt/c`) does. Measure a Docker bind mount and an overlay file system; unstable inodes would send every file to the "changed during the scan" warning and hide icons.
