# S-112: Text scan for files the tokenizer cannot read

**Goal:** no file is left out of a scan because PHP's tokenizer cannot read it. The design allows no missed icon, and a skipped file can hide icons that are in use.

Requested by the owner on 2026-12-21, while reviewing [S-103](S-103-php-string-extractor.md). Must be done before the commands phase, which adds `--prune`.

## Scope

S-103 skips two kinds of files with a warning, because `PhpToken::tokenize` can stop the whole run on them:

- **Files above 512 KB.** Their tokens can fill the memory, which PHP cannot catch: a 1.4 MB data file went over a limit of 128 MB. The reader does not read past 512 KB; the limit also applies to the Blade files of S-102.
- **Files with a syntax error above 8 KB.** The tokenizer takes time that grows with the square of the closing brackets that do not match: 3.3 s for 16 KB of unmatched `)`, and on 512 KB of `(}` over 15 minutes or a crash.

A third kind is read but loses names: **a broken file with an unclosed or misplaced quote or comment**. Each of these reports nothing today, not even the quoted name:

- `$x = 'oops; $a->icon('heroicon-o-home');`: the next quote closes the string, so the name is read as bare words.
- `$x = 'oops;` + newline + `$a->icon('heroicon-o-home');` + newline + `$c = d';`: every quote is closed, but the wrong ones are paired.
- `$x = "oops; $a->icon('heroicon-o-home'); $b`: an unclosed interpolated string, split into parts.
- `/* oops $a->icon('heroicon-o-home');`: an unclosed comment.
- `return ['icon' => 'heroicon-o-home, 'label' => 'x'];` and `$i = heroicon-o-home';`: the name itself lost a quote.

Found by the independent review of S-103 on 2026-12-22; added here by the owner on 2026-12-22.

Proposal: such a file is not skipped but scanned as text, as the regular expression of the S-103 prototype did. Every broken file the tokenizer reads, up to 8 KB, is also scanned this way as a whole, in addition to its tokens: no token tells reliably where a quote went wrong. The text scan does not pair quotes or look for the ends of heredocs and nowdocs, so that a stray quote, such as the one in `Don't`, or a `<<<` that PHP never reads cannot hide a name. It reads the whole file twice: as written, and with the escapes of double quotes decoded everywhere by the rules of `StringEscapes`, such as `\x68eroicon-o-home` or `heroicon-o-\x68ome`. In each reading it takes every run of text that starts with a known prefix, quoted or not, and ends at the first character an icon name cannot hold, such as `heroicon-o-home` in `'heroicon-o-home, 'label'` above. Every whole name that either reading gives is reported, also when the two give different names, such as `heroicon-o-arrow` and `heroicon-o-arrow-up` for `"heroicon-o-arrow\x2dup"`. A run that is no whole name reports a dynamic usage, such as `'heroicon-o-' . $type`, and so does a whole name followed by `.`, `%`, `{` or `$`, directly or after its closing quote or heredoc marker and any whitespace or comment, such as `'heroicon-o-arrow' . $dir` or `"heroicon-o-arrow{$dir}"`, as in the fragment rules of S-103. A usage from the decoded reading is placed at its offset and line in the file as written. In a broken file, and in every file the tokenizer does not read, the scan also reports every icon name it finds as text by the name rule of `IconCalls::isIconName`, such as `->icon(`, `::prefixIcon (` or `icon $name`, without requiring `->` or `(` and with any whitespace or comment between them, since a usage too many is better than a lost one. A usage both scans find is reported once, as the tokens give it: a text usage is the same as a token usage when both give the same name and the text usage lies within the bytes of the single string token, or heredoc or nowdoc body, the name came from, or when both are dynamic and start at the same call name or at the same string, its quote or `<<<` marker not counted. A text usage found in a string that stays open to the end of the file, such as `tabler-home` in `$x = "heroicon-o-$a; $b->icon('tabler-home');`, is therefore still reported.

- Every file with a syntax error, and every file the tokenizer does not read, gets a warning of a new `ScanWarning` kind that marks the scan as incomplete, so that the commands phase can refuse to prune (sprint README, "Pruning after an incomplete scan"), whether the tokenizer read the file or not: a call hidden in a string, such as `$x = 'oops; $a->icon($name);`, is seen by neither scan as a call with its argument.
- Names in comments count too. That reports more usages than there are, which is the safe side.
- A text scan cannot tell what a call such as `->icon($x)` passes. The file therefore keeps a warning, and the commands phase must not prune while such a warning exists (sprint README, "Pruning after an incomplete scan").
- The reader reads larger files up to a new upper limit, which the card sets from measurements.
- Blade files above the limit get the same treatment, so this card follows S-102.

Measured on 2026-12-21, i5-13400F, PHP 8.5.4, OPcache off, median of 5 runs, reading the matches one by one:

| Input | Time | Peak memory |
| --- | --- | --- |
| 4 MB icon list, 200,000 names | 47 ms | 67 MB |
| 4 MB of unmatched `)` | 0 ms | 13 MB |
| 4 MB of `(}` | 0 ms | 13 MB |

Collecting all matches at once with `preg_match_all` went over 128 MB on the 4 MB icon list, so the matches must be read one at a time. The memory then grows with the number of names found, which the new upper limit must take into account.

Out of scope: the rule for `--prune` itself, which belongs to the commands phase.

## Acceptance criteria

- A PHP file above 512 KB and a file with a syntax error above 8 KB report their icon names by the text rules above, each with a warning of the new kind that says the scan may be incomplete.
- A Blade file above 512 KB also reports the unquoted names of S-102, such as `<x-heroicon-o-home />`, and a file with Filament enum cases (S-104) reports them, so that the names the design requires are not lost with the file. Added after CodeRabbit's review of S-103 on 2026-12-21.
- Every file with a syntax error up to 8 KB gets a warning of the new kind, which a test can tell from other warnings.
- A usage both scans find gives one usage: `$a->icon($name; )` gives `$name;` once.
- A 600 KB file with `'heroicon-o-home,` reports `heroicon-o-home`.
- A broken file with `$x = 'oops; $y = "heroicon-o-\x68ome";` reports `heroicon-o-home`.
- A broken file with `$x = 'oops; // <<<'X'` and, below it, a heredoc with the line `heroicon-o-\x68ome` reports `heroicon-o-home`.
- A file above 8 KB with a syntax error and `$y = "heroicon-o-\x68ome;` reports `heroicon-o-home`.
- A file above 512 KB with a nowdoc line `Don't` before `$i = 'heroicon-o-' . $type;` reports a dynamic usage.
- A broken file up to 8 KB whose syntax error comes after `<<<'X'`, the line `    heroicon-o-home` and `    X;` reports `heroicon-o-home` once, at the `<<<` line.
- A 600 KB file reports `heroicon-o-home` for `"\x68eroicon-o-home"`, both `heroicon-o-arrow` and `heroicon-o-arrow-up` for `"heroicon-o-arrow\x2dup"`, and a dynamic usage for `'heroicon-o-arrow'.$dir`.
- A broken file up to 8 KB with `$x = "heroicon-o-$a; $b->icon('tabler-home');` reports `tabler-home`, and one with `$x = <<<X`, the line `heroicon-o-$a` and `$b->icon($name);` with no closing marker reports two dynamic usages.
- A 600 KB file reports a dynamic usage for `'heroicon-o-arrow' . $dir`, and `heroicon-o-home` for `$y = "heroicon-o-\x68ome";` at its own line after `$a = "x\n\n";` on the line above.
- `$x = 'oops; $a->icon('heroicon-o-' . $type);` reports a dynamic usage.
- Each input of the third kind reports `heroicon-o-home`, with the same warning. `/* oops $a->icon($name);` reports a dynamic usage for the call found as text, and the warning that blocks pruning.
- A file above the new upper limit still gets a warning and is not read.
- Time and peak memory for the largest allowed file are measured and within the design's targets.
- Results for files without a syntax error, up to 512 KB, do not change.

## Tests

Extractor tests for a large file, a broken file above 8 KB and a file above the new upper limit, with names in strings and comments, and one for each input of the third kind. `PhpStringExtractorTest::test_warns_about_a_syntax_error_and_still_finds_icons` expects no usage for a name in a comment of a broken file; under this card the name is reported, so that expectation changes by design. Reader tests for the new upper limit.

## Dependencies

S-103, and S-102 for the Blade files.

## Open questions

- The new upper limit for reading a file.
- Whether a Blade file above the limit is scanned by the same text scan or by a Blade-specific one.
