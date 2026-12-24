# S-103: Known prefixes and `PhpString` extractor

**Goal:** find icon names in PHP strings, the most common form measured (75,573 usages), without matching ordinary strings. That count includes strings in Blade files, see the finding in [S-102](S-102-blade-extractors.md).

## Scope

- Prefix data for the first seven sets in `spec/`: Heroicons, Font Awesome, Lucide, Remix, Tabler, Phosphor, Bootstrap Icons. Each entry has the blade-icons prefix and its Iconify prefixes in order of preference, verified against the set packages.
- A value object for the known prefixes. It merges the lists passed in, such as those from the blade-icons config and the lock file; choosing the lists is out of scope.
- `PhpString`: strings with a known prefix in `*.php` except `*.blade.php`, such as `->icon('heroicon-o-home')`.
- Dynamic forms such as `->icon(fn ...)` and `'heroicon-o-'.$name` are reported as dynamic.
- Out of scope: mapping full names to Iconify names.

## Findings

Prefixes, checked on 2026-12-20 in the default branch of each set package and in the Iconify API:

| Set | blade-icons prefix | Iconify prefixes |
| --- | --- | --- |
| Heroicons | `heroicon` | `heroicons` |
| Font Awesome | `fas` | `fa7-solid`, `fa6-solid` |
| | `far` | `fa7-regular`, `fa6-regular` |
| | `fab` | `fa7-brands`, `fa6-brands` |
| Lucide | `lucide` | `lucide` |
| Remix | `ri` | `ri` |
| Tabler | `tabler` | `tabler` |
| Phosphor | `phosphor` | `ph` |
| Bootstrap Icons | `bi` | `bi` |

`blade-fontawesome` 3.x ships Font Awesome 7 and needs PHP 8.3 and Laravel 12 or later. Projects on PHP 8.2 or Laravel 11 use 2.x, which ships Font Awesome 6; Iconify has that as `fa6-*`. The other Font Awesome prefixes (`fal`, `fad`, `fat` and the `sharp` ones) belong to the paid version and are left out.

Tokenizer or regular expressions, prototype on 1,000 PHP files (2.4 MB) from 30 measured projects. Median of 5 runs after one warm-up, Intel i5-13400F, PHP 8.5.4, OPcache off, WSL:

| Method | Time | Matches |
| --- | --- | --- |
| Regular expression | 7.2 ms | 265 |
| Tokenizer | 37 ms | 262 |
| Tokenizer, only for files containing a quoted prefix | 15 ms | 262 |

Result of the finished extractor on 60 random projects from `research/repos.txt` (8,538 PHP files below `app/`) when it was built: 7,551 exact and 624 dynamic usages. A separate regular expression for quoted names found 4 more names, in 3 files. They are attributes in Blade code inside a PHP heredoc, such as `icon="tabler-plus"`. The whole string is not an icon name there, so this card does not find them; see the note in the [sprint README](README.md).

Scan time, median of 5 runs after one warm-up, Intel i5-13400F, PHP 8.5.4, OPcache off, WSL, files from the same projects. It includes finding and reading the files:

| Files | Time | Peak memory |
| --- | --- | --- |
| 1,000 PHP (2.8 MB) | 277 ms | 17 MB |
| 1,000 PHP and 1,000 Blade (6.7 MB) | 289 ms | 17 MB |

The target is 2 seconds. Generated files of the shapes that made earlier versions slow stay far below it, median of 5 runs after one warm-up on the same machine:

- Parts of names: 20,000 nested concatenations (234 KB) take 149 ms, 20,000 nested icon calls with 20,000 parts of names (390 KB) 220 ms, 20,000 separate parts (292 KB) 164 ms, and 8,000 ternaries nested in their middle part (109 KB) 49 ms.
- Syntax errors: a file with a syntax error above 8 KB is not scanned (see the decisions). At 8 KB the slowest shapes found, unmatched `)` or `}` repeated, take 656 and 649 ms, almost all of it in PHP's tokenizer; `(}` repeated takes 130 ms. The extractor's own work stays linear in broken files too: before the limit, 25,000 icon calls left open (317 KB) took 154 ms.
- Icon calls named in braces: 16,000 in a row, each with a part of a name as its argument (500 KB), take 438 ms, and 2,000 nested in each other's names (37 KB) 36 ms.

The rule for brackets before a concatenation, added on 2026-12-23, takes the extraction of 798 files of the projects, without reading them, from 171 to 215 ms; 30,000 such brackets in one concatenation (322 KB) take 224 ms. The tables above were measured before it. The rules added later that day and the check of S-114 take the scan of 1,000 PHP files of the projects (2.4 MB) from 311 to 380 ms, finding and reading included.

Other shapes were not tried, so the limit is not proven for every file. No extractor reads the Blade files yet, so S-102 has to measure again. The file check from the prototype is not needed.

A source file above 512 KB gives a warning and is not scanned. Its tokens can fill the memory, which stops the whole run: a 1.4 MB data file did so with a limit of 128 MB. At 512 KB the densest input tried, `{}` repeated, made PHP reserve 111 MB in all. PHP can still have less left than a file needs, so a file that does not fit within `memory_limit` gives a warning too, instead of stopping the run. A file fits if 300 bytes for each of its tokens and 8 MB are free. No file has more tokens than bytes, so the bytes are tried first; only if they do not fit are the words, numbers, runs of spaces, line breaks and other signs counted, of which each token has at least one. Each line break counts, because the extractor keeps where each line starts: with a run of them counted once, 270,000 blank lines went over a limit of 16 MB. Measured on 2026-12-23 as the memory PHP reserves, also at sizes around powers of two, where PHP doubles its arrays: the worst shape, `{}` repeated, each size in its own process, took 292 for each token at 256 KB and 210 at 512 KB. Below 128 KB it took more than 300, at most 1.7 MB in all (at 64 KB), which the 8 MB cover. With `memory_limit` set to the least the check accepts, 34 shapes at 5 sizes, each with and without 25 MB of other data, and 22 shapes of long runs, such as blank lines, heredocs, comments and escapes, at 3 sizes, all ended without going over the limit (PHP 8.5.4), with at least 5.4 MB to spare.

The count was added after the independent review: by its bytes alone, the largest file of the 60 projects, a list of 5,990 icon names, was skipped with a limit of 128 MB and 34 MB of other data, though it needs 14 MB. Now all 8,538 files, scanned in one process, are read with 75 MB of other data; with 90 MB that file is skipped. The check counts all memory PHP has reserved, also the free gaps in it, so after several large files in one run a later one can still be skipped with the warning although it would fit. A limit outside PHP, such as that of a container, is not seen: with `memory_limit` at `-1` every file up to 512 KB is read, and the densest needs 111 MB. Whoever runs a scan under such a limit sets `memory_limit` below it, as for any PHP program, or passes a `MemoryBudget` with a limit below it; below, since a container counts the whole process and PHP only what it reserved itself. Counting half of the gaps as free was tried and is not safe: `{}` repeated then went up to 12 MB over the limit.

The largest file in the 60 projects has 293 KB. The reader stops after 512 KB, so a file of any size is not loaded; the limit also applies to the Blade files of S-102.

## Acceptance criteria

- A string counts only if its prefix is in the list passed in: `'line-through'` is not an icon.
- A prefix matches only as a whole segment followed by `-`.
- Strings in comments are not counted.
- The reported line is where the string with the icon name starts, or where the method name of a dynamic call stands. [S-102](S-102-blade-extractors.md) needs this to remove duplicates.
- `PhpString` does not accept `*.blade.php` files ([ADR-0004](../adr/0004-blade-string-extractor.md)). It does accept the name in other letter case, such as `menu.Blade.php`, which Laravel can run as plain PHP. It reads such a file as PHP, Blade comments included ([S-102](S-102-blade-extractors.md)).
- `composer.json` lists `ext-tokenizer` under `require`; S-109 added it under `require-dev`.
- Scan time is measured (5 runs, median, environment recorded) and compared with the target: 1,000 Blade and 1,000 PHP files in under 2 seconds.

## Tests

Unit tests: both quote styles, arrays, `match` arms, named arguments, constants, concatenation, interpolation, heredoc, comments, look-alike strings, a file with a syntax error.

## Dependencies

S-101.

## Decisions

Approved by the owner on 2026-12-20.

- **Tokenizer** (`PhpToken::tokenize`), not regular expressions. It tells strings from comments, and all three methods are far below the 2 second target. The file check is added only if the real extractor needs it.
- **No stricter rule for short prefixes for now.** The whole string must be an icon name and the set must be in use. The 47 different `fa*`, `ri` and `bi` names in the 30 projects all look like icons. `'bi-weekly'` in a project that uses Bootstrap Icons would still match; S-107 measures how often this happens.
- **Dynamic calls:** every method whose name ends in `icon` in any case, as PHP ignores the case of method names (`icon()`, `descriptionIcon()`, `set_icon()`, `navigationicon()`, `setICON()`), except getters (`getIcon`, `GetIcon`, `GETIcon`, `get_icon`, `GET_ICON`, `getSVGIcon`). Widened by the owner on 2026-12-20 and again on 2026-12-21, because a missed icon matters and a usage too many does not. So words such as `silicon()` or `lexicon()` count, and so do `GETSVGIcon`, `geticon` and `GETICON`: `GET` before capitals cannot be told from a name such as `GETAWAY_ICON`, and an all-lower or all-capital name cannot be split into words. A closure of such a method, as in `array_map($a->icon(...), $names)` or `$b |> $a->icon(...)`, is called later with icons this file does not show, so `$a->icon(...)` is reported as the dynamic usage `...`. `iconColor()` and `icons()` do not count, nor Filament's `favicon()` written as Filament declares it, which takes the address of a file: counting it gave one usage too many in each of 12 Filament panel providers of the 60 projects. Other spellings such as `favIcon()` or `setFavIcon()` count, since they can be a "favourite" icon; `tryHighResFavicon()` in one file of the 60 projects gives one usage too many. The name is compared without a case-blind pattern, because such a pattern follows the locale: in a Turkish locale `I` is not the capital of `i`, and `navigationIcon` would be missed. In the 30 projects, 45 such calls are `icon()` and 6 are `descriptionIcon`, `modalIcon` or `hintIcon`, which the fixed list in `research/scan.py` misses.
  - A name in braces counts too if a string in it ends in `icon`, as in `$a->{'icon'}($b)` and `$a->{$side.'Icon'}($b)`. Only a getter or `favicon` that is all there is in the braces, also in brackets or as a heredoc, is left out: `$a->{$b ? 'getIcon' : 'label'}($c)` gives one usage too many, since a part such as `'favicon'` can end `setfavicon`. A name that the call does not show, such as `$a->{$n}($b)`, does not, nor does a method named in an array, such as `[$a, 'icon']($b)` or `array_map([$a, 'icon'], $names)`: an array of two such strings is far more often plain data. No result in the 60 projects changes.
  - Only calls count (`->`, `?->` and `::`), not declarations such as `function icon($name)`. A call without arguments passes no icon.
  - The rules look at the values the icon argument can give, not at conditions. A ternary or `match` is not dynamic if every result is known, whatever its condition contains. There are two exceptions. A ternary whose condition holds an operator such as `=`, `and` or `fn`, which takes the `?` into its right side, is not known. And an argument that holds the pipe of PHP 8.5 (`|>`) anywhere, also inside brackets, a `match` subject or an arm condition, is dynamic: a pipe passes a value to a call, which can draw an icon with it, as in `($b |> svg(...)) ? 'x' : 'y'`.
  - Known: a plain string, and `null`, `true` and `false` unless the file imports a constant under that name, as in `use const A\ICON as null`. A result that is a `throw` gives no icon, so it is known too.
  - No constant or enum case is known: every `X::NAME` as a result is dynamic, also `self::NAME` of a class in the same file and a case of Filament's `Heroicon`. Until 2026-12-23 constants with a plain string in the same file and imported `Heroicon` cases were known. That took about 520 lines for imports, namespaces, guards around classes and exits of the file, and each review round found another form that made a constant known wrongly, which hides an icon. The owner decided to remove it. On the 60 projects it gives 25 more dynamic usages (622 to 647), all of them `Heroicon` cases, which [S-104](S-104-filament-enum-extractor.md) resolves; the exact names do not change. The scan of 1,000 PHP files of the projects (3.0 MB) took 518 and 553 ms before and 534 and 508 ms after, each the median of 5 runs after one warm-up (Intel i5-13400F, PHP 8.5.4, OPcache off, WSL), so no difference shows. A name written in a constant is still reported as exact where it stands.
  - A string counts by its value, as PHP reads the escapes: `"bi-\x78"` is `bi-x`, and `"\u{e9}-x"` is `é-x` for a set with the prefix `é`. A string whose escapes PCRE cannot read within its limits is reported as dynamic; with PHP's default limits no such string is known.
  - A part of a name with a `sprintf` conversion, such as `'heroicon-%s-home'`, `'bi-%.1s'`, `'bi-%c'` or `'bi-%ld'`, is a fragment and reported as dynamic. Every conversion PHP accepts counts, including the space flag (`'bi-% s'` gives `bi-x`), so prose such as `'bi-100% done'` is reported once too many. Widened by the owner's rule on 2026-12-21 after CodeRabbit's review. Text that a pattern cannot judge within PCRE's limits, such as hundreds of thousands of conversions, is taken as such a fragment too. A conversion left unfinished at the end, as in `'bi-%'.$type` or `"bi-%{$type}"`, can be finished by what follows, so such a text is reported too, wherever it stands, and so is one with an end that no name has, such as `'bi-arrow_'`: another statement or a function can continue it, as in `trim('bi-%').$type`. It costs one usage too many for prose such as `'bi-weekly.'`. Widened on 2026-12-23 after CodeRabbit's and the independent review; no result in the 60 projects changes.
  - A string with variables is judged by its first text. Variables before it can be empty, so `"{$a}bi-x"` is reported as dynamic, and `"{$a} done"` is not. Added on 2026-12-24 after CodeRabbit's review; no result in the 60 projects changes.
  - A `match` whose arm has an `fn` or a `yield` before its first `=>`, as in `1, fn () => throw new A => $b`, is dynamic: the first `=>` can belong to the `fn` or the `yield`.
  - Named arguments: the one named `icon` is the icon. When the first argument is named otherwise and others follow, as in `->icon(color: 'red', name: $n)`, any of them can be the icon, so the call is reported as dynamic with all its arguments.
  - A part of a name in a known argument that is not one of its results, such as `'bi-'.$b` in `->icon('bi-'.$b ? 'x' : 'y')`, is not reported: it can only stand in a condition. Inside brackets it is reported, because a call or an assignment there can still pass it to an icon, as in `svg('bi-'.$b)`.
  - A whole name in brackets, in a `match` or in an array read at an index that a concatenation continues, as in `('bi-x') . $b`, `($a ? 'bi-x' : 'bi-y') . $b` or `['bi-x', 'bi-y'][$a] . $b`, is reported as exact, and the whole expression once as dynamic. Brackets that hold arguments, as in `svg('bi-x') . '</a>'`, do not count, nor does a whole array, as in `['bi-x'] . $b`, which PHP turns into the word `Array`. A whole array inside brackets, as in `(['bi-x']) . $b`, gives one usage too many. Found by the independent review and decided by the owner on 2026-12-23; no result in the 60 projects changes.
  - **Known limit:** the extractor does not follow values. A whole name that reaches a concatenation or a string with variables indirectly is reported only as the exact name where it is written: through a constant (`self::X . $b` with `const X = 'bi-up';`), a variable (`$i = 'bi-up'; $i . '-fill'`), a property, or the result of a function, method or closure (`trim('bi-up') . $b`). Outside an icon call nothing reports the concatenation, so an icon such as `bi-up-fill` that is used this way is missed without a warning. As the argument of an icon call the expression is dynamic. Counted on 2026-12-24 in the 8,538 PHP files of the 60 projects: no whole name is stored in a constant, a variable or a property, or returned by a function, and then continued in the same file. Names passed through a call, as in `trim('bi-up') . $b`, and names continued in another file were not counted. The owner accepted the limit for constants on 2026-12-24; the other forms are an open question below.
  - The expression of a dynamic usage is cut after 200 bytes. Nested calls repeat each other's text and could otherwise fill the memory.
  - Everything else is dynamic: a variable, a closure, a function or method call, a concatenation and every `X::NAME`.
  - The icon names written inside a dynamic argument are also reported as exact.
- **Font Awesome** has two Iconify prefixes per style (`fa6-*` and `fa7-*`). The prefix data lists both, newest first, and the mapping card in the commands phase decides which one a project gets.
- **Prefix list** ([ADR-0005](../adr/0005-prefix-list-fallback.md)): the extractor receives the prefixes. The commands phase passes the sets in use, or all seven if there are none. Always passing all seven would make `'bi-weekly'` an icon in every project; passing only the sets in use would find nothing in a new project without a set package or lock file.
- **Files with a syntax error:** a file with a syntax error above 8 KB gets a warning and is not scanned. The syntax check stops at the first error, but the extractor needs the tokens of the whole file, and `PhpToken::tokenize` takes time that grows with the square of the closing brackets that do not match. Unmatched `)` repeated takes 0.13 s for 4 KB, 0.66 s for 8 KB and 3.3 s for 16 KB; `(}` repeated took 66 s for 128 KB, and on 512 KB it ran for over 15 minutes or crashed PHP. The package cannot change PHP; the only file with a syntax error in the 60 projects has 462 bytes. Decided by the owner on 2026-12-21; at first 16 KB, lowered to 8 KB when the unmatched closers were measured.
  - A file not scanned can hide used icons, and so can a file above the 512 KB limit or one skipped for memory. Each gives a warning, and pruning will stop while a file could not be scanned completely ([S-116](S-116-incomplete-scan-warnings.md)). A second scan of such files as text was planned and dropped ([S-112](S-112-text-scan-fallback.md)).
- **Short open tags:** PHP reads `<? $a = 'bi-x'; ?>` as code only with `short_open_tag` on, and the tokenizer follows the setting of the process that scans. The web server can have it on and the command line off, and it cannot be changed while PHP runs. A file with a `<?` that was read as text therefore gets a warning with the line of the first one. `<?xml version=` and `<?xml-stylesheet href=`, with any attribute, get none: with the setting on they are syntax errors, so such a file works only where it is off. Other processing instructions, such as `<?mso-application x?>`, cannot be told from code and get a warning too many. What follows `__halt_compiler();` is data and gets none. Added on 2026-12-24 after both reviews; none of the PHP files of the 60 projects gets the warning.
- **Linked files:** a symbolic link to a file outside the project is skipped with a warning, as linked directories are since S-101. A PHP file was not read before this card, so the extractor would otherwise report text from outside the project under a project path. Decided by the owner on 2026-12-21.
  - A file replaced by such a link after it was found is not read either: the reader checks the opened file again before it reads the contents ([S-114](S-114-link-swap-check.md), built with this card).
  - Links are judged by where they point when the scan resolves them, also when another process repointed a directory on their path, or the project root, after this process resolved it before (a change to outside during that check itself is found by S-114, which checks again when the file is read): the finder clears PHP's cache of resolved paths at the start of a scan and before it resolves the root or the target of a linked file. A target that seems to lie outside is looked at once more, since a deploy can repoint the root between the two. If the target or the root cannot be resolved, though the file was there when the scan saw it, the finder leaves the file to the reader, which reads it if it is back by then and inside the project, and gives a warning otherwise. Moved here from S-114 by the owner on 2026-12-23, after CodeRabbit showed that a second scan in one process could read a file outside the project.
  - A link replaced by a file between the check that it is a link and the reading of its target reaches no error handler: an application that turns warnings into exceptions would otherwise stop the scan. The path is then checked as it is.
  - On a case-insensitive volume, as on macOS, a link with an absolute target spelled in other letter case than the project path may be taken as outside and skipped with a warning. It fails on the safe side and CI cannot test it, so it is not changed here. The owner will run a test on a macOS machine later; the [sprint README](README.md) lists it.
- **Arguments in broken files:** in a file with a syntax error, no icon argument is known: each is reported as dynamic. Such a file can cut an argument short or mix it with other code in more ways than can be told apart, as every review round of 2026-12-21 found a new one (`->icon($c[$b ? 'x' : 'y')`, `->icon(($c; $b ? 'x' : 'y'))`, `->icon(f $b ? 'x' : 'y'))`). Decided by the owner on 2026-12-21; it costs usages too many only in broken files, one of which exists in the 60 projects, and the file already gets a warning. Icon calls of a broken file that hold no argument, such as `->icon(,[`, `->icon(,)` and `->icon()`, report nothing; the warning covers them ([S-111](S-111-broken-icon-arguments.md), dropped).
- **`spec/` in the package:** `.gitattributes` keeps it out of the release. The card that first reads the prefix data at runtime changes that.

## Open questions

Found by the independent reviews on 2026-12-24. The owner decides whether a later card covers them. Proposal: settle them before `--prune` is released, since each misses an icon without a warning.

- **Names continued through a variable, a property or the result of a call**, as in `$i = 'bi-up'; $i . '-fill'`. See "Known limit" in the decisions, with the count. Proposal: accept them as the constants are, since following values needs an analysis of the whole program; `keep` and annotations cover such an icon.
- **A prefix that is put together**, as in `'bi' . '-' . $n`, `'bi' . '-up'` or `implode('-', ['bi', $n])`, gives nothing: no string starts with a known prefix and `-`. No PHP file of the 60 projects joins one of the nine prefixes, written alone in quotes, with a `.` (2026-12-24); other forms such as `implode` were not counted. Proposal: report a string that is a prefix alone, followed by a `.`, as dynamic, and accept the rest as a known limit.
- **A prefix from a variable** outside an icon call, as in `['icon' => "{$set}-home"]`, `$set . '-o-home'` or `sprintf('%s-o-home', $set)`, gives nothing: no text shows that it is an icon. No PHP file of the 60 projects assigns such a value to a key or variable whose name ends in `icon` (2026-12-24). Proposal: report it as dynamic there, by the name rule of the icon calls, and accept the rest as a known limit.
- **Placeholders other than those of `sprintf`.** This form does not occur in the PHP files of the 60 projects. `'bi-{n}'` for `str_replace` or `'bi-:name'` for `strtr` gives nothing. Reporting every text that starts with a prefix would also report prose.
