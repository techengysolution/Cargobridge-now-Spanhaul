#!/usr/bin/env node
/* ════════════════════════════════════════════════════════════════════
   A component that was lifted out of a page must not still reach for the
   page's state.

     node tools/guards/extracted-components.mjs

   Why this exists: CustomerPackageRow.jsx was extracted from
   Customer/Dashboard.jsx twice, and twice it kept calling a setter that
   belonged to the parent — `setOpenPhotos` (undefined) and `setPhotoView`
   (also undefined). The first showed up immediately; the second was on the
   fifth-photo branch and would have crashed only there, in production, for a
   customer whose carton had five warehouse photos.

   The rule this enforces: a file under resources/js/Components/ may call a
   `setXxx` function only if that name is declared or imported inside it.
   ════════════════════════════════════════════════════════════════════ */

import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const repo = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
const root = path.join(repo, 'resources/js/Components');

const walk = dir => fs.readdirSync(dir, { withFileTypes: true }).flatMap(entry => {
    const full = path.join(dir, entry.name);
    if (entry.isDirectory()) return walk(full);
    return entry.name.endsWith('.jsx') || entry.name.endsWith('.js') ? [full] : [];
});

/* Comments talk about the very setters this looks for, and the browser's own
   timers start with "set" too — both are noise, so both come out first. */
const GLOBALS = new Set(['setTimeout', 'setInterval', 'setImmediate', 'setAttribute', 'setRequestHeader', 'setItem', 'setProperty']);

const strip = source => source
    .replace(/\/\*[\s\S]*?\*\//g, ' ')
    .replace(/(^|[^:])\/\/[^\n]*/g, '$1 ');

const declared = source => {
    const names = new Set();
    for (const match of source.matchAll(/(?:const|let|var|function)\s+(set[A-Z][A-Za-z0-9]*)/g)) names.add(match[1]);
    for (const match of source.matchAll(/import\s*\{([^}]*)\}/g)) {
        for (const piece of match[1].split(',')) {
            const name = piece.trim().split(/\s+as\s+/).pop().trim();
            if (name.startsWith('set')) names.add(name);
        }
    }
    // destructured props and destructured useState pairs
    for (const match of source.matchAll(/\[([a-zA-Z0-9_]+)\s*,\s*(set[A-Z][A-Za-z0-9]*)\]/g)) names.add(match[2]);
    return names;
};

const files = walk(root);
const findings = [];

for (const file of files) {
    const source = fs.readFileSync(file, 'utf8');
    const own = declared(source);
    const code = strip(source);
    const called = new Set();
    for (const match of code.matchAll(/\b(set[A-Z][A-Za-z0-9]*)\s*\(/g)) {
        if (!own.has(match[1]) && !GLOBALS.has(match[1])) {
            const line = code.slice(0, match.index).split('\n').length;
            called.add(`${match[1]}:${line}`);
        }
    }
    if (called.size) findings.push({ file: path.relative(repo, file), names: [...called] });
}

console.log(`extracted-components: scanned ${files.length} component file(s) under resources/js/Components`);
if (!findings.length) {
    console.log('  ✓ no component calls a state setter it does not own');
    process.exit(0);
}
for (const finding of findings) {
    console.log(`  ✗ ${finding.file} calls ${finding.names.join(', ')} — write it in, or pass a prop from the page`);
}
process.exit(1);
