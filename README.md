# iconshed

Lists the icons a Laravel project uses, and finds unused icon packages and icon names that do not exist.

> **Status: in development, not usable yet.** There is no release and no command. The scanner reads PHP files; Blade views come next.

iconshed reads the Blade, PHP and Filament code of a project that draws its icons with [blade-icons](https://github.com/driesvints/blade-icons). The first release will have two commands:

- `php artisan icons:list` shows which icons are used and where, the places that draw an icon whose name is only known at run time, and the installed icon packages without a use.
- `php artisan icons:check` fails, for example in CI, when the code names an icon that its set does not have. On a page such a name usually ends in an error. If it is not certain that a name is wrong, the command only lists it.

Both commands only read your code. They download, write and delete nothing. After the first release we decide whether iconshed also copies the icons you use into your project, so that whole icon packages can go.

## Known limits

The scan does not run your code, so it cannot find every icon. It will not see:

- names that stand only in a database or in JavaScript files;
- a value that is only passed on, as in `['icon' => $item->icon]`. In a place that draws it, such as `->icon($icon)`, it is listed as known only at run time;
- a prefix that is put together or comes from a variable, as in `'bi' . '-' . $name` or `"{$set}-home"`;
- a complete name that other code continues, as in `$icon = 'bi-up'; echo $icon . '-fill';`. Only `bi-up` is found;
- placeholders other than those of `sprintf`, as in `'bi-{n}'` or `'bi-:name'`;
- the Iconify spelling `lucide:house`, and names without a prefix from the blade-icons set `default`, as in `@svg('camera')`;
- in views: attributes without quotes, the short form `:$icon`, and tags with a colon, as in `<x:heroicon-o-home />`;
- views whose file name ends in other letter case, such as `menu.Blade.php`. They are read as PHP files.

What gets support depends on what real projects use. If yours uses one of these forms, please open an issue with an example.

## Requirements

- PHP 8.2+
- Laravel 11, 12 or 13. Laravel 11 no longer gets security fixes; we recommend 12 or later.

## Development

```bash
composer install
composer check
```

Right after a security fix in a dependency, `composer install` can fail: Composer refuses the version with the problem, and `composer.json` holds back every release of the last two days (Composer 2.11 and later). Then run `composer update --no-cooldown` instead.

The rules for code and tests are in [AGENTS.md](AGENTS.md), the next steps in the [sprint cards](docs/sprints/README.md). The [design document](docs/design.md) (in Turkish) holds the plan and the measurements behind it.

## License

MIT, see [LICENSE](LICENSE).
