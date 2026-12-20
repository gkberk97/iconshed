#!/usr/bin/env bash
# Installs the files of the last commit, as a release would contain them, into a new Laravel application.
# Usage: tests/EndToEnd/install.sh [laravel major version]
set -euo pipefail

laravel="${1:-13}"
repository="$(git -C "$(dirname "$0")" rev-parse --show-toplevel)"
work="$(mktemp -d)"
trap 'rm -rf "$work"' EXIT

fail() {
    echo "FAILED: $1" >&2
    exit 1
}

step() {
    echo "==> $1"
}

step "Released files"
mkdir "$work/package"
git -C "$repository" archive HEAD | tar -x -C "$work/package"
expected="CHANGELOG.md LICENSE README.md composer.json config src"
actual="$(cd "$work/package" && LC_ALL=C ls -A | xargs)"
[ "$actual" = "$expected" ] || fail "the release contains \"$actual\", expected \"$expected\""

step "Install into Laravel $laravel"
composer create-project "laravel/laravel:^$laravel.0" "$work/app" --prefer-dist --no-interaction --no-progress
cd "$work/app"
composer config repositories.iconshed \
    '{"type": "path", "url": "../package", "options": {"symlink": false, "versions": {"gkberk97/iconshed": "1.0.0"}}}'
composer require gkberk97/iconshed:1.0.0 --no-interaction --no-progress

# From here on the application has only what a production server has.
composer install --no-dev --no-interaction --no-progress
export APP_ENV=production APP_DEBUG=false

step "Every class loads without development packages"
php "$repository/tests/EndToEnd/load-classes.php" "$work/app"

step "Service provider is discovered"
grep -q 'IconshedServiceProvider' bootstrap/cache/packages.php || fail "Laravel did not discover the service provider"

step "Default config is loaded without publishing it"
php artisan config:show iconshed >/dev/null || fail "the service provider does not load the config"

step "Config can be published"
php artisan vendor:publish --tag=iconshed-config --no-interaction
cmp config/iconshed.php "$work/package/config/iconshed.php" || fail "the published config differs from the released one"

step "Application can be cached and started"
php artisan optimize --no-interaction
php artisan config:show iconshed >/dev/null || fail "the cached config has no iconshed key"

echo "OK: iconshed works in a new Laravel $laravel application"
