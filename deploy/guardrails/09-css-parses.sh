#!/usr/bin/env bash
# The stylesheets must parse.
#
# This exists because of a real miss. Two sessions each appended a block of
# phone styles to the end of app.css and public-site.css. Keeping both blocks
# left the file with two @media blocks where it had one, and a closing brace
# went missing with a conflict marker. `npm run build` failed on
# "Unclosed block" — but the built assets had already been committed, so the
# deploy kept serving the last good bundle and the broken stylesheet reached
# GitHub. Nothing that runs afterwards could see it; the build only fails when
# someone runs a build.
#
# A stylesheet that does not parse is a five-second check away from being
# caught. So it is now the first thing checked.
set -uo pipefail
cd "$(dirname "$0")/../.." || exit 2

if ! command -v node > /dev/null; then
    echo "  · node not available — skipped"
    exit 0
fi

node --input-type=module -e '
import fs from "node:fs";
import path from "node:path";
import postcss from "postcss";

const dir = "resources/css";
const files = fs.readdirSync(dir).filter(f => f.endsWith(".css"));
let failed = 0;

for (const file of files) {
    const css = fs.readFileSync(path.join(dir, file), "utf8");
    const open = (css.match(/\{/g) || []).length;
    const close = (css.match(/\}/g) || []).length;
    try {
        postcss.parse(css, { from: path.join(dir, file) });
    } catch (error) {
        const where = error.line ? `${file}:${error.line}` : file;
        console.error(`  ✗ ${where} — ${error.reason || error.message}`);
        failed++;
        continue;
    }
    if (open !== close) {
        console.error(`  ✗ ${file} — ${open} opening braces against ${close} closing ones`);
        failed++;
        continue;
    }
    console.log(`  ✓ ${file} parses (${open} blocks)`);
}

process.exit(failed === 0 ? 0 : 1);
'
