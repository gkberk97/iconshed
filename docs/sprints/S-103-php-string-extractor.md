# S-103: Known prefixes and `PhpString` extractor

**Goal:** find icon names in PHP strings, the most common form measured (75,573 usages), without matching ordinary strings.

## Scope

- Prefix data for the first seven sets in `spec/`: Heroicons, Font Awesome, Lucide, Remix, Tabler, Phosphor, Bootstrap Icons. Each entry has the blade-icons prefix and the Iconify prefix, verified against the set packages.
- A prefix provider that merges this data with prefixes passed in from the blade-icons config and the lock file.
- `PhpString`: strings with a known prefix in `*.php`, such as `->icon('heroicon-o-home')`.
- Dynamic forms such as `->icon(fn ...)` and `'heroicon-o-'.$name` are reported as dynamic.
- Out of scope: mapping full names to Iconify names.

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

- Tokenizer (`PhpToken::tokenize`) or regular expressions? Proposal: tokenizer, because it tells strings from comments; confirm with the timing above.
- The corpus showed false matches from short prefixes. Which of the seven sets need a stricter rule?
