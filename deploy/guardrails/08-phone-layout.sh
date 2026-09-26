#!/usr/bin/env bash
# No screen may break on a phone.
#
# The owner, twice: "this app is supposed to be best look and experience on
# mobile … anything you do henceforth, mobile display, feel and experience must
# be top most priority", and then "you may audit every aspect of the app to see
# when something is not looking good … on mobile."
#
# An audit nobody re-runs is a photograph. This runs the audit — every page in
# resources/js/Pages, at 390×844, with the real stylesheet — and fails the
# commit if any screen scrolls sideways, pushes content past the edge, overlaps
# two controls, clips a field inside a box too small for it, or leaves a
# control buried under the fixed bottom bar.
#
# It was written because a real defect reached the owner's phone: a form grid
# that collapsed to one column on a phone still asked for two, so the browser
# invented a phantom column and half the fields on the consolidation screen
# rendered with no width at all. Nothing in the test suite could see that. This
# could.
set -uo pipefail
cd "$(dirname "$0")/../.." || exit 2

# The Chromium the harness drives is downloaded outside the repository, so a
# commit made from a fresh shell (no PUPPETEER_CACHE_DIR, no LD_LIBRARY_PATH)
# used to fail this guardrail with "a screen breaks on a phone" when nothing
# was broken — the browser simply would not start. Point the harness at the
# download if it is there; a machine that has it on its normal path is not
# touched.
[ -d "$HOME/.cache/puppeteer" ] && export PUPPETEER_CACHE_DIR="${PUPPETEER_CACHE_DIR:-$HOME/.cache/puppeteer}"
if [ -z "${LD_LIBRARY_PATH:-}" ] && [ -d "$HOME/.local/chrome-libs/usr/lib/x86_64-linux-gnu" ]; then
    export LD_LIBRARY_PATH="$HOME/.local/chrome-libs/usr/lib/x86_64-linux-gnu"
fi

if [ ! -d preview/mobile-audit/dist ]; then
    echo "  · building the audit harness (first run)"
    npx vite build --config preview/mobile-audit/vite.config.mjs >/dev/null 2>&1 || {
        echo "  ✗ the audit harness would not build — run: npx vite build --config preview/mobile-audit/vite.config.mjs"
        exit 1
    }
fi

if [ ! -d public/build/assets ]; then
    echo "  ✗ public/build/assets is missing — run: npm run build"
    exit 1
fi

cd preview/mobile-audit || exit 2
out=$(node check.mjs 2>&1)
status=$?

if [ "$status" -eq 0 ]; then
    echo "  ✓ every screen holds up at 390×844 ($(printf '%s' "$out" | grep -o 'mobile audit — [0-9]* pages' | head -1))"
    exit 0
fi

echo "  ✗ a screen breaks on a phone:"
printf '%s\n' "$out" | sed -n '/PAGES WITH LAYOUT FINDINGS/,/^TAP TARGETS/p' | head -40 | sed 's/^/      /'
echo "      full report: preview/mobile-audit/check.mjs  (readings in findings.json, screenshots in shots/)"
exit 1
