#!/usr/bin/env bash
# `git add -A` is banned here, and not as a style preference.
#
# Incident: after a workspace snapshot the live build directory shows 300–400
# `D public/build/...` deletions. They are an artefact of the snapshot, not a
# decision by anyone. `git add -A` commits them, the deploy syncs a webroot
# without those files, and browsers holding an old page lose their assets.
#
# This cannot stop you typing it, so it refuses to let the result through: it
# fails if the staged set contains deletions under public/build.
set -uo pipefail
cd "$(dirname "$0")/../.." || exit 2

deletions=$(git diff --cached --name-only --diff-filter=D -- public/build || true)

if [ -z "$deletions" ]; then
    echo "  ✓ no built asset is staged for deletion"
    exit 0
fi

echo "  ✗ public/build deletions are staged — almost certainly a snapshot artefact:"
printf '%s\n' "$deletions" | head -10 | sed 's/^/      /'
echo "      fix: git restore --staged public/build && stage explicit paths only"
exit 1
