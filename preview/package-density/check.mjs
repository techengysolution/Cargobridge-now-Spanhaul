/* ════════════════════════════════════════════════════════════════════
   How many tracking numbers fit on one screen?

     cd preview/package-density
     npx vite build --config vite.config.mjs
     node check.mjs

   The owner, on the importer portal: "the card that carries each package and
   its details ... is big and so more package tracking numbers cannot be seen on
   a single screen."

   So this measures it, on a phone viewport, with the real component and the
   real stylesheet — six rows including the worst case (a carton with warehouse
   photos, which used to print the photo strip into every card).

   A height claim is worth nothing without a number, so the numbers are printed.
   ════════════════════════════════════════════════════════════════════ */

import fs from 'node:fs';
import http from 'node:http';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import puppeteer from 'puppeteer';

const here = path.dirname(fileURLToPath(import.meta.url));
const repo = path.resolve(here, '../..');
const dist = path.join(here, 'dist/harness.js');
const shots = path.join(here, 'shots');

if (!fs.existsSync(dist)) {
    console.error('dist/harness.js is missing — run: npx vite build --config vite.config.mjs');
    process.exit(2);
}

const assets = path.join(repo, 'public/build/assets');
const cssFile = fs.readdirSync(assets).filter(f => f.startsWith('app-') && f.endsWith('.css')).pop();
const css = fs.readFileSync(path.join(assets, cssFile), 'utf8');
const harness = fs.readFileSync(dist, 'utf8');

const html = `<!doctype html><html lang="en"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<style>${css}</style>
<style>body{margin:0;padding:12px;background:#F4F1EA;font-family:system-ui,sans-serif}</style>
</head><body><div id="root"></div><script>${harness}</script></body></html>`;

fs.mkdirSync(shots, { recursive: true });

/* Served over HTTP rather than dropped in with setContent: the real component
   uses Inertia's <Link>, which resolves its href against a base URL, and
   about:blank has none — the page silently renders nothing. Found the hard way;
   written down so the next harness does not repeat it. */
const server = http.createServer((request, response) => {
    response.writeHead(200, { 'content-type': 'text/html; charset=utf-8' });
    response.end(html);
});
await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
const origin = `http://127.0.0.1:${server.address().port}`;

const browser = await puppeteer.launch({ args: ['--no-sandbox', '--disable-dev-shm-usage'] });
const page = await browser.newPage();

/* A component that throws renders nothing, and "waitForSelector timed out" is a
   poor way to learn that. Collect the page's own errors and say them out loud:
   the first run after this was added reported `showCompany is not defined` in
   one line instead of a ten-second timeout. */
const pageErrors = [];

let failed = 0;
const check = (label, ok, detail = '') => {
    if (!ok) failed++;
    console.log(`  ${ok ? '✓' : '✗'} ${label}${detail ? ` — ${detail}` : ''}`);
};

/* A phone, because that is where the importer reads this list. */
const VIEWPORT = { width: 390, height: 720 };
page.on('pageerror', error => pageErrors.push(error.message));

await page.setViewport({ ...VIEWPORT, isMobile: true, hasTouch: true, deviceScaleFactor: 2 });
await page.goto(origin, { waitUntil: 'load' });

try {
    await page.waitForSelector('.customer-package-row', { timeout: 10000 });
} catch {
    console.error('\nno package row rendered. The page reported:');
    for (const message of pageErrors.length ? pageErrors : ['(no error — check the harness output above)']) {
        console.error(`  ✗ ${message}`);
    }
    await browser.close();
    server.close();
    process.exit(1);
}

check('the row renders without a runtime error', pageErrors.length === 0, pageErrors[0] || '');

const measure = () => page.evaluate(() => {
    const rows = [...document.querySelectorAll('.customer-package-row')];
    const heights = rows.map(r => Math.round(r.getBoundingClientRect().height));

    return {
        rows: rows.length,
        heights,
        total: Math.round(rows.reduce((sum, r) => sum + r.getBoundingClientRect().height, 0)),
        listTop: Math.round(document.querySelector('.customer-package-list').getBoundingClientRect().top),
        fits: rows.filter((r, i) => r.getBoundingClientRect().bottom <= window.innerHeight).length,
        hasNumber: rows.every(r => /\d{6,}/.test(r.innerText)),
        numbers: rows.map(r => (r.innerText.match(/\d{6,}/) || [''])[0]),
    };
});

console.log(`\nphone ${VIEWPORT.width}×${VIEWPORT.height}`);
const before = await measure();
const median = [...before.heights].sort((a, b) => a - b)[Math.floor(before.heights.length / 2)];
console.log(`  rows: ${before.rows} · median height: ${median}px · shortest: ${Math.min(...before.heights)}px · tallest: ${Math.max(...before.heights)}px`);

check('every row shows its tracking number', before.hasNumber, before.numbers.slice(0, 3).join(', '));
check('a row is compact enough to scan a list', median <= 90, `median ${median}px`);
check('at least five packages are visible without scrolling', before.fits >= 5, `${before.fits} of ${before.rows} fit in 720px`);

/* The worst case: the carton with warehouse photos. Before, the strip was
   printed into every card; now it is behind a tap, and this is what that tap
   costs when the importer wants to see the box. */
const photoRowBefore = before.heights[4];
await page.evaluate(() => {
    const rows = [...document.querySelectorAll('.customer-package-row')];
    const toggle = [...rows[4].querySelectorAll('button')].find(b => (b.innerText || '').includes('photo'));
    toggle.click();
});
await new Promise(r => setTimeout(r, 250));
const expanded = await page.evaluate(() => Math.round(document.querySelectorAll('.customer-package-row')[4].getBoundingClientRect().height));
console.log(`  the photo row: ${photoRowBefore}px collapsed · ${expanded}px with its photos open`);
check('opening the photos grows that one row, not the list',
    expanded > photoRowBefore, `${photoRowBefore}px → ${expanded}px`);
check('and the photos are one tap away, not gone',
    await page.evaluate(() => document.querySelectorAll('.customer-package-row')[4].querySelectorAll('.carton-photo').length >= 2));

/* The last row has six photos, so the strip shows four and a "+2". That branch
   is where the component used to call the parent page's setPhotoView() — a
   crash only a customer with five or more warehouse photos would ever see. */
await page.evaluate(() => {
    const rows = [...document.querySelectorAll('.customer-package-row')];
    const last = rows[rows.length - 1];
    [...last.querySelectorAll('button')].find(b => (b.innerText || '').includes('photo')).click();
});
await new Promise(r => setTimeout(r, 250));
const overflow = await page.evaluate(() => {
    const rows = [...document.querySelectorAll('.customer-package-row')];
    const last = rows[rows.length - 1];
    const more = [...last.querySelectorAll('button')].find(b => (b.innerText || '').trim().startsWith('+'));
    if (!more) return { found: false };
    more.click();
    return { found: true, label: more.innerText.trim(), opened: window.__lastOpenedPhoto };
});
await new Promise(r => setTimeout(r, 250));
check('a carton with more than four photos offers the rest', overflow.found && /^\+\d+$/.test(overflow.label || ''), overflow.label || 'no "+N" button');
check('and opening the rest asks for a photo without crashing', overflow.opened === 'p5' && pageErrors.length === 0, pageErrors[0] || `asked for ${overflow.opened}`);

/* Tablet, where the old CSS hid the date column and forced three lines. */
await page.setViewport({ width: 768, height: 1024 });
await new Promise(r => setTimeout(r, 200));
const tablet = await measure();
const tabletMedian = [...tablet.heights].sort((a, b) => a - b)[Math.floor(tablet.heights.length / 2)];
console.log(`\ntablet 768×1024 — median row: ${tabletMedian}px`);
/* No height bound on the tablet on purpose. At 768px the row legitimately shows
   the company, the description and the method as well, and any number written
   here would be a guess dressed up as a test. What the owner asked for is
   packages on a screen, so that is what is checked. */
check('at least six packages are visible on a tablet', tablet.fits >= 6, `${tablet.fits} of ${tablet.rows} fit in 1024px`);
check('every row still shows its number', tablet.hasNumber);

await page.setViewport({ ...VIEWPORT, isMobile: true, hasTouch: true, deviceScaleFactor: 2 });
await new Promise(r => setTimeout(r, 200));
await page.screenshot({ path: path.join(shots, 'packages-phone.png') });

await browser.close();
server.close();
console.log(`\n${failed === 0 ? 'PASS' : `${failed} FAILED`} — screenshot: shots/packages-phone.png`);
process.exit(failed === 0 ? 0 : 1);
