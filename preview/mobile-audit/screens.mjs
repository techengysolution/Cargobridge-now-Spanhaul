/* ════════════════════════════════════════════════════════════════════
   Every screen as a picture, at phone width.

     node screens.mjs                 # all pages → shots/<page>.png
     node screens.mjs Customer/       # only pages whose name matches

   Numbers can tell you a layout is inside its budget; they cannot tell you it
   looks right. This exists so a person — the owner, or whoever takes this over
   — can look at every screen in one folder without a phone in hand, and so a
   change can be compared against what the screens looked like before it.
   ════════════════════════════════════════════════════════════════════ */

import fs from 'node:fs';
import http from 'node:http';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import puppeteer from 'puppeteer';

const here = path.dirname(fileURLToPath(import.meta.url));
const repo = path.resolve(here, '../..');
const filter = process.argv.slice(2).find(a => !a.startsWith('-')) || '';

const assets = path.join(repo, 'public/build/assets');
const cssFile = fs.readdirSync(assets).filter(f => f.startsWith('app-') && f.endsWith('.css')).pop();
const html = `<!doctype html><html lang="en"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<style>${fs.readFileSync(path.join(assets, cssFile), 'utf8')}</style>
</head><body><div id="root"></div><script>${fs.readFileSync(path.join(here, 'dist/harness.js'), 'utf8')}</script></body></html>`;

const server = http.createServer((request, response) => {
    response.writeHead(200, { 'content-type': 'text/html; charset=utf-8' });
    response.end(html);
});
await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));

const browser = await puppeteer.launch({ args: ['--no-sandbox', '--disable-dev-shm-usage'] });
const page = await browser.newPage();
await page.setViewport({ width: 390, height: 844, isMobile: true, hasTouch: true, deviceScaleFactor: 2 });
await page.goto(`http://127.0.0.1:${server.address().port}`, { waitUntil: 'load' });
await page.waitForFunction('window.__pages && window.__pages.length > 0', { timeout: 20000 });

const pages = await page.evaluate(() => window.__pages);
const outDir = path.join(here, 'shots');
fs.mkdirSync(outDir, { recursive: true });

let written = 0;
for (const entry of pages) {
    if (filter && !entry.relative.toLowerCase().includes(filter.toLowerCase())) continue;
    await page.evaluate((relative) => window.__render(relative), entry.relative);
    await page.evaluate(() => window.scrollTo(0, 0));
    await new Promise(resolve => setTimeout(resolve, 140));
    const file = path.join(outDir, `${entry.relative.replace(/[^a-z0-9]+/gi, '-').replace(/-jsx$/i, '').toLowerCase()}.png`);
    await page.screenshot({ path: file, fullPage: true });
    written += 1;
}

await browser.close();
server.close();
console.log(`${written} screen(s) written to preview/mobile-audit/shots/${filter ? ` (matching "${filter}")` : ''}`);
