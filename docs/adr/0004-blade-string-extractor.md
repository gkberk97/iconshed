# ADR-0004: Find icons in all Blade strings

- **Status:** accepted
- **Date:** 2026-12-20
- **Affects:** `docs/design.md`, "Tarayıcı mimarisi"; card S-102

## Context

The design gives `PhpString` the files `*.php`, without saying whether that includes `*.blade.php`. The tokenizer it uses sees the HTML of a Blade file as one block, so it cannot find names such as `<x-filament::button icon="heroicon-o-home">`, and no other extractor covers them.

In a random sample of 30 measured projects, 175 of 1,200 names (distinct per project), in 14 projects, appear only in such strings. Missing them breaks the target of 0 missed icons, and `--prune` could delete icons in use.

## Decision

- `PhpString` reads PHP files, not Blade files. A Blade file is one that ends in exactly `.blade.php`, as Laravel tells them apart by the path it opens. `menu.Blade.php` can be both: opened by its path it runs as plain PHP, and found by the name of the view, where the file system ignores case, it is Blade. So it is read as a PHP file and as a Blade file ([S-102](../sprints/S-102-blade-extractors.md)).
- A new extractor, `BladeString`, finds quoted names with a known prefix in `*.blade.php`.
- A usage that `BladeDirective` or `BladeComponent` also matches is reported once: the scanner removes an exact usage with the same file, line and name as an earlier one.
- A fragment such as `'heroicon-o-'` is reported as dynamic, and so are attributes such as `:icon="$icon"` and calls such as `->icon($icon)` in Blade files. The sample has 155 of these; without an owner they would be lost silently.
- `FilamentEnum` reads Blade files too, as in `:icon="Heroicon::OutlinedHome"`.

## Alternatives

- **Let `PhpString` read Blade files with a regular expression.** One extractor would hold two parsing methods.
- **Compile Blade to PHP first.** Needs `illuminate/view` in the core, which must stay free of Laravel, and loses the original line numbers.

## Consequences

- Seven extractors instead of six.
- Text in a Blade file that only looks like an icon name can be a false match; S-107 measures how often.

## Since ADR-0007

Added on 2026-12-25. What counts as an icon in a Blade file stays as decided here. How it is read is open again: [S-102](../sprints/S-102-blade-extractors.md) proposes one extractor for views instead of three, and [S-119](../sprints/S-119-missed-php-forms.md) a rule on the name of the class instead of `FilamentEnum`. A new ADR records it if the owner agrees. By the rule on rare forms in [ADR-0007](0007-first-release-scope.md), a view named like `menu.Blade.php` gets no code: none of the 60 projects has one.
