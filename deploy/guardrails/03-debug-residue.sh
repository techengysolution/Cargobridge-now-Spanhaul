#!/usr/bin/env bash
# A debugging probe is not a test and not a feature. This finds the two shapes
# that have already caused trouble here.
#
# Incident: tests/Feature/ProbeClaimAuthTest.php was written on the test bed
# during the claim-flow work, printed to STDERR, was never deleted by the bed
# (the bed only unpacks, it never cleans), and ended up counted in every "suite
# is green" number quoted to the owner.
set -uo pipefail
cd "$(dirname "$0")/../.." || exit 2

fail=0

probes=$(find tests -name 'Probe*Test.php' 2>/dev/null || true)
if [ -n "$probes" ]; then
    echo "  ✗ probe test files present — a probe asserts nothing, it prints:"
    printf '%s\n' "$probes" | sed 's/^/      /'
    fail=1
fi

prints=$(grep -rn --include='*.php' -E 'fwrite\(STDERR|var_dump\(|(?<!->)\bdd\(' app 2>/dev/null | grep -v '/tests/' || true)
if [ -n "$prints" ]; then
    echo "  ✗ debug output left in app/:"
    printf '%s\n' "$prints" | sed 's/^/      /'
    fail=1
fi

logs=$(grep -rn --include='*.jsx' --include='*.js' -E 'console\.log\(' resources/js 2>/dev/null | grep -v 'preview/' || true)
if [ -n "$logs" ]; then
    echo "  ✗ console.log left in resources/js:"
    printf '%s\n' "$logs" | sed 's/^/      /'
    fail=1
fi

if [ "$fail" -eq 0 ]; then
    echo "  ✓ no probe tests, no debug prints, no console.log in the app"
    exit 0
fi
exit 1
