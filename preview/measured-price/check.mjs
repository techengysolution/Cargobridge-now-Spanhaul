/* ════════════════════════════════════════════════════════════════════
   What the tape measure comes to — the importer's price, on the two desks
   that record the numbers it is worked out from.

     cd preview/measured-price && node check.mjs

   The owner, 30 September 2026: *"where even a cargo or package details are
   recorded… that can display the bill for that package wherever that package
   details like waight and cbm was measured at."* Two screens carry it — Ghana's
   cargo-details list and the China receiving desk's confirmation — and this
   check drives both with the same figures the server sends, then reads the copy
   back off the screen in a real browser.

   It asserts four things, and the fourth is the one that matters most:

     1. A carton that can be priced shows the amount AND its arithmetic.
     2. A carton that cannot says WHY, in a sentence — the three reasons.
     3. Both states reach the screen the desk actually looks at (the worklist
        row, the save confirmation, the receive confirmation).
     4. The figure carries the importer's price and NOTHING else. The card's own
        text is searched for cost, margin, profit and platform fee: the owner's
        line is that a warehouse desk sees what the customer pays, never what
        the company earns or spends, and this is that line asserted at the DOM
        rather than trusted to a code review.

   Chrome needs its shared libraries once per machine:
     bash /home/user/tools/browser-setup.sh
   ════════════════════════════════════════════════════════════════════ */

import fs from 'node:fs';
import http from 'node:http';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import puppeteer from 'puppeteer';

const here = path.dirname(fileURLToPath(import.meta.url));
const repo = path.resolve(here, '../..');
const dist = path.join(here, 'dist/harness.js');

if (!fs.existsSync(dist)) {
    console.error('dist/harness.js is missing — run: npx vite build --config preview/measured-price/vite.config.mjs');
    process.exit(2);
}

const assets = path.join(repo, 'public/build/assets');
const cssFile = fs.readdirSync(assets).filter(f => f.startsWith('app-') && f.endsWith('.css')).pop();
if (!cssFile) {
    console.error('no app CSS in public/build/assets — run `npm run build` in the repo first');
    process.exit(2);
}
const css = fs.readFileSync(path.join(assets, cssFile), 'utf8');
const harness = fs.readFileSync(dist, 'utf8');

const html = `<!doctype html><html lang="en"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<style>${css}</style>
</head><body><div id="root"></div><script>${harness}</script></body></html>`;

const server = http.createServer((request, response) => {
    response.writeHead(200, { 'content-type': 'text/html; charset=utf-8' });
    response.end(html);
});
await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
const origin = `http://127.0.0.1:${server.address().port}`;

const browser = await puppeteer.launch({ args: ['--no-sandbox', '--disable-dev-shm-usage'] });
const page = await browser.newPage();
await page.setViewport({ width: 390, height: 844, isMobile: true, hasTouch: true, deviceScaleFactor: 2 });
await page.goto(origin, { waitUntil: 'load' });
await page.waitForFunction('typeof window.__renderPrice === "function"', { timeout: 20000 });

let failures = 0;
const check = (label, ok, detail = '') => {
    console.log(`  ${ok ? '✓' : '✗'} ${label}${detail && !ok ? ` — ${detail}` : ''}`);
    if (!ok) failures++;
};

/* Render one of the harness's states, then hand back what the browser shows.
   The states are named for the situation, not the page: 'worklist',
   'just-measured', 'no-rate', 'just-verified'. */
const show = async (state) => {
    await page.evaluate((chosen) => window.__renderPrice(chosen), state);
    await new Promise(resolve => setTimeout(resolve, 120));
    return page.evaluate(() => ({
        body: document.body.innerText.replace(/\s+/g, ' '),
        cards: [...document.querySelectorAll('[data-carton-price]')].map(el => ({
            amount: el.getAttribute('data-carton-price'),
            text: el.innerText.replace(/\s+/g, ' ').trim(),
        })),
        measured: document.querySelector('[data-just-measured]')?.getAttribute('data-just-measured') || null,
    }));
};

console.log('\n── the importer\'s price, where the measurements are typed\n');

/* ── 1. Ghana's cargo-details list ─────────────────────────────────────── */
{
    const shown = await show('worklist');

    /* Case-insensitive on purpose: the table's own stylesheet uppercases its
       headers, and innerText reports the rendered case — the check is about the
       column being there, not about how the CSS prints it. */
    check('the list has a price column', /importer's price/i.test(shown.body));

    const priced = shown.cards.find(card => card.amount === '126');
    check('a measured carton shows its price', Boolean(priced), JSON.stringify(shown.cards.map(c => c.amount)));
    if (priced) {
        check('the amount is in cedis', priced.text.includes('GHS 126.00'), priced.text);
        /* The row's card is deliberately COMPACT — the amount and the group it is
           billed in, nothing more. The working ("0.420 CBM × GHS 300.00 per
           CBM") is printed on the confirmation instead, because this screen is
           an eleven-column table on a 390px-wide phone and a sentence per row
           would push it sideways; guardrail 08 fails a table that does that.
           Asserted here so nobody "fixes" the compact card by widening it. */
        check('and names the group it is billed in', priced.text.includes('CONS-260930-07'), priced.text);
        check('without a sentence in a table cell', !/per CBM/.test(priced.text), priced.text);
        check('and nothing about cost or margin', !/cost|margin|profit|platform fee/i.test(priced.text), priced.text);
    }

    const unpriced = shown.cards.find(card => card.amount === 'none');
    check('a carton with no measurements says why',
        unpriced?.text.includes('Not priced yet — this carton has no measurements.'), unpriced?.text);
}

/* ── 2. the save confirmation (the carton leaves the worklist, so this is
        the only place its price can be seen by the desk that typed it) ──── */
{
    const shown = await show('just-measured');

    check('saving shows a confirmation for the carton', shown.measured === 'CGH-260930-031', String(shown.measured));
    const card = shown.cards.find(c => c.amount === '87.5');
    check('the confirmation answers with the price', Boolean(card), JSON.stringify(shown.cards.map(c => c.amount)));
    if (card) {
        check('in cedis, with the arithmetic', card.text.includes('GHS 87.50') && /0\.250 CBM × GHS 350\.00/.test(card.text), card.text);
        check('and nothing about cost or margin', !/cost|margin|profit|platform fee/i.test(card.text), card.text);
    }
}

/* ── 3. the China receiving desk's confirmation ────────────────────────── */
{
    const shown = await show('just-verified');

    const card = shown.cards.find(c => c.amount === '204');
    check('the receiving desk is told the price of what it just measured', Boolean(card),
        JSON.stringify(shown.cards.map(c => c.amount)));
    if (card) {
        check('in cedis, with the arithmetic', card.text.includes('GHS 204.00') && /0\.680 CBM × GHS 300\.00/.test(card.text), card.text);
        check('and nothing about cost or margin', !/cost|margin|profit|platform fee/i.test(card.text), card.text);
    }
    check('the verification line is still there', shown.body.includes('Verified'), shown.body.slice(0, 120));
}

/* ── 4. a carton waiting for a rate says that, not "0.00" ──────────────── */
{
    const shown = await show('no-rate');

    const card = shown.cards.find(c => c.amount === 'none');
    check('a group without a rate says so', card?.text.includes('Not priced yet — the rate for this group has not been set.'), card?.text);
    check('and no figure is invented', !shown.body.includes('GHS 0.00'));
}

console.log(`\n${failures === 0 ? 'PASS — the price reaches both desks, with nothing but the price.' : `FAILED — ${failures} check(s)`}\n`);

await browser.close();
server.close();
process.exit(failures === 0 ? 0 : 1);
