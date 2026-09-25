#!/usr/bin/env bash
# Edited the front end but forgot `npm run build`?  The live site would then run
# new PHP with old JavaScript — the repo would look right and the portal would
# behave wrong, which is the hardest kind of bug to explain to the owner.
#
# Incident: assets are committed under public/build and served from the webroot,
# so "the code is committed" and "the site is updated" are two different facts.
set -uo pipefail
cd "$(dirname "$0")/../.." || exit 2

newest_source=$(find resources lang vite.config.* package.json -type f -newer public/build/manifest.json 2>/dev/null | head -20)

if [ -z "$newest_source" ]; then
    echo "  ✓ public/build is newer than every source file"
    exit 0
fi

echo "  ✗ source files are newer than the built assets — run: npm run build"
echo "$newest_source" | sed 's/^/      /'
exit 1
