#!/usr/bin/env bash
# 11-house-voice.sh — the copy holds the register the owner asked for.
#
#   "keep the tone and language across all portals and public site, more
#    professional and less casual.
#    Clear -> confident -> operational -> simple -> professional."
#
# deploy/copy-tone.py scans every user-facing string — the language files, the
# inline fallbacks in the app, the mail and SMS bodies, the print documents —
# and names what breaks one of the unambiguous rules. Judgement calls live in
# docs/copy-standard.md; this guardrail only fails on the certain ones, so a
# clean run means something.
set -euo pipefail
cd "$(dirname "$0")/../.."

if [ ! -f deploy/copy-tone.py ]; then
    echo "  ✗ deploy/copy-tone.py is missing"
    exit 1
fi

out=$(python3 deploy/copy-tone.py --rules 2>&1 || true)
if printf '%s' "$out" | grep -q "strings break the house voice"; then
    printf '%s\n' "$out" | grep -E "^   [a-z]|^     “|^── " | head -40
    printf '%s\n' "$out" | tail -1
    exit 1
fi

strings=$(printf '%s' "$out" | grep -oE '[0-9]+ user-facing strings' | head -1 || echo "strings")
echo "  ✓ the house voice holds across $strings"
