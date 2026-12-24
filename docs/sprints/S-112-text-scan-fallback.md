# S-112: Text scan for files the tokenizer cannot read

**Goal:** no file is left out of a scan because PHP's tokenizer cannot read it, as long as it is not above the new upper limit and the memory left allows a scan as text. The design allows no missed icon, and a skipped file can hide icons that are in use.

Requested by the owner on 2026-12-21, while reviewing [S-103](S-103-php-string-extractor.md). Must be done before the commands phase, which adds `--prune`.

## Scope

S-103 skips three kinds of files with a warning, because `PhpToken::tokenize` can stop the whole run on them:

- **Files above 512 KB.** Their tokens can fill the memory, which PHP cannot catch: a 1.4 MB data file went over a limit of 128 MB. The reader does not read past 512 KB; the limit also applies to the Blade files of S-102.
- **Files with a syntax error above 8 KB.** The tokenizer takes time that grows with the square of the closing brackets that do not match: 3.3 s for 16 KB of unmatched `)`, and on 512 KB of `(}` over 15 minutes or a crash.
- **Files up to 512 KB whose tokens may not fit into the memory left.** S-103 estimates it before it reads the tokens. The text scan makes no tokens, but it has to stay within `memory_limit` too: before each text scan, those of the fourth and fifth kind below included, it checks the memory left. A file that does not fit even so is not scanned as text and gives the warning that blocks pruning; one of the fourth or fifth kind keeps the results of its tokens. Every acceptance criterion below that expects names from a text scan assumes that it fits. How much it needs for each byte is to be measured.

A fourth kind is read but loses names: **a broken file with an unclosed or misplaced quote or comment**. Each of these reports nothing today, not even the quoted name:

- `$x = 'oops; $a->icon('heroicon-o-home');`: the next quote closes the string, so the name is read as bare words.
- `$x = 'oops;` + newline + `$a->icon('heroicon-o-home');` + newline + `$c = d';`: every quote is closed, but the wrong ones are paired.
- `$x = "oops; $a->icon('heroicon-o-home'); $b`: an unclosed interpolated string, split into parts.
- `/* oops $a->icon('heroicon-o-home');`: an unclosed comment.
- `return ['icon' => 'heroicon-o-home, 'label' => 'x'];` and `$i = heroicon-o-home';`: the name itself lost a quote.

A fifth kind is read in part: **a file with short open tags, scanned with `short_open_tag` off**. PHP gives the code after `<?` as text outside PHP, and S-103 only warns about it. Such a file is scanned as text as a whole, in addition to its tokens, as one of the fourth kind is, and its warning becomes one of the new kind. Added on 2026-12-24.

The fourth kind was found by the independent review of S-103 on 2026-12-22; added here by the owner on 2026-12-22.

Proposal: such a file is not skipped but scanned as text, as the regular expression of the S-103 prototype did. Every broken file the tokenizer reads, up to 8 KB, is also scanned this way as a whole, in addition to its tokens: no token tells reliably where a quote went wrong. The rules of the text scan:

- **No pairing.** It does not pair quotes or look for the ends of heredocs and nowdocs, so that a stray quote, such as the one in `Don't`, or a `<<<` that PHP never reads cannot hide a name.
- **Two readings.** It reads the whole file twice: as written, and with the escapes of double quotes decoded everywhere by the rules of `StringEscapes`, such as `\x68eroicon-o-home` or `heroicon-o-\x68ome`. A usage from the decoded reading is placed at its offset and line in the file as written.
- **Runs.** In each reading it takes every run of text that starts with a known prefix, quoted or not, with no letter or digit before it except as in "Names after a variable" below, and ends at the first character an icon name cannot hold, such as `heroicon-o-home` in `'heroicon-o-home, 'label'` above. It also ends before `->` and before dots that no letter or digit follows, so that `heroicon-o-home->label(` and `heroicon-o-home.` give the name. A run with dots inside also reports the part before each of them, as a name that may be continued: in `'heroicon-o-arrow.strtolower($dir)` a lost quote makes the concatenation look like a part of the name. The search goes on after the end of a run, so runs do not overlap. A run that is a whole name reports that name, also when the two readings give different names, such as `heroicon-o-arrow` and `heroicon-o-arrow-up` for `"heroicon-o-arrow\x2dup"`. A run that is no whole name reports a dynamic usage, such as `'heroicon-o-' . $type`.
- **Continued names.** A whole name that is or may be continued reports a dynamic usage in addition to the name. The tokens give only the dynamic usage there, but the text scan cannot tell a real continuation from a broken one, such as a missing comma before `...$more`, and must not lose the name. A name is continued by `.`, `%`, `{` or `$` directly after it, such as `"heroicon-o-arrow{$dir}"`, or by a `.` after its closing quote or closing heredoc marker, or after neither, with any whitespace, comments and closing brackets `)` before the `.`, also on the next line, such as `'heroicon-o-arrow' . $dir` or `('heroicon-o-arrow') . $dir`. Any identifier that starts the next line with text, after its indentation, is taken as a closing marker, since the scan does not know which heredoc is open.
- **Names after a variable.** A whole name directly after `}` or `]` reports a dynamic usage in addition to the name, since a variable in a string can end there, such as `"{$style}heroicon-o-home"` or `"$styles[0]heroicon-o-home"`: S-103 reports these as dynamic. In the decoded reading, a run whose first character is written as an escape also counts when a character that a variable name can hold (a letter, a digit, `_` or a byte from 0x80), written as such, stands directly before it, such as `"$style\x68eroicon-o-home"`, where the variable ends at the escape. It reports the same two usages, or only the dynamic one if it is no whole name. Added on 2026-12-24 after CodeRabbit's review of S-103.
- **Names in continued brackets.** A name may also be continued when a closing bracket, `)`, `]` or `}`, with a `.` after it comes between the name and the next `;` that ends a line, such as `['bi-x', 'bi-y'][$a] . $b`, `match ($a) { 1 => 'bi-x' } . $b` or `($a ? 'bi-x' : $c) . $b`: S-103 reports a dynamic usage for these too. Whitespace and comments can stand before the `.`; the 200 bytes below count from the bracket, and the name can be any distance before it. The scan does not pair the brackets, so a call such as `f('bi-x', g($a) . $b);` gives a usage too many. One walk from the end of the file finds the next such bracket for every name, so the time stays linear. The brackets and the `;` are looked for in the file as written, for the names of both readings. A `;` that ends a line inside a string, a comment or the body of a closure or class within the brackets can hide a continuation; the warning that blocks pruning covers it.
- **Bounded look ahead.** The scan looks for the `.` in the 200 bytes after the name, or after the closing bracket of the rule above. If they end before the scan can tell, for example inside a comment, its first `/` or a marker, the name may be continued. Without a bound the time grows with the square of the file size on names that are each followed by an unclosed comment.
- **Icon calls.** In a broken file, in one of the fifth kind, and in every file the tokenizer does not read, the scan also reports every word in either reading that ends in `icon`, in any case (`IconCalls::endsInIcon`), such as `->icon(`, `::prefixIcon (`, `icon $name` or `{"\x69con"}`, as a dynamic usage, without requiring `->` or `(`, since a usage too many is better than a lost one. Only a word directly after `->` or `::` must also be an icon name by `IconCalls::isIconName`, which leaves out getters and `favicon`: anywhere else it can be a part of a name in braces, as in `->{$side.'getIcon'}(`, which counts by the rules of S-103. A word that ends inside a run of either reading does not count, since `heroicon` itself ends in `icon`, also when it starts before the run, as `styleheroicon` does in the decoded reading of `"$style\x68eroicon-o-home"`, unless it comes after a dot, as in `'bi-a.icon($x)`, or ends the run, since it can then end a string of a name in braces, as in `->{'bi-icon'}($x)` and `->{$flag ? 'bi-icon' : 'other'}($x)`. The scan does not look for the braces, so an icon whose own name ends in `icon` gives a usage too many.
- **Blade files.** They, and files such as `menu.Blade.php` in any letter case, get the same text scan with two more rules, added after CodeRabbit's review of S-103 on 2026-12-23. A run can also start with the Iconify name of a known set and `:`, such as `lucide:house` in `<x-icon name="lucide:house" />`, and reports that name or, if it is no whole name, a dynamic usage. The start of a library component, `<`, any whitespace, `x-` or `x:` and one of the names S-102 recognises, reports a dynamic usage, whatever its attributes, since `:name="$item->symbol"` matches no other rule. The scan looks past the whitespace for 200 bytes, as for continued names, and reports a dynamic usage if they end before it can tell.
- **Calls of `svg`.** In Blade and PHP files alike, the word `svg`, in any case, with no letter, digit, `_` or `-` before it, and a `(` after it, with any whitespace and comments between them, reports a dynamic usage, whatever its argument: S-102 requires `@svg($icon)` and `svg($icon)` to be reported, and `IconCalls::isIconName` does not match `svg`. The scan looks for the `(` in the 200 bytes after the word, as for continued names, and reports a dynamic usage if they end before it can tell.
- **Enum cases.** Any class name followed by `::` and the name of a case that S-104 knows, with any whitespace and comments around the `::`, reports the names S-104 gives for that case, such as `H::OutlinedHome`. The scan does not look at the class name or at imports, since a broken file may hide an alias; a case of the same name in another enum is a usage too many. Any class name followed by `::from(`, `::tryFrom(`, `::cases(` or `::{`, the method in any case and with any whitespace and comments around the `::` and before the `(` or `{`, reports a dynamic usage. The scan looks for the `(` in the 200 bytes after the method, as for `svg`, and reports a dynamic usage if they end before it can tell. So does a `::` where the scan cannot tell within 200 bytes what stands on either side. The class name `Heroicon` ends in `icon`, so it is also found as an icon call wherever it stands, before a known case and in an import too: that is a usage too many there, and it keeps `Heroicon::` followed by anything else from being lost.
- **No silent failure.** A pattern that PCRE gives up on, as at its backtrack limit, must not lose usages. `StringEscapes::inDoubleQuotes` returns null for a whole file that holds `\u{` and 600,000 zeros. Its pattern, and those of the text scan, are written so that they do not backtrack; a failure that is still possible gives a dynamic usage for the file.
- **Once per reading.** A usage that both readings give is reported once: they start at the same offset in the file as written, and give the same name or are both dynamic. For a word that ends in `icon` the end counts instead of the start, since an escape can hide where it starts, as in `pre\x66ixIcon`. An escape inside a name can still give a dynamic usage next to the name, such as for `heroicon-o-\x68ome`, whose text as written stops at the escape.
- **Once per scan.** A usage that the text scan and the tokens both find, those of S-104 included, is reported once, as the tokens give it: names of an enum case are the same when both scans give them for the same case at the same place, and otherwise a text usage is the same as a token usage when both give the same name and the text usage lies within the bytes of the single string token, or heredoc or nowdoc body, the name came from, or when both are dynamic and start at the same call name, where every word inside the braces of a name such as `->{$side.'icon'}(` belongs to it, or at the same other word that S-111 reports, such as `Heroicon`, or at the same string, its opening brackets, quote or `<<<` marker not counted. The dynamic usage of a name after a variable starts later than its string, so it is the same as the dynamic usage of the tokens only when the name starts the first text of that string or heredoc, after nothing but variables and the indentation of a heredoc. The name itself is another usage and stays, and so does a name after a variable further on, which can belong to another statement when a quote or marker is missing. Every other dynamic usage of the text scan stays too, also inside an expression that the tokens report as dynamic, such as those at `'bi-x'` and `'bi-y'` in `($c ? 'bi-x' : 'bi-y') . $b` or at `'bi-'` in `->icon('bi-' . $x)`: these are usages too many, since in a broken file the expression can run over other statements. The names the text scan gives for an enum case do not replace a dynamic usage that S-104 gives for the same `::` because it could not resolve the class: the class can be another one, whose value the names do not tell. Two dynamic usages for the same `::` are one. A text usage found in a string that stays open to the end of the file, such as `tabler-home` in `$x = "heroicon-o-$a; $b->icon('tabler-home');`, is therefore still reported.

What follows for warnings and limits:

- Every file with a syntax error, every file of the fifth kind, and every file the tokenizer does not read, gets a warning of a new `ScanWarning` kind that marks the scan as incomplete, so that the commands phase can refuse to prune (sprint README, "Pruning after an incomplete scan"), whether the tokenizer read the file or not: a call hidden in a string, such as `$x = 'oops; $a->icon($name);`, is seen by neither scan as a call with its argument.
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

The table is from one reading. A prototype of the rules for names above, with both readings but without the icon calls, measured on 2026-12-22 on the same machine and in the same way:

| Input | Time | Peak memory |
| --- | --- | --- |
| 4 MB icon list, 220,000 names | 175 ms | 66 MB |
| 4 MB of `\n` escapes | 273 ms | 10 MB |
| 4 MB of names with an escaped first letter, 200,000 names | 333 ms | 64 MB |
| 4 MB of `bi-a/*`, 1,400,000 usages | 887 ms | 355 MB |

The offsets of the decoded reading are found by walking the escapes along with the matches, so no map of them is kept: a list of the positions alone took 32 MB for 4 MB of `\n`. The decoded text itself is a second copy of the file. On the 8,538 PHP files of the 60 projects of S-103, all read as text, the prototype found 4 names without quotes next to 7,555 with quotes, all 4 starting with `tabler-icons`.

Out of scope: the rule for `--prune` itself, which belongs to the commands phase.

## Acceptance criteria

- A PHP file above 512 KB and a file with a syntax error above 8 KB report their icon names by the text rules above, each with a warning of the new kind that says the scan may be incomplete.
- A Blade file above 512 KB also reports the unquoted names of S-102, such as `<x-heroicon-o-home />`, and a file with Filament enum cases (S-104) reports them, so that the names the design requires are not lost with the file. Added after CodeRabbit's review of S-103 on 2026-12-21.
- A 600 KB Blade file reports `lucide:house` for `<x-icon name="lucide:house" />`, and a dynamic usage for `@svg($name)`, for `{{ svg($name) }}` and for the library component with `:name="$item->symbol"`, also when it starts with `<x:` or `< x-`, or with 300 spaces after the `<`.
- A PHP file of 600 KB and a broken PHP file above 8 KB report a dynamic usage for `svg($name)`.
- Every file with a syntax error up to 8 KB gets a warning of the new kind, which a test can tell from other warnings.
- With `short_open_tag` off, `<? $a = 'heroicon-o-home'; $b->icon($c); ?>` reports `heroicon-o-home`, a dynamic usage and a warning of the new kind.
- A usage that both scans find, by the rule "Once per scan", gives one usage: `$a->icon($name; )` gives `$name;` once.
- A 600 KB file with `'heroicon-o-home,` reports `heroicon-o-home`.
- A broken file with `$x = 'oops; $y = "heroicon-o-\x68ome";` reports `heroicon-o-home`.
- A broken file with `$x = 'oops; // <<<'X'` and, below it, a heredoc with the line `heroicon-o-\x68ome` reports `heroicon-o-home`.
- A file above 8 KB with a syntax error and `$y = "heroicon-o-\x68ome;` reports `heroicon-o-home`.
- A file above 512 KB with a nowdoc line `Don't` before `$i = 'heroicon-o-' . $type;` reports a dynamic usage.
- A broken file up to 8 KB whose syntax error comes after `<<<'X'`, the line `    heroicon-o-home` and `    X;` reports `heroicon-o-home` once, at the `<<<` line.
- A 600 KB file reports `heroicon-o-home` for `"\x68eroicon-o-home"`, both `heroicon-o-arrow` and `heroicon-o-arrow-up` for `"heroicon-o-arrow\x2dup"`, and a dynamic usage for `'heroicon-o-arrow'.$dir`.
- A 600 KB file reports `heroicon-o-home` and a dynamic usage for each of `"{$style}heroicon-o-home"`, `"${style}heroicon-o-home"`, `"$styles[0]heroicon-o-home"`, `"$style\x68eroicon-o-home"` and `"$style_\x68eroicon-o-home"`, and only the name for `"{$style} heroicon-o-home"`. A broken file up to 8 KB with the first of them reports the name and one dynamic usage. One with `$x = <<<X`, the line `heroicon-o-$a` and `$y = "{$s}tabler-home";` with no closing marker reports `tabler-home` and two dynamic usages.
- A broken file up to 8 KB with `$x = "heroicon-o-$a; $b->icon('tabler-home');` reports `tabler-home`, and one with `$x = <<<X`, the line `heroicon-o-$a` and `$b->icon($name);` with no closing marker reports two dynamic usages.
- A 600 KB file with `$i = <<<X`, the line `heroicon-o-arrow` and `X . $dir;` reports `heroicon-o-arrow` and a dynamic usage, also with an indented marker, with `\r\n` line breaks, with the `.` on the line after the marker, and with a comment of 300 bytes before the `.`. With `X;` instead it reports only `heroicon-o-arrow`.
- A file above 8 KB whose syntax error is the missing semicolon of `$i = 'heroicon-o-home'` above the line `$y = 1;` reports `heroicon-o-home`.
- A file above 8 KB with a syntax error reports `heroicon-o-home` for `['heroicon-o-home' ...$more]` and for `$a->icon('heroicon-o-home->label('x');`, and `heroicon-o-arrow` and a dynamic usage for `$i = 'heroicon-o-arrow.strtolower($dir);`.
- A 600 KB file with `use Filament\Support\Icons\Heroicon as H;` and `->icon(H::OutlinedHome)` reports `heroicon-o-home`, and a dynamic usage for `H::from($x)` and for `H::cases()`, also with whitespace or a comment before the `(`, such as `H::from /* a */ ($x)`, `H::tryFrom ($x)` and `H::cases /* a */ ()`, with a comment of 300 bytes there, for `H::FROM($x)` and for `H:: {$x}`. A broken file up to 8 KB with `->icon(Heroicon::OutlinedHome)` reports the name once, next to the dynamic usage of the call (S-103) and that of the word `Heroicon`. One with `['icon' => H::OutlinedHome]` whose import is cut short reports the name, a dynamic usage, and one for the word `Heroicon` if the import still holds it.
- A 600 KB file with `\u{` and 510,000 zeros in a comment reports `heroicon-o-home` for `"\x68eroicon-o-home"`, and one with a single word of 500 KB reports a dynamic usage for `$x->icon($y)`.
- A 600 KB file with `$a = "x\n";`, `'heroicon-o-home'` and `'heroicon-o-' . $type` reports the name once and the dynamic usage once.
- A 600 KB file with `'heroicon-o-home'`, a comment of 300 bytes and `. $x` reports `heroicon-o-home` and a dynamic usage.
- The time of the text scan grows linearly with the file size for `bi-a/*`, for `bi-a)/*`, for `bi-`, for `svg/*` and for `H::from/*` repeated.
- A 600 KB file reports a dynamic usage for `'heroicon-o-arrow' . $dir`, and `heroicon-o-home` for `$y = "heroicon-o-\x68ome";` at its own line after `$a = "x\n\n";` on the line above.
- A 600 KB file reports `heroicon-o-home` and a dynamic usage for each of `['heroicon-o-home', 'x'][$a] . $b`, `match ($a) { 1 => 'heroicon-o-home' } . $b` and `($a ? 'heroicon-o-home' : $c) . $b`, also with 300 bytes between the name and the closing bracket, and only the name for `['heroicon-o-home', $a];` above the line `$c = f($a) . $b;`.
- `$x = 'oops; $a->icon('heroicon-o-' . $type);` reports a dynamic usage.
- A file above 8 KB with a syntax error reports a dynamic usage for `$a->{$side.'getIcon'}($value)`, for `$a->{$side.'favicon'}($value)`, for `$a->{"\x69con"}($value)`, for `$a->{"pre\x66ixIcon"}($value)` and, with the prefix `bi`, for `$a->{'bi-icon'}($value)` and `$a->{$flag ? 'bi-icon' : 'other'}($value)`, once each, and none for `$a->getIcon($value)`. A broken file up to 8 KB with the first of them reports it once.
- Each input of the fourth kind reports `heroicon-o-home`, with the same warning. `/* oops $a->icon($name);` reports a dynamic usage for the call found as text, and the warning that blocks pruning.
- A file above the new upper limit still gets a warning and is not read.
- Time and peak memory for the largest allowed file are measured with both readings, at least for an icon list, for escapes only, for names with escapes for `bi-a/*` repeated, for icon calls, `svg(` and the start of a library component repeated, and for line breaks only with one name, whose list of line starts takes memory, and are within the design's targets.
- A file up to 512 KB that S-103 skips for memory, with or without a syntax error, reports its quoted names, such as `heroicon-o-home`, with the warning that blocks pruning, if the text scan fits into the memory left.
- A file of any kind in the scope for which the text scan does not fit into the memory left gives the warning that blocks pruning and does not stop the run, checked with a real `memory_limit` in a process of its own.
- Results for files without a syntax error, up to 512 KB, that S-103 scans do not change, except for files of the fifth kind.

## Tests

Extractor tests for a large file, a file skipped for memory, a broken file above 8 KB and a file above the new upper limit, with names in strings and comments, one for each input of the fourth kind, and one for the fifth. `PhpStringExtractorTest::test_warns_about_a_syntax_error_and_still_finds_icons` expects no usage for a name in a comment of a broken file; under this card the name is reported, so that expectation changes by design. Reader tests for the new upper limit.

## Dependencies

S-103, S-102 for the Blade files, and S-104 for the enum cases.

## Open questions

- The new upper limit for reading a file.
- Whether the text scan reports every `::` that `class` does not follow as dynamic, as S-104 does in a broken file. Without that, a file the tokenizer does not read loses an alias of the enum with a case the enum data does not know, such as `H::NewCase`; only the warning that blocks pruning covers it.
