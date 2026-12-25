#!/bin/sh
# Copies the hook into this clone. "composer hooks" runs it, also again after a change to the hook. It does so through a Git
# alias, because Git for Windows brings a shell that only Git finds.
set -e

# "composer hooks" used to set this instead. It always goes, also when the script stops below, because with it Git ignores
# the user's own hooks.
git config --unset-all core.hooksPath '^\.githooks$' || true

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
# Removed first, because cp writes through a link and keeps the permissions of a file that is there.
rm -f "$hook"
cp .githooks/pre-push "$hook"
# Git ignores a hook that is not executable.
chmod +x "$hook"
