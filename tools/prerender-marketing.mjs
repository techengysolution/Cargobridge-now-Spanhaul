// Build-time prerender of the public marketing pages.
// Input:  prerender-fixtures/<Component>.json  (anonymous page props, captured from the live app)
// Output: bootstrap/prerendered/<Component>.html (body HTML served to guests in English)
// Run via: npm run prerender
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { renderPage } from '../bootstrap/ssr-prerender/ssr.js';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const fixturesDir = path.join(root, 'prerender-fixtures');
const outDir = path.join(root, 'bootstrap', 'prerendered');
fs.mkdirSync(outDir, { recursive: true });

let failures = 0;
for (const file of fs.readdirSync(fixturesDir).filter((f) => f.endsWith('.json'))) {
    const page = JSON.parse(fs.readFileSync(path.join(fixturesDir, file), 'utf8'));
    const res = await renderPage(page);
    // Inertia wraps the output in <div id="app" data-page="…">. Keep only the inner
    // content: the Blade root writes the wrapper with the live props, and the static
    // file must not carry a second copy of the page data.
    const raw = String(res?.body ?? res);
    const wrapped = raw.match(/^<div id="app"[^>]*>([\s\S]*)<\/div>$/);
    const html = wrapped ? wrapped[1] : raw;
    const text = html
        .replace(/<script[\s\S]*?<\/script>/g, '')
        .replace(/<[^>]+>/g, ' ')
        .replace(/\s+/g, ' ')
        .trim();
    if (!html.includes('<h1') || text.length < 400) {
        console.error(`FAIL ${page.component}: no h1 or too little text (${text.length} chars)`);
        failures++;
        continue;
    }
    const name = page.component.replace(/\//g, '-') + '.html';
    fs.writeFileSync(path.join(outDir, name), html);
    console.log(`ok   ${page.component} -> bootstrap/prerendered/${name} (${html.length} bytes)`);
}
if (failures) process.exit(1);
