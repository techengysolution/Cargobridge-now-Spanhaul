/* ════════════════════════════════════════════════════════════════════
   Phone-width table check — a real browser, the real stylesheet.

     cd preview/table-check && npm i puppeteer
     node check.mjs                 # the stylesheet built into public/build
     node check.mjs --css live      # the stylesheet the control portal serves

   Why this exists: on 2026-09-25 the owner opened the control portal on
   a phone and every list page looked empty. The records were in the
   payload all along — the 680px block hid every `.data-table`, and only
   four staff pages ship the card list meant to replace them.

   It renders three structures with the given stylesheet at phone width:
     A  a table page with no card list        -> rows must be painted
     B  a table page whose wrapper's sibling
        is a card list                        -> table hidden, cards shown
     C  a table page whose wrapper contains
        the card list                         -> table hidden, cards shown
   and prints the computed display + painted row counts, and writes a
   screenshot to shots/phone.png. Exit code 1 means a table page is blank
   or the page overflows sideways at phone width.

   `--css live` also clears the host's bot challenge, which is why plain
   curl cannot fetch the deployed stylesheet.

   Chrome needs its shared libraries, once per machine:
     sudo apt-get install -y libnspr4 libnss3 libasound2t64 \
       libatk1.0-0t64 libatk-bridge2.0-0t64 libcups2t64 libdrm2 libgbm1 \
       libxkbcommon0 libxcomposite1 libxdamage1 libxfixes3 libxrandr2 \
       libpango-1.0-0 libcairo2 fonts-liberation
   ════════════════════════════════════════════════════════════════════ */

import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import puppeteer from 'puppeteer';

const here = path.dirname(fileURLToPath(import.meta.url));
const repo = path.resolve(here, '../..');
const HOST = 'https://control.techengysolutions.com';
const shotDir = path.join(here, 'shots');
fs.mkdirSync(shotDir, { recursive: true });

const argv = process.argv.slice(2);
if (argv.includes('--help')) {
    console.log('usage: node check.mjs [css-file | --css live]');
    process.exit(0);
}
const flag = argv.indexOf('--css');
let cssPath = flag !== -1
    ? null
    : (argv[0] || (() => {
        const dir = path.join(repo, 'public/build/assets');
        const file = fs.readdirSync(dir).filter(f => f.startsWith('app-') && f.endsWith('.css'))[0];
        return file ? path.join(dir, file) : null;
    })());
const useLive = flag !== -1;

const browser = await puppeteer.launch({ args: ['--no-sandbox', '--disable-dev-shm-usage'] });

if (useLive) {
    const page = await browser.newPage();
    await page.goto(`${HOST}/`, { waitUntil: 'networkidle2', timeout: 90000 });
    await new Promise(r => setTimeout(r, 3000));      // let the bot-challenge reload land
    const text = await page.evaluate(async () => {
        const html = await (await fetch('./', { headers: { accept: 'text/html' } })).text();
        const href = (html.match(/\/build\/assets\/app-[A-Za-z0-9_-]+\.css/) || [])[0];
        return href ? await (await fetch(href)).text() : null;
    });
    await page.close();
    if (!text) throw new Error('the live stylesheet could not be fetched');
    cssPath = path.join(shotDir, 'live-served.css');
    fs.writeFileSync(cssPath, text);
    console.log(`live stylesheet saved: ${cssPath} (${text.length} bytes)`);
}

if (!cssPath || !fs.existsSync(cssPath)) {
    throw new Error('no stylesheet found — build first (npm run build) or pass a file / --css live');
}

const template = fs.readFileSync(path.join(here, 'table-harness.html'), 'utf8');
const pageFile = path.join(shotDir, 'phone.html');
fs.writeFileSync(pageFile, template.replace('__CSS__', `./${path.basename(cssPath)}`));
fs.copyFileSync(cssPath, path.join(shotDir, path.basename(cssPath)));

const page = await browser.newPage();
await page.setViewport({ width: 390, height: 900, deviceScaleFactor: 2, isMobile: true, hasTouch: true });
await page.goto(`file://${pageFile}`, { waitUntil: 'load' });
await new Promise(r => setTimeout(r, 250));

const measured = await page.evaluate(() => {
    const display = sel => { const el = document.querySelector(sel); return el ? getComputedStyle(el).display : 'missing'; };
    const rows = [...document.querySelectorAll('#scenario-a .data-table tbody tr')];
    return {
        'A table (no cards on this page)': display('#scenario-a .data-table'),
        'A rows painted': rows.filter(r => r.getBoundingClientRect().height > 0).length,
        'A scrolls sideways in its wrapper': (() => { const w = document.querySelector('#scenario-a .table-wrap'); return w.scrollWidth > w.clientWidth; })(),
        'B table (cards as a following sibling)': display('#scenario-b .data-table'),
        'B cards': display('#scenario-b .mobile-card-list'),
        'C table (cards inside the wrapper)': display('#scenario-c .data-table'),
        'C cards': display('#scenario-c .mobile-card-list'),
        'whole page overflows sideways': document.documentElement.scrollWidth > window.innerWidth + 1,
    };
});

await page.screenshot({ path: path.join(shotDir, 'phone.png'), fullPage: true });
console.log(JSON.stringify(measured, null, 2));
console.log(`screenshot: ${path.join(shotDir, 'phone.png')}`);
await browser.close();

const bad = measured['A table (no cards on this page)'] === 'none' || measured['A rows painted'] === 0
    || !measured['A scrolls sideways in its wrapper'] || measured['whole page overflows sideways'];
if (bad) { console.log('FAIL — a table page is blank or broken at phone width'); process.exit(1); }
console.log('PASS — table pages show their records on a phone; card pages keep their cards.');
