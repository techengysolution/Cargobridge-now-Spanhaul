#!/usr/bin/env bash
# Everything that must pass before a commit goes to GitHub.
#
#   bash deploy/guardrails/run-all.sh              # offline checks
#   bash deploy/guardrails/run-all.sh --with-bed   # also check the test bed
#
# Exit status is non-zero if any check fails, so it can be used from a hook.
set -uo pipefail
cd "$(dirname "$0")" || exit 2

with_bed=0
[ "${1:-}" = "--with-bed" ] && with_bed=1

echo "guardrails — $(date -u '+%Y-%m-%d %H:%M UTC')"
failed=0

for check in 01-build-freshness.sh 09-css-parses.sh 02-secrets-and-keys.sh 03-debug-residue.sh 04-extracted-components.mjs 06-no-absolute-staging.sh 07-no-vendor-names.sh 08-phone-layout.sh 11-house-voice.sh; do
    echo "→ $check"
    bash "$check" || failed=$((failed + 1))
done

if [ "$with_bed" -eq 1 ]; then
    echo "→ 05-stale-test-bed.sh"
    bash 05-stale-test-bed.sh || failed=$((failed + 1))
else
    echo "→ 05-stale-test-bed.sh (skipped — pass --with-bed)"
fi

echo
if [ "$failed" -eq 0 ]; then
    echo "all guardrails passed"
    exit 0
fi
echo "$failed guardrail(s) failed — fix them before committing"
exit 1
