#!/usr/bin/env bash
# Make the guardrails run by themselves.
#
# A guardrail a new developer has to remember is a guardrail that stops running
# on their second day. This installs a pre-commit hook so the checks run on
# every commit, in this checkout. It is safe to re-run, and it only ever
# installs a hook — it does not touch the repo, the server or the live site.
#
#   bash deploy/guardrails/install-hooks.sh
set -euo pipefail
cd "$(dirname "$0")/../.." || exit 2

hook=.git/hooks/pre-commit
mkdir -p .git/hooks

cat > "$hook" <<'HOOK'
#!/usr/bin/env bash
# Installed by deploy/guardrails/install-hooks.sh
exec bash deploy/guardrails/run-all.sh
HOOK

chmod +x "$hook"
echo "installed $hook"
echo "test it:  bash deploy/guardrails/run-all.sh"
