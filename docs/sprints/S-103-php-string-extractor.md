# S-103: Known prefixes and `PhpString` extractor

**Goal:** find icon names in PHP strings, the most common form measured (75,573 usages), without matching ordinary strings. That count includes strings in Blade files, see the finding in [S-102](S-102-blade-extractors.md).

## Scope

- Prefix data for the first seven sets in `spec/`: Heroicons, Font Awesome, Lucide, Remix, Tabler, Phosphor, Bootstrap Icons. Each entry has the blade-icons prefix and the Iconify prefix, verified against the set packages.
- A prefix provider that merges this data with prefixes passed in from the blade-icons config and the lock file.
- `PhpString`: strings with a known prefix in `*.php`, such as `->icon('heroicon-o-home')`.
- Dynamic forms such as `->icon(fn ...)` and `'heroicon-o-'.$name` are reported as dynamic.
- Out of scope: mapping full names to Iconify names.

## Findings

Prefixes, checked on 2026-12-20 in the default branch of each set package and in the Iconify API:

| Set | blade-icons prefix | Iconify prefix |
| --- | --- | --- |
| Heroicons | `heroicon` | `heroicons` |
| Font Awesome | `fas`, `far`, `fab` | `fa7-solid`, `fa7-regular`, `fa7-brands` |
| Lucide | `lucide` | `lucide` |
| Remix | `ri` | `ri` |
| Tabler | `tabler` | `tabler` |
| Phosphor | `phosphor` | `ph` |
| Bootstrap Icons | `bi` | `bi` |

`blade-fontawesome` 3.x ships Font Awesome 7 and needs Laravel 12 or later. Laravel 11 projects use 2.x, which ships Font Awesome 6; Iconify has that as `fa6-*`. The other Font Awesome prefixes (`fal`, `fad`, `fat` and the `sharp` ones) belong to the paid version and are left out.

Tokenizer or regular expressions, prototype on 1,000 PHP files (2.4 MB) from 30 measured projects. Median of 5 runs after one warm-up, Intel i5-13400F, PHP 8.5.4, OPcache off, WSL:

| Method | Time | Matches |
| --- | --- | --- |
| Regular expression | 7.2 ms | 265 |
| Tokenizer | 37 ms | 262 |
| Tokenizer, only for files containing a quoted prefix | 15 ms | 262 |

## Acceptance criteria

- A string counts only if its prefix belongs to a set in use: `'line-through'` is not an icon.
- A prefix matches only as a whole segment followed by `-`.
- Strings in comments are not counted.
- Scan time is measured (5 runs, median, environment recorded) and compared with the target: 1,000 Blade and 1,000 PHP files in under 2 seconds.

## Tests

Unit tests: both quote styles, arrays, `match` arms, named arguments, constants, concatenation, interpolation, heredoc, comments, look-alike strings, a file with a syntax error.

## Dependencies

S-101.

## Open questions

- Tokenizer (`PhpToken::tokenize`) or regular expressions? Proposal: tokenizer. It tells strings from comments, and all three methods are far below the 2 second target. The file check is added only if the real extractor needs it.
- The corpus showed false matches from short prefixes. Which of the seven sets need a stricter rule? Proposal: none for now. The whole string must be an icon name and the set must be in use. The 47 different `fa*`, `ri` and `bi` names in the 30 projects all look like icons. `'bi-weekly'` in a project that uses Bootstrap Icons would still match; S-107 measures how often this happens.
- Which calls count as dynamic? Proposal: `icon()` and every method ending in `Icon`, except getters (`get...Icon`). In the 30 projects, 45 such calls are `icon()` and 6 are `descriptionIcon`, `modalIcon` or `hintIcon`, which the fixed list in `research/scan.py` misses.
  - Dynamic: the argument contains a variable, a closure, a function or method call, or a concatenation.
  - Not dynamic: `null`, a plain string, an enum case, or a ternary or `match` whose results are all plain strings.
  - A closure is dynamic, and the icon names written inside it are also reported as exact.
  - A constant such as `self::ICON` is not dynamic if its value is a string in the same file; otherwise it is.
- Font Awesome has two Iconify prefixes per style (`fa6-*` and `fa7-*`). Proposal: the prefix data lists both, newest first, and the mapping card in the commands phase decides which one a project gets.
