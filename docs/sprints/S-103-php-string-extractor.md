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

Result of the finished extractor on 60 random projects from `research/repos.txt` (8,538 PHP files below `app/`): 7,551 exact and 624 dynamic usages. A separate regular expression for quoted names found 4 more names, in 3 files. They are attributes in Blade code inside a PHP heredoc, such as `icon="tabler-plus"`. The whole string is not an icon name there, so this card does not find them; see the note in the [sprint README](README.md).

Scan time, median of 5 runs after one warm-up, Intel i5-13400F, PHP 8.5.4, OPcache off, WSL, files from the same projects. It includes finding and reading the files:

| Files | Time | Peak memory |
| --- | --- | --- |
| 1,000 PHP (2.8 MB) | 277 ms | 17 MB |
| 1,000 PHP and 1,000 Blade (6.7 MB) | 289 ms | 17 MB |

The target is 2 seconds. Generated files of the shapes that made earlier versions slow stay far below it, median of 5 runs after one warm-up on the same machine:

- Parts of names: 20,000 nested concatenations (234 KB) take 149 ms, 20,000 nested icon calls with 20,000 parts of names (390 KB) 220 ms, 20,000 separate parts (292 KB) 164 ms, and 8,000 ternaries nested in their middle part (109 KB) 49 ms.
- Syntax errors: 25,000 icon calls left open (317 KB) take 154 ms, 10,000 class bodies left open (195 KB) 88 ms, 20,000 imports without `;` (156 KB) 43 ms, 40,000 imports in brackets (351 KB) 173 ms, 60,000 nested group imports (234 KB) 177 ms, 5,000 class keywords in brackets before one body (83 KB) 28 ms, and 5,000 class keywords in brackets before a long tail (73 KB) 35 ms.
- Constants: 12,000 declarations of one class name with 17,000 lookups (495 KB) take 318 ms, 14,000 imports and classes (374 KB) 165 ms, 8,000 closures with `use` in an array (210 KB) 123 ms, and 8,000 nested classes that use `self::` (453 KB) 232 ms.

Other shapes were not tried, so the limit is not proven for every file. One shape is known to exceed it, in PHP itself: `PhpToken::tokenize` takes 12.6 s for 38,000 repetitions of `[$a->icon($b]` (482 KB), and 16 ms when the square brackets are round ones. No extractor reads the Blade files yet, so S-102 has to measure again. The file check from the prototype is not needed.

A source file above 512 KB gives a warning and is not scanned. Its tokens can fill the memory, which stops the whole run: a 1.4 MB data file did so with a limit of 128 MB. At 512 KB the densest input tried took 94 MB. The largest file in the 60 projects has 293 KB. The reader stops after 512 KB, so a file of any size is not loaded; the limit also applies to the Blade files of S-102.

## Acceptance criteria

- A string counts only if its prefix is in the list passed in: `'line-through'` is not an icon.
- A prefix matches only as a whole segment followed by `-`.
- Strings in comments are not counted.
- The reported line is where the string with the icon name starts, or where the method name of a dynamic call stands. [S-102](S-102-blade-extractors.md) needs this to remove duplicates.
- `PhpString` does not accept `*.blade.php` files ([ADR-0004](../adr/0004-blade-string-extractor.md)).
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
- **Dynamic calls:** `icon()` and every method ending in `Icon`, except getters (`get...Icon`). Widened by the owner on 2026-12-20, because PHP ignores the case of method names: `icon` in any case, the ending `_icon` in any case, and no getter (`getIcon`, `GetIcon`, `get_icon`, `GET_ICON`). `silicon()` and `seticon()` do not count. In the 30 projects, 45 such calls are `icon()` and 6 are `descriptionIcon`, `modalIcon` or `hintIcon`, which the fixed list in `research/scan.py` misses.
  - Only calls count (`->`, `?->` and `::`), not declarations such as `function icon($name)`. A call without arguments passes no icon.
  - The rules look at the values the icon argument can give, not at conditions. A ternary or `match` is not dynamic if every result is known, whatever its condition contains.
  - Known: a plain string, `null`, `true`, `false`, a case of Filament's `Heroicon` enum, and `self::NAME` or `ClassName::NAME` if the same file gives it a plain string.
  - A string counts by its value, as PHP reads the escapes: `"bi-\x78"` is `bi-x`.
  - A part of a name in a known argument that is not one of its results, such as `'bi-'.$b` in `->icon('bi-'.$b ? 'x' : 'y')`, is not reported: it can only stand in a condition. Inside brackets it is reported, because a call or an assignment there can still pass it to an icon, as in `svg('bi-'.$b)`.
  - The expression of a dynamic usage is cut after 200 bytes. Nested calls repeat each other's text and could otherwise fill the memory.
  - Everything else is dynamic: a variable, a closure, a function or method call, a concatenation, and any other `X::NAME`. The tokenizer cannot tell an enum case from a constant of another class, so `Heroicon` is recognised by its import.
  - The icon names written inside a dynamic argument are also reported as exact.
- **Font Awesome** has two Iconify prefixes per style (`fa6-*` and `fa7-*`). The prefix data lists both, newest first, and the mapping card in the commands phase decides which one a project gets.
- **Prefix list** ([ADR-0005](../adr/0005-prefix-list-fallback.md)): the extractor receives the prefixes. The commands phase passes the sets in use, or all seven if there are none. Always passing all seven would make `'bi-weekly'` an icon in every project; passing only the sets in use would find nothing in a new project without a set package or lock file.
- **Linked files:** a symbolic link to a file outside the project is skipped with a warning, as linked directories are since S-101. A PHP file was not read before this card, so the extractor would otherwise report text from outside the project under a project path. Decided by the owner on 2026-12-21.
- **`spec/` in the package:** `.gitattributes` keeps it out of the release. The card that first reads the prefix data at runtime changes that.

## Open questions

None.
