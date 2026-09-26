/* ════════════════════════════════════════════════════════════════════
   What lands on the clipboard.

     cd preview/copy-check
     npx vite build --config vite.config.mjs
     node check.mjs

   The owner, 26 September 2026: *"When you copy a package tracking number from
   the customer portal, it rather generate a string of text instead of the
   actual tracking number and because of this when you hit the right arrow tab
   on each package on the portal it takes you to the public tracking page and
   returning to the actual portal behaves strangely."*

   So this clicks the real copy buttons on the real pages with the clipboard
   instrumented, and reads back what was handed over. Three things are asserted
   each time, because three different bugs produce the same complaint:

     · the value is the customer's identifier, not a sentence about it;
     · the value is the one for the row that was tapped — a copy of the wrong
       package's number is the same experience as a copy of prose;
     · the copy is offered as a control that says what it copies, so a phone
       user never has to select text by hand (a hand-selection on a phone grabs
       words, which is one way prose ends up pasted into a search box).

   The fallback path is exercised too: a browser with no async clipboard API
   must still put the number on the clipboard through the old textarea route,
   because half the phones in use are in exactly that state.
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
    console.error('dist/harness.js is missing — run: npx vite build --config vite.config.mjs');
    process.exit(2);
}

const assets = path.join(repo, 'public/build/assets');
const cssFile = fs.readdirSync(assets).filter(f => f.startsWith('app-') && f.endsWith('.css')).pop();
const css = fs.readFileSync(path.join(assets, cssFile), 'utf8');
const harness = fs.readFileSync(dist, 'utf8');

/* The recorder has to exist before the app renders, and the fallback path has
   to be watchable: `document.execCommand` is replaced with one that reads the
   textarea the copy code built. Installed through evaluateOnNewDocument so it
   is in place on the very first paint. */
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
const pageErrors = [];
page.on('pageerror', error => pageErrors.push(error.message));
await page.setViewport({ width: 390, height: 844, isMobile: true, hasTouch: true, deviceScaleFactor: 2 });
await page.goto(origin, { waitUntil: 'load' });
await page.waitForFunction('Boolean(window.__mount)', { timeout: 20000 });

let failed = 0;
const check = (label, ok, detail = '') => {
    if (!ok) failed += 1;
    console.log(`  ${ok ? '✓' : '✗'} ${label}${detail ? ` — ${detail}` : ''}`);
};

const mount = async (name) => {
    await page.evaluate((fixtureName) => {
        const fixture = window.__fixture(fixtureName);
        window.__clipboard.length = 0;
        window.__mount(fixture.page, fixture.props, { shared: fixture.shared });
    }, name);
    await new Promise(resolve => setTimeout(resolve, 200));
};

/* Click a control by its visible words, the way a thumb would. */
const clickByText = async (selector, words) => {
    const clicked = await page.evaluate((sel, text) => {
        const node = [...document.querySelectorAll(sel)].find(el => (el.innerText || '').trim().toLowerCase().includes(text.toLowerCase()));
        if (!node) return false;
        node.click();
        return true;
    }, selector, words);
    await new Promise(resolve => setTimeout(resolve, 150));
    return clicked;
};

const clipboard = () => page.evaluate(() => window.__clipboard.slice());

/* ── 1. The public tracking page: the copy buttons ──────────────────── */
console.log('\nTracking/Show — the copy controls on a found package');
await mount('Tracking/Show');

check('the page renders with the customer’s package', pageErrors.length === 0, pageErrors[0] || '');
check('the tracking number is on screen exactly as it was searched for',
    (await page.evaluate(() => document.body.innerText)).includes('YT7939342259138'));

const numberButtons = await page.evaluate(() => [...document.querySelectorAll('button')]
    .filter(b => (b.getAttribute('aria-label') || b.innerText || '').toLowerCase().includes('copy tracking'))
    .map(b => (b.innerText || '').trim()));
check('a control says what it copies — the importer never has to hand-select text on a phone',
    numberButtons.length >= 1, `${numberButtons.length} control(s): ${numberButtons.slice(0, 2).join(' | ')}`);

await clickByText('button', 'copy tracking');
const afterNumber = await clipboard();
check('copying the tracking number hands over the number itself',
    afterNumber.includes('YT7939342259138'), `clipboard: ${JSON.stringify(afterNumber)}`);
check('…and not the sentence around it',
    afterNumber.every(value => value.length <= 40 && !/\s{2,}/.test(value)),
    'a copied email or message is prose; a copied number is one token');

await clickByText('button', 'copy package id');
const afterId = await clipboard();
check('copying the package ID hands over the ID',
    afterId[afterId.length - 1] === 'CGH-260831-001', `clipboard: ${JSON.stringify(afterId)}`);
check('the two controls do not copy the same thing',
    afterId.length === 2 && afterId[0] !== afterId[1], JSON.stringify(afterId));

/* The details list is a second route to the same two values, and it is the one
   a customer reading the page is most likely to reach for. */
const detailsCopy = await page.evaluate(() => {
    const pairs = [];
    document.querySelectorAll('.cb-facts dd').forEach(dd => {
        const button = dd.querySelector('button.copy-inline');
        if (!button) return;
        pairs.push({ shown: dd.innerText.replace(/\s+/g, ' ').trim(), label: button.getAttribute('aria-label') || '' });
    });
    return pairs;
});
check('every inline copy control sits next to the value it copies',
    detailsCopy.length >= 2 && detailsCopy.some(pair => pair.shown.includes('YT7939342259138')),
    JSON.stringify(detailsCopy.slice(0, 2)));

check('no control anywhere on the page copies the secure token',
    (await page.evaluate(() => [...document.querySelectorAll('button')].map(b => b.getAttribute('aria-label') || ''))).every(label => !label.includes('token')));

/* ── 2. Signed in, the way back is on screen ────────────────────────── */
console.log('\nTracking/Show — an importer who is already signed in');
await mount('Tracking/Show signed in');
const back = await page.evaluate(() => {
    const links = [...document.querySelectorAll('a')].map(a => ({ text: (a.innerText || '').trim(), href: a.getAttribute('href') || '' }));
    return links.filter(link => /portal|sign in|my packages|dashboard/i.test(link.text));
});
check('a signed-in importer is offered a way straight back to their portal',
    back.length >= 1, JSON.stringify(back.slice(0, 3)));
check('…and it points at the portal home, not the public pages',
    back.some(link => /customer|login|dashboard|packages/i.test(link.href)), JSON.stringify(back.map(link => link.href).slice(0, 3)));

/* ── 3. The portal: the number, the row, the arrow ──────────────────── */
console.log('\nCustomer/Dashboard — the package rows');
await mount('Customer/Dashboard');
const rows = await page.evaluate(() => [...document.querySelectorAll('.customer-package-row')].map(row => {
    const ref = row.querySelector('.customer-package-ref');
    const arrow = [...row.querySelectorAll('a')].find(a => (a.getAttribute('aria-label') || '').startsWith('Track'));
    return {
        text: ref ? ref.innerText.trim() : null,
        href: ref ? ref.getAttribute('href') : null,
        arrowHref: arrow ? arrow.getAttribute('href') : null,
        arrowLabel: arrow ? arrow.getAttribute('aria-label') : null,
    };
}));
check('each row leads with its own tracking number, not the package ID or a label',
    rows.length === 2 && rows[0].text === 'YT7939342259138' && rows[1].text === '435322492298732',
    JSON.stringify(rows.map(row => row.text)));
check('the row and its arrow go to the same place — that package’s tracking page',
    rows.every(row => row.href && row.href === row.arrowHref), JSON.stringify(rows.map(row => [row.href, row.arrowHref])));
check('…and that place is the package’s own secure link, not a shared query',
    rows.every(row => /token-901|9f2c1d7e/.test(row.href)) && rows[0].href !== rows[1].href,
    JSON.stringify(rows.map(row => row.href)));
check('the arrow announces which package it opens',
    rows.every(row => (row.arrowLabel || '').includes('CGH-')), JSON.stringify(rows.map(row => row.arrowLabel)));

/* The portal's own copy control, on the row. This is the one the owner was
   using: the number is a link, and a long press on a link offers "copy link
   address" — a URL, not the number. */
const rowCopy = await page.evaluate(() => {
    window.__clipboard.length = 0;
    const rows = [...document.querySelectorAll('.customer-package-row')];
    const buttons = rows.map(row => row.querySelector('.customer-package-copy'));
    buttons.forEach(button => button && button.click());
    return { found: buttons.filter(Boolean).length, labels: rows.map(row => row.querySelector('.customer-package-ref')?.innerText.trim()) };
});
await new Promise(resolve => setTimeout(resolve, 250));
const copiedNumbers = await clipboard();
check('every portal row offers its own copy control, not a hand-selection',
    rowCopy.found === 2, `${rowCopy.found} of 2 rows`);
check('each row’s control copies that row’s own tracking number',
    copiedNumbers.length === 2 && copiedNumbers[0] === 'YT7939342259138' && copiedNumbers[1] === '435322492298732',
    JSON.stringify(copiedNumbers));
check('…and never the tracking link (which is the string of text the owner saw)',
    copiedNumbers.every(value => !/^https?:|\/track\//.test(value)), JSON.stringify(copiedNumbers));
check('the copied value is what the row shows',
    JSON.stringify(copiedNumbers) === JSON.stringify(rowCopy.labels), `${JSON.stringify(copiedNumbers)} vs ${JSON.stringify(rowCopy.labels)}`);
check('the control tells the customer it worked',
    await page.evaluate(() => [...document.querySelectorAll('.customer-package-copy')].every(button => button.classList.contains('is-copied'))));

const copiedCode = await (async () => {
    await clickByText('.customer-collection-code button', 'copy code');
    const values = await clipboard();
    return values[values.length - 1];
})();
check('copying a collection code hands over the code, not the instructions',
    copiedCode === 'COL-4821', `clipboard: ${JSON.stringify(copiedCode)}`);
check('…and the code is still on screen beside it',
    (await page.evaluate(() => document.body.innerText)).includes('COL-4821'));

/* ── 4. The fallback: no async clipboard, as on many phones ─────────── */
console.log('\nThe fallback path — a browser with no async clipboard API');
await mount('Tracking/Show');
const fallback = await page.evaluate(async () => {
    const textareaSeen = [];
    const prompts = [];
    const realExec = document.execCommand;
    const realPrompt = window.prompt;
    Object.defineProperty(navigator, 'clipboard', { value: undefined, configurable: true });
    document.execCommand = () => {
        const field = document.querySelector('textarea[readonly]');
        if (field) textareaSeen.push(field.value);
        return true;
    };
    /* A real prompt blocks the browser and cannot be dismissed from here, so it
       is recorded instead. Its presence at all is the finding: `window.prompt`
       does not copy — it shows the string and asks the customer to select it,
       which is the "string of text instead of the tracking number". */
    window.prompt = (message, value) => { prompts.push(value); return null; };
    const button = [...document.querySelectorAll('button')].find(b => (b.innerText || '').toLowerCase().includes('copy tracking'));
    if (!button) return { clicked: false };
    button.click();
    await new Promise(resolve => setTimeout(resolve, 300));
    document.execCommand = realExec;
    window.prompt = realPrompt;
    return { clicked: true, textareaSeen, prompts, buttonSays: button.innerText.trim() };
});
check('with no async clipboard the number still lands, through the textarea route',
    fallback.clicked && fallback.textareaSeen.includes('YT7939342259138'),
    JSON.stringify(fallback.textareaSeen));
check('…and the customer is not shown a box asking them to copy it by hand',
    fallback.prompts.length === 0, JSON.stringify(fallback.prompts));
check('the button says it copied, so the customer knows to paste',
    /copied/i.test(fallback.buttonSays), fallback.buttonSays);

if (pageErrors.length) {
    console.log('\nRuntime errors seen while testing:');
    for (const message of [...new Set(pageErrors)]) console.log(`  ✗ ${message}`);
    failed += 1;
}

await browser.close();
server.close();

if (failed === 0) {
    console.log('\nPASS — the copy controls hand over the customer’s own number, the row, the arrow and the copy all agree, and the fallback path copies the same value.\n');
    process.exit(0);
}
console.log(`\n${failed} copy check(s) failed — a customer copying a number must get the number.\n`);
process.exit(1);
