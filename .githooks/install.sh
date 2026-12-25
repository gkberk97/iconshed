#!/bin/sh
# Copies the hook into this clone. "composer hooks" runs it, also again after a change to the hook.
set -e

# "composer hooks" used to set this instead. Removed first, because "git rev-parse --git-path hooks" follows it.
git config --unset-all core.hooksPath '^\.githooks$' || true

if folder=$(git config core.hooksPath); then
    echo "Git takes its hooks from \"$folder\" (core.hooksPath), so the hook was not installed. Remove that setting and run \"composer hooks\" again, or run \"composer check\" yourself before a push." >&2
    exit 1
fi

hook=$(git rev-parse --git-path hooks)/pre-push

# Git knows every version of our own hook. Any other hook is the user's, also a link whose target is missing right now.
if { [ -e "$hook" ] || [ -L "$hook" ]; } && ! git cat-file -e "$(git hash-object --path=.githooks/pre-push "$hook" 2>/dev/null)" 2>/dev/null; then
    echo "There is another hook in \"$hook\", so ours was not installed. Call \"composer check\" from it, or remove it and run \"composer hooks\" again." >&2
    exit 1
fi

# So that Git knows this version next time, even if it is never committed.
git hash-object -w .githooks/pre-push >/dev/null

mkdir -p "$(dirname "$hook")"
# Removed first, because cp writes through a link and keeps the permissions of a file that is there.
rm -f "$hook"
cp .githooks/pre-push "$hook"
# Git ignores a hook that is not executable.
chmod +x "$hook"
