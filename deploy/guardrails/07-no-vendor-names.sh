#!/usr/bin/env bash
# A vendor name must not reach a customer's screen.
#
# Incident: the owner, looking at the importer's bill page on his phone, found
# "Paystack" printed in a customer-facing notice: "Nothing about the name of any
# integrated service should be mentioned — it can be said in a general way, like
# an instant online payment process." A customer who sees a provider's name
# learns something about our stack, and the name dates the moment the provider
# changes.
#
# This looks only at text a user can read: strings in the React pages and
# components, the views, and the English dictionary. Code identifiers
# (paystack_mode, route names, config keys, headers) are not user-facing and are
# deliberately left alone — a rename of those would be a large, risky change
# with no visible benefit.
set -uo pipefail
cd "$(dirname "$0")/../.." || exit 2

fail=0

# Providers we integrate with, plus the sales copy that named them.
# Pages/Owner/Integrations/ is exempt on purpose: that screen is the operator's
# own setup console, and it sends him to a named provider's developer site. You
# cannot "open Meta Developers" without saying Meta. What the owner objected to
# was a provider's name on a customer's screen.
EXEMPT='resources/js/Pages/Owner/Integrations'

for vendor in Paystack Arkesel Meta Twilio OpenAI; do
    hits=$(grep -rn --include='*.jsx' --include='*.js' \
            -E "(tu|t)\((['\"\`])[^'\"\`]*${vendor}" resources/js 2>/dev/null | grep -v "$EXEMPT" | head -5 || true)
    if [ -n "$hits" ]; then
        echo "  ✗ '$vendor' appears in user-facing copy:"
        printf '%s\n' "$hits" | sed 's/^/      /'
        fail=1
    fi

    views=$(grep -rn --include='*.blade.php' "${vendor}" resources/views 2>/dev/null | grep -v "$EXEMPT" | head -5 || true)
    if [ -n "$views" ]; then
        echo "  ✗ '$vendor' appears in a view:"
        printf '%s\n' "$views" | sed 's/^/      /'
        fail=1
    fi

    # The English dictionary is the copy shown when a translation is missing.
    if grep -q "\"${vendor}" lang/en.json 2>/dev/null; then
        echo "  ✗ '$vendor' appears in lang/en.json"
        fail=1
    fi
done

if [ "$fail" -eq 0 ]; then
    echo "  ✓ no provider name in any user-facing string"
    exit 0
fi
echo "      fix: say what the customer gets, not who provides it"
exit 1
