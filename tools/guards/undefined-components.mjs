#!/usr/bin/env node
/* ════════════════════════════════════════════════════════════════════
   A JSX tag must be something the file can actually reach.

     node tools/guards/undefined-components.mjs

   Why this exists. On 26 September 2026 the importer's dashboard rendered
   `<ExternalLink />` in the customs-clearance card — a lucide icon that was
   never imported. Nothing failed at build time: it is a valid JSX tag, and a
   reference to a name that does not exist is only a problem when the branch
   runs. It runs for any importer who has a clearance on record, and when it
   runs the whole page unmounts with a white screen. Every existing test passed,
   because none of them rendered a dashboard with a clearance on it.

   The rule this enforces, for every .jsx under resources/js:

     a capitalised JSX tag must be either
       · imported in that file,
       · declared in that file (function/const/class),
       · or a known global (React's Fragment, a browser built-in, an Inertia
         head element used un-hyphenated…).

   It is deliberately a name check and not a type check: the point is to catch
   the missing import, which is the whole failure mode.

   `node --check`-style parsing is used so a tag inside a comment or a string is
   never mistaken for a tag — the first draft of this reported the word
   `<ExternalLink />` inside this very comment block.
   ════════════════════════════════════════════════════════════════════ */

import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const repo = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
const root = path.join(repo, 'resources/js');

const walk = (dir) => fs.readdirSync(dir, { withFileTypes: true }).flatMap((entry) => {
    const full = path.join(dir, entry.name);
    if (entry.isDirectory()) return walk(full);
    return entry.name.endsWith('.jsx') ? [full] : [];
});

/* JSX's own furniture and the handful of names a browser or React provides. */
const GLOBALS = new Set([
    'Fragment', 'React', 'Children', 'Suspense', 'StrictMode', 'ErrorBoundary',
]);

/* Comments and string bodies are not code. Strings matter here: the app has
   plenty of copy that contains something that looks like a tag. */
const stripComments = (source) => source
    .replace(/\/\*[\s\S]*?\*\//g, ' ')
    .replace(/(^|[^:])\/\/[^\n]*/g, '$1 ');

const stripStrings = (source) => source
    /* template literals first — they may contain ${…} with real code, which is
       rare enough here that dropping the lot is the safer trade */
    .replace(/`(?:\\[\s\S]|[^`\\])*`/g, '``')
    .replace(/'(?:\\[\s\S]|[^'\\\n])*'/g, "''")
    .replace(/"(?:\\[\s\S]|[^"\\\n])*"/g, '""');

/* Note the two passes: imports are read from the source with its strings
   INTACT (the module path is a string, and blanking it made every import look
   like it came from nowhere), while tags are read from the fully stripped
   source. Reading both from one pass reported 895 healthy tags as broken. */
const imported = (source) => {
    const names = new Set();
    const importRe = /import\s+([\s\S]*?)\s+from\s+['"][^'"]+['"]/g;
    let match;
    while ((match = importRe.exec(source))) {
        const clause = match[1];
        /* default + namespace */
        const def = clause.match(/^\s*([A-Za-z_$][\w$]*)/);
        if (def && !clause.trim().startsWith('{')) names.add(def[1]);
        const named = clause.match(/\{([\s\S]*)\}/);
        if (named) {
            for (const part of named[1].split(',')) {
                const name = part.trim().split(/\s+as\s+/).pop().trim();
                if (name) names.add(name);
            }
        }
        const namespace = clause.match(/\*\s+as\s+([A-Za-z_$][\w$]*)/);
        if (namespace) names.add(namespace[1]);
    }
    return names;
};

/* A component handed in through props is bound by *renaming* it while
   destructuring — `({ icon: Icon })`, `setup({ el, App })`. The name is then a
   local binding, not a missing import. The test for that is deliberately tight:
   the braces must be a parameter pattern (the closing brace is followed by `)`
   or `=>`). An object *literal* ends with `}`, `,` or a tag, and a name inside
   one is a reference — which is exactly the case this guard must not excuse. */
const rebound = (source) => {
    const names = new Set();
    const braces = /\{([^{}]*)\}/g;
    let match;
    while ((match = braces.exec(source))) {
        const after = source.slice(braces.lastIndex).match(/^\s*(\S)/);
        if (!after || ![')', '=', '>'].includes(after[1][0])) continue;
        const isParameter = after[1] === ')' || source.slice(braces.lastIndex).trimStart().startsWith('=>');
        if (!isParameter) continue;
        for (const part of match[1].split(',')) {
            const rename = part.match(/^\s*[\w$]+\s*:\s*([A-Za-z_$][\w$]*)\s*(?:=[^,]*)?$/);
            if (rename) { names.add(rename[1]); continue; }
            /* shorthand — `setup({ el, App, props })` binds all three */
            const plain = part.match(/^\s*([A-Za-z_$][\w$]*)\s*(?:=[^,]*)?$/);
            if (plain) names.add(plain[1]);
        }
    }
    return names;
};

const declared = (source) => {
    const names = new Set();
    const patterns = [
        /(?:^|\n)\s*(?:export\s+)?(?:default\s+)?function\s+([A-Za-z_$][\w$]*)/g,
        /(?:^|\n)\s*(?:export\s+)?(?:const|let|var)\s+([A-Za-z_$][\w$]*)/g,
        /(?:^|\n)\s*(?:export\s+)?class\s+([A-Za-z_$][\w$]*)/g,
        /\bconst\s*\{([^}]*)\}\s*=/g,
    ];
    let match;
    while ((match = patterns[0].exec(source))) names.add(match[1]);
    while ((match = patterns[1].exec(source))) names.add(match[1]);
    while ((match = patterns[2].exec(source))) names.add(match[1]);
    while ((match = patterns[3].exec(source))) {
        for (const part of match[1].split(',')) {
            const name = part.trim().split(':').pop().trim();
            if (name) names.add(name);
        }
    }
    return names;
};

/* JSX tags: `<Name`, `</Name`, and member tags `<Foo.Bar` (checked as Foo).
   Anything lowercase, or containing a hyphen, is an HTML/SVG element. */
const tagsUsed = (source) => {
    const used = new Map();
    const tagRe = /<(\/?)([A-Za-z_$][\w$]*)(\.[A-Za-z_$][\w$]*)?/g;
    let match;
    while ((match = tagRe.exec(source))) {
        const name = match[2];
        if (!/^[A-Z]/.test(name)) continue;
        if (!used.has(name)) used.set(name, 0);
        used.set(name, used.get(name) + 1);
    }
    return used;
};

const files = walk(root).sort();
const failures = [];
let tagCount = 0;

for (const file of files) {
    const raw = fs.readFileSync(file, 'utf8');
    const withoutComments = stripComments(raw);
    const code = stripStrings(withoutComments);
    const reachable = new Set([...imported(withoutComments), ...declared(code), ...rebound(code), ...GLOBALS]);
    for (const [name, count] of tagsUsed(code)) {
        if (reachable.has(name)) continue;
        tagCount += 1;
        failures.push(`${path.relative(repo, file)} uses <${name}> ${count}× but never imports or declares it`);
    }
}

if (failures.length === 0) {
    console.log(`undefined-components: scanned ${files.length} file(s) under resources/js`);
    console.log(`  ✓ every JSX tag resolves to an import, a declaration or a known global`);
    process.exit(0);
}

console.log(`undefined-components: ${failures.length} JSX tag(s) with no way to resolve\n`);
for (const failure of failures) console.log(`  ✗ ${failure}`);
console.log('\nAt runtime this is a blank screen on the branch that reaches it — not a build error.');
process.exit(1);
