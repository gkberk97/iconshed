# ADR-0004: Add a `BladeString` extractor

- **Status:** accepted
- **Date:** 2026-12-20
- **Affects:** `docs/design.md`, "Tarayıcı mimarisi"; card S-102

## Context

The design gives `PhpString` the files `*.php`, without saying whether that includes `*.blade.php`. The tokenizer it uses sees the HTML of a Blade file as one block, so it cannot find names such as `<x-filament::button icon="heroicon-o-home">`, and no other extractor covers them.

In a random sample of 30 measured projects, 175 of 1,200 names (distinct per project), in 14 projects, appear only in such strings. Missing them breaks the target of 0 missed icons, and `--prune` could delete icons in use.

## Decision

- `PhpString` reads PHP files, not Blade files.
- A new extractor, `BladeString`, finds quoted names with a known prefix in `*.blade.php`.
- A usage that `BladeDirective` or `BladeComponent` also matches is reported once. S-102 decides how.
- A fragment such as `'heroicon-o-'` is reported as dynamic.

## Alternatives

- **Let `PhpString` read Blade files with a regular expression.** One extractor would hold two parsing methods.
- **Compile Blade to PHP first.** Needs `illuminate/view` in the core, which must stay free of Laravel, and loses the original line numbers.

## Consequences

- Seven extractors instead of six.
- Dynamic icons in other Blade attributes, such as `:icon="$icon"`, also need an owner. This is an open question in S-102.
- Text in a Blade file that only looks like an icon name can be a false match; S-107 measures how often.
