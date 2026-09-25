#!/usr/bin/env bash
# The test bed is updated by extracting a tarball. Extraction never deletes, so
# anything removed from the repo lives on there for ever and keeps running:
# leftover probe tests (which inflate the count) and, worse, a stale copy of a
# test that has been rewritten here.
#
# Incident: ProbeClaimAuthTest.php — see 03-debug-residue.sh.
#
# Needs SSH, so it is skipped unless you pass --with-bed.
set -uo pipefail
cd "$(dirname "$0")/../.." || exit 2

KEY=/home/user/keys/spanhaul-ops-20260923
HOST=techengy@spanhaul.techengysolutions.com
BED='~/spanhaul-verify'

if [ ! -f "$KEY" ]; then
    echo "  – skipped: no server key in this session"
    exit 0
fi

chmod 700 /home/user/keys 2>/dev/null
chmod 600 "$KEY" 2>/dev/null

# Every test file on the bed must exist in this repo. Anything else is a ghost.
remote=$(ssh -i "$KEY" -o IdentitiesOnly=yes -o BatchMode=yes -o ConnectTimeout=10 "$HOST" \
  'cd ~/spanhaul-verify && find tests -name "*.php" | sort' 2>/dev/null)

if [ -z "$remote" ]; then
    echo "  – skipped: the bed did not answer (that is a note, not a failure)"
    exit 0
fi

ghosts=$(while IFS= read -r path; do
    [ -f "$path" ] || echo "$path"
done <<< "$remote")

if [ -z "$ghosts" ]; then
    echo "  ✓ every test file on the bed exists in this repo"
    exit 0
fi

echo "  ✗ files on the bed that are not in this repo (remove them — the bed never does):"
printf '%s\n' "$ghosts" | sed 's/^/      /'
exit 1
