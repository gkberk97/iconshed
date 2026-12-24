# S-112: Text scan for files the tokenizer cannot read

**Dropped by the owner on 2026-12-24.** This card was about a second scan, with regular expressions, for files the tokenizer cannot read or reads only in part: files above 512 KB, files with a syntax error, files whose tokens may not fit into the memory left, and files with short open tags. Instead, such a file gives a warning, and pruning stops while a file could not be scanned completely ([sprint README](README.md), "Pruning after an incomplete scan"). The number is not used again.

Why:

- The scan would have been larger than the extractor it helps, and a text scan cannot see what a call such as `->icon($x)` passes, so pruning would have had to stop for these files anyway.
- They are rare: in the 8,538 PHP files of the 60 projects of [S-103](S-103-php-string-extractor.md) the largest has 293 KB, one has a syntax error (462 bytes), and none gets the warning for short open tags.

What it costs: an icon used only in such a file is not found, so `sync` does not download it. The warning names the file.

## Scope

None.

## Acceptance criteria

None.

## Tests

None.

## Dependencies

S-103.

## Open questions

None.
