#!/usr/bin/env bash
# Edited the front end but forgot `npm run build`?  The live site would then run
# new PHP with old JavaScript — the repo would look right and the portal would
# behave wrong, which is the hardest kind of bug to explain to the owner.
#
# Incident: assets are committed under public/build and served from the webroot,
# so "the code is committed" and "the site is updated" are two different facts.
set -uo pipefail
cd "$(dirname "$0")/../.." || exit 2

# Only what the bundler reads. resources/views and app/ are server-rendered —
# a Blade or PHP change does not need a rebuild, and a guard that fires on them
# is a guard people learn to ignore.
newest_source=$(find resources/js resources/css lang vite.config.* package.json tailwind.config.* -type f -newer public/build/manifest.json 2>/dev/null | head -20)

if [ -z "$newest_source" ]; then
    echo "  ✓ public/build is newer than every source file"
    exit 0
fi

echo "  ✗ source files are newer than the built assets — run: npm run build"
echo "$newest_source" | sed 's/^/      /'
exit 1
