#!/usr/bin/env bash
# A component that was lifted out of a page must not still reach for the page's
# state. The real check lives in tools/guards/ so it can be run on its own.
set -uo pipefail
cd "$(dirname "$0")/../.." || exit 2
node tools/guards/extracted-components.mjs || exit 1
exit 0
