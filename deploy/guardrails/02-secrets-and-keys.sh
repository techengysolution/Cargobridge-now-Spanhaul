#!/usr/bin/env bash
# Nothing secret may be committed. Ever.
#
# The push key and the server login key are deliberately kept in the workspace
# (/home/user/keys) so a fresh session can deploy without the owner, and they
# have been one `git add -A` away from GitHub more than once.
set -uo pipefail
cd "$(dirname "$0")/../.." || exit 2

fail=0

staged=$(git diff --cached --name-only 2>/dev/null || true)

for forbidden in '.env' 'keys/' '.pem' 'id_rsa' '.netrc'; do
    hit=$(printf '%s\n' "$staged" | grep -F "$forbidden" | grep -v '^\.env\.example$' || true)
    if [ -n "$hit" ]; then
        echo "  ✗ staged path matches '$forbidden':"
        printf '%s\n' "$hit" | sed 's/^/      /'
        fail=1
    fi
done

# A PEM private key inside staged content is the same disaster with a different name.
if [ -n "$staged" ]; then
    while IFS= read -r file; do
        [ -f "$file" ] || continue
        if head -c 200 "$file" 2>/dev/null | grep -q 'BEGIN .*PRIVATE KEY'; then
            echo "  ✗ $file contains a private key"
            fail=1
        fi
    done <<< "$staged"
fi

if [ "$fail" -eq 0 ]; then
    echo "  ✓ no .env, key material or accidental private key in the staged changes"
    exit 0
fi
exit 1
