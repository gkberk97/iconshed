# S-121: Icon sets of the running application

**Goal:** the commands know every set that blade-icons can draw in this project, with the prefix that the project uses.

Settles F-04 of the [known findings](../known-findings.md).

## Scope

- The Laravel adapter reads the prefixes and folders of all sets from the blade-icons `Factory` of the running application: set packages, sets in `config/blade-icons.php`, and prefixes that the project has changed. The icon names come from the files in these folders, not from the list that `icons:cache` writes, because that list can be old.
- For each set it also finds the package that brings it, and who requires that package. [S-122](S-122-icons-list.md) needs both. A set belongs to the package whose folder holds its files. Composer's `vendor/composer/installed.json`, which Laravel's package discovery reads too, has the folder and the requirements of every package, and the project's `composer.json` has its own requirements. A set outside every package belongs to the project.
- `src/Core/` gets all this as typed values. It does not know blade-icons.
- `Factory::all()` is marked `@internal`, so a test with the lowest and the newest supported version of blade-icons guards the use.
- A set whose prefix is empty or holds a dash is skipped with a warning, since `KnownPrefixes` throws for it. blade-icons accepts such a set but does not find it by its prefix.
- A set on a Laravel disk (`disk`) is skipped with a warning, because the disk can lie on another server. When the `Factory` is created, code of other packages runs: blade-icons asks such a disk for the folder of the set, and the package that adds the set may create that folder, as an icon picker in one of the 60 projects does. The code of iconshed does neither. The design says so, and the README of the release does too.
- Out of scope: names without a prefix, as in `@svg('camera')`. blade-icons looks for them in the set called `default`. None of the 60 projects has one, so they are a known limit in the [README](../../README.md).
- A set of the project's own counts like any other.
- blade-icons throws while it creates the `Factory` if a set is set up wrongly, for example if its folder is missing. If the application still starts, the adapter turns that into a typed result with the name of the set, and the commands end with 1 and say what to do. If a provider of the application uses views while it starts, as with `View::share()`, the exception of blade-icons comes before the command runs.
- If the owner agrees, an ADR replaces [ADR-0005](../adr/0005-prefix-list-fallback.md), which uses the seven sets of `spec/` in a project without a set and plans a config key for further sets. A command then says that no icon set is installed, and the key is not needed.

## Acceptance criteria

- In an application with Heroicons and one set in its own config both prefixes are known, also after `php artisan config:cache` and `php artisan icons:cache`.
- In the same application Heroicons belongs to its package, and the result says whether the project itself, another package or both require it. The set from the config belongs to no package.
- With a changed prefix the names are found under the new one.
- A set whose folder is missing gives the typed result and no exception, if the application itself starts.
- An icon in a subfolder of a set is known by its name with a dot, as blade-icons draws it.
- An icon that was added after `php artisan icons:cache` is known.

## Tests

Testbench tests with a small set in a temporary folder, for each criterion above and for a prefix that is empty or holds a dash.

## Dependencies

None.

## Open questions

- What happens with a name whose set is not installed, such as `lucide-house` after `composer remove`? The page fails, but `'bi-weekly'` looks the same in a project without Bootstrap Icons. Proposal: `icons:check` lists it as doubtful. That needs the prefix data of `spec/` in the released package: `.gitattributes` must stop leaving it out, and `tests/EndToEnd/install.sh` lists the released files.
