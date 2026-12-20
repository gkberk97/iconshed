# iconshed

Use any Iconify icon in Laravel, ship only the ones you use.

> **Status: in development, not usable yet.** There is no release, and the commands described in the design document do not exist yet.

iconshed will find the icons your Blade, PHP and Filament code actually uses, write only those to your project as SVG files, and remove the ones you no longer use. It is built on [blade-icons](https://github.com/driesvints/blade-icons) and [Iconify](https://iconify.design).

The plan, the measurements behind it and the open decisions are in the [design document](docs/design.md) (in Turkish).

## Requirements

- PHP 8.2+
- Laravel 11, 12 or 13. Laravel 11 no longer gets security fixes; we recommend 12 or later.

## License

MIT, see [LICENSE](LICENSE). Icons keep the license of the set they come from.
