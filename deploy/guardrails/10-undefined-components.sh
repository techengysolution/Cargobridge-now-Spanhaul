#!/usr/bin/env bash
# A JSX tag that is never imported is a blank screen on the branch that reaches
# it. The real check lives in tools/guards/ so it can be run on its own.
set -uo pipefail
cd "$(dirname "$0")/../.." || exit 2
node tools/guards/undefined-components.mjs || exit 1
exit 0
