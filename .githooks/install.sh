#!/bin/sh
# Copies the hook into this clone. "composer hooks" runs it, also again after a change to the hook. It does so through a
# Git alias, because Git for Windows brings a shell that only Git finds.
set -e

# "composer hooks" used to set this instead. It always goes, also when the script stops below, because with it Git
# ignores the user's own hooks.
if git config --unset-all core.hooksPath '^\.githooks$'; then
    others=$(git ls-files --others .githooks)
    if [ -n "$others" ]; then
        printf 'Git no longer runs hooks from ".githooks". To keep yours, move them to "%s":\n%s\n' "$(git rev-parse --git-path hooks)" "$others" >&2
    fi
fi

if folder=$(git config core.hooksPath); then
    echo "Git takes its hooks from \"$folder\" (core.hooksPath), so ours was not installed. Unless a hook there calls \"composer check\", pushes are not checked: remove that setting and run \"composer hooks\" again, or run the check yourself." >&2
    exit 1
fi

hook=$(git rev-parse --git-path hooks)/pre-push

# Every version of our hook has this line. Any other hook is the user's, also a link whose target is missing right now.
if { [ -e "$hook" ] || [ -L "$hook" ]; } && ! grep -q '^# Copied by "composer hooks"' "$hook" 2>/dev/null; then
    echo "There is another hook in \"$hook\", so ours was not installed. Unless it calls \"composer check\", pushes are not checked: add that call, or remove the hook and run \"composer hooks\" again." >&2
    exit 1
fi

mkdir -p "$(dirname "$hook")"
# Renamed at the end, so that a failure leaves the old hook in place. This also replaces a link, not its target.
new=$(mktemp "$hook.XXXXXX")
trap 'rm -f "$new"' EXIT
cp .githooks/pre-push "$new"
# Git ignores a hook that is not executable.
chmod 755 "$new"
mv -f "$new" "$hook"
