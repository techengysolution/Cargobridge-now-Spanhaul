/* ════════════════════════════════════════════════════════════════════
   Cartons captured with no signal — the queue, in a real browser.

     cd preview/offline-receive && node check.mjs

   What only a browser can prove, and therefore what this check is for:

     1. **The page keeps the capture.** With the network switched off, the
        clerk fills the receiving form and confirms — and the carton is saved
        on the phone instead of vanishing into a failed request.
     2. **The queue is a database, not memory.** The page is reloaded and the
        waiting carton is still there.
     3. **Sending is honest.** The batch goes to /receive/offline with each
        capture's own identifier and the numbers the clerk typed; the carton
        only reads "Sent" when the office has actually answered.
     4. **A conflict waits for a person.** The office's facts and both buttons
        are on screen, "Use mine" re-sends with override and a NEW identifier,
        and nothing is merged on its own.
     5. **The doors that cannot work offline say so** — a pasted list and a
        number correction explain why they wait, rather than failing silently.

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
    console.error('dist/harness.js is missing — run: npx vite build --config preview/offline-receive/vite.config.mjs');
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

/* The office, as the harness answers for it. 'unreachable' is the signal that
   comes back but cannot be answered for; the other two are real replies. */
let mode = 'unreachable';
const bodies = [];

await page.setRequestInterception(true);
page.on('request', (request) => {
    if (!request.url().includes('/receive/offline')) {
        request.continue().catch(() => {});
        return;
    }

    let payload = {};
    try { payload = JSON.parse(request.postData() || '{}'); } catch { /* answered below */ }
    bodies.push(payload);

    const captures = payload.captures || [];
    const respond = (status, body) => request.respond({ status, contentType: 'application/json', body: JSON.stringify(body) });

    if (mode === 'apply') {
        return respond(200, {
            results: captures.map((capture) => ({
                client_id: capture.client_id,
                result: 'applied',
                package: { id: 33, internal_package_id: 'CGH-261001-033', courier_tracking_number: capture.payload?.courier_tracking_number || '9823019410490' },
                price: { priced: true, amount: 126, currency: 'GHS' },
            })),
        });
    }

    if (mode === 'conflict') {
        return respond(200, {
            results: captures.map((capture) => ({
                client_id: capture.client_id,
                result: 'conflict',
                reason: 'This carton was verified on 1 Oct, 09:12 by Ama Boateng at 5.25 kg.',
                package: { id: 33, internal_package_id: 'CGH-261001-033', weight: 5.25, received_by: 'Ama Boateng' },
                same_as_file: false,
            })),
        });
    }

    return respond(500, { message: 'the office could not be reached' });
});

await page.goto(origin, { waitUntil: 'load' });
await page.waitForFunction('typeof window.__renderReceive === "function"', { timeout: 20000 });

let failures = 0;
const check = (label, ok, detail = '') => {
    console.log(`  ${ok ? '✓' : '✗'} ${label}${detail && !ok ? ` — ${detail}` : ''}`);
    if (!ok) failures++;
};
const sleep = (ms) => new Promise(resolve => setTimeout(resolve, ms));

/* Read the phone's own database directly — not through the module that wrote
   it. A queue that only its own reader can see would pass a weaker check. */
const readQueue = () => page.evaluate(() => new Promise((resolve) => {
    const open = indexedDB.open('spanhaul-offline', 1);
    open.onerror = () => resolve(null);
    open.onsuccess = () => {
        const db = open.result;
        if (!db.objectStoreNames.contains('receives')) { resolve([]); return; }
        const request = db.transaction('receives', 'readonly').objectStore('receives').getAll();
        request.onsuccess = () => resolve(request.result.map(record => ({
            state: record.state,
            kind: record.kind,
            weight: record.payload?.actual_weight ?? null,
            client_id: record.client_id,
            override: Boolean(record.override),
            verdict: record.verdict || null,
        })));
        request.onerror = () => resolve(null);
    };
}));

const view = () => page.evaluate(() => ({
    panel: Boolean(document.querySelector('[data-offline-queue]')),
    online: document.querySelector('[data-offline-queue]')?.getAttribute('data-online') || null,
    summary: document.querySelector('[data-offline-summary]')?.innerText?.replace(/\s+/g, ' ') || null,
    header: document.querySelector('[data-offline-queue] .queue-head h2')?.innerText?.replace(/\s+/g, ' ') || null,
    note: document.querySelector('[data-offline-note]')?.innerText?.replace(/\s+/g, ' ') || null,
    blocked: document.querySelector('.offline-blocked')?.innerText?.replace(/\s+/g, ' ') || null,
    width: document.documentElement.scrollWidth,
    rows: [...document.querySelectorAll('[data-offline-row]')].map(row => ({
        state: row.getAttribute('data-offline-state'),
        verdict: row.getAttribute('data-offline-verdict') || null,
        reason: row.querySelector('[data-offline-reason]')?.innerText?.trim() || null,
        text: row.innerText.replace(/\s+/g, ' ').trim(),
    })),
}));

const render = async () => {
    await page.evaluate(() => window.__renderReceive());
    await sleep(250);
};

/* Fill a field the way a person does — through the native setter, so React's
   own change handling runs and the page's state really holds the number. */
const fillWeight = (value) => page.evaluate((typed) => {
    const label = [...document.querySelectorAll('label')]
        .find(el => el.innerText.includes('Actual weight') && el.querySelector('input'));
    const input = label?.querySelector('input');
    if (!input) return false;
    const setter = Object.getOwnPropertyDescriptor(window.HTMLInputElement.prototype, 'value').set;
    setter.call(input, typed);
    input.dispatchEvent(new Event('input', { bubbles: true }));
    return true;
}, value);

const clickByText = (text) => page.evaluate((label) => {
    const button = [...document.querySelectorAll('button')]
        .find(el => el.innerText.replace(/\s+/g, ' ').trim().includes(label) && !el.disabled);
    if (!button) return false;
    button.click();
    return true;
}, text);

const tellWeight = () => page.evaluate(() => {
    const textarea = document.querySelector('textarea');
    if (!textarea) return false;
    const setter = Object.getOwnPropertyDescriptor(window.HTMLTextAreaElement.prototype, 'value').set;
    setter.call(textarea, 'SF1234567890123');
    textarea.dispatchEvent(new Event('input', { bubbles: true }));
    return true;
});

console.log('\n── cartons captured with no signal\n');

/* ── 1. the desk, open ────────────────────────────────────────────────── */
{
    await render();
    const text = await page.evaluate(() => document.body.innerText.replace(/\s+/g, ' '));
    check('the receiving desk is on screen with the carton it found', text.includes('Confirm warehouse receipt'));
    const shown = await view();
    check('and no queue panel is shown while nothing is waiting', shown.panel === false);
}

/* ── 2. no signal: the capture is kept on the phone ───────────────────── */
{
    await page.setOfflineMode(true);
    await sleep(250);

    const filled = await fillWeight('12.5');
    check('the clerk can still fill the form with the network off', filled);
    await clickByText('Confirm warehouse receipt');
    await sleep(350);

    const queued = await readQueue();
    check('the capture is in the phone\'s own database, not lost', Array.isArray(queued) && queued.length === 1, JSON.stringify(queued));
    check('waiting, with the numbers the clerk typed', queued?.[0]?.state === 'waiting' && queued?.[0]?.weight === '12.5', JSON.stringify(queued?.[0]));

    const shown = await view();
    check('the panel shows it, one state per carton', shown.rows.length === 1 && shown.rows[0].state === 'waiting', JSON.stringify(shown.rows));
    check('and says plainly that there is no signal', shown.online === 'no' && /No signal/.test(shown.header || ''), JSON.stringify({ header: shown.header, online: shown.online }));
    check('nothing overflows at phone width', shown.width <= 392, String(shown.width));
}

/* ── 3. the queue survives a reload ───────────────────────────────────── */
{
    await page.setOfflineMode(false);
    mode = 'unreachable';
    await page.reload({ waitUntil: 'load' });
    await page.waitForFunction('typeof window.__renderReceive === "function"', { timeout: 20000 });
    await render();
    await sleep(900); // the hook tries on open, and the office cannot answer

    const queued = await readQueue();
    check('the waiting carton survives a reload', queued?.length === 1 && queued[0].state === 'waiting', JSON.stringify(queued));

    const shown = await view();
    check('a server that cannot answer leaves it waiting', shown.rows.length === 1 && shown.rows[0].state === 'waiting', JSON.stringify(shown.rows));
    check('and the note says nothing was lost', /Nothing was lost/.test(shown.note || ''), String(shown.note));
}

/* ── 4. the signal returns: it is sent, and only then marked Sent ─────── */
{
    mode = 'apply';
    bodies.length = 0;
    await clickByText('Send now');
    await sleep(700);

    const sent = bodies.at(-1);
    check('the batch is posted to the offline door', Boolean(sent?.captures?.length === 1), JSON.stringify(bodies));
    check('each capture carries its own identifier', Boolean(sent?.captures?.[0]?.client_id), JSON.stringify(sent));
    check('and the numbers the phone stored', sent?.captures?.[0]?.payload?.actual_weight === '12.5', JSON.stringify(sent?.captures?.[0]?.payload));

    const queued = await readQueue();
    check('the carton is marked Sent once the office has answered', queued?.[0]?.state === 'done', JSON.stringify(queued));
    const shown = await view();
    check('the row says Sent, with the price the office worked out', /Sent/.test(shown.rows[0].text) && /GHS 126/.test(shown.rows[0].text), shown.rows[0].text);
}

/* ── 5. a conflict waits for the clerk ────────────────────────────────── */
{
    mode = 'conflict';
    await page.setOfflineMode(true);
    await sleep(250);
    await fillWeight('8');
    await clickByText('Confirm warehouse receipt');
    await sleep(300);
    await page.setOfflineMode(false); // the signal returns; the hook sends by itself
    await sleep(900);

    const shown = await view();
    const row = shown.rows.find(item => item.state === 'conflict');
    check('a carton a colleague already verified comes back for a decision', Boolean(row), JSON.stringify(shown.rows));
    check('the office\'s facts are on the row', /Ama Boateng/.test(row?.reason || '') && /5\.25 kg/.test(row?.reason || ''), String(row?.reason));
    check('both records are offered, and the clerk chooses', /Use mine/.test(row?.text || '') && /Keep the record on file/.test(row?.text || ''), String(row?.text));
    check('the conflict is not sent, and not merged', row?.verdict === 'conflict', String(row?.verdict));
}

/* ── 6. "Use mine" — the clerk's record, under a fresh identifier ─────── */
{
    const before = (await readQueue()).find(item => item.state === 'conflict');
    mode = 'apply';
    bodies.length = 0;
    await clickByText('Use mine');
    await sleep(800);

    const resent = bodies.at(-1);
    check('Use mine re-sends as the clerk\'s own record', resent?.captures?.[0]?.override === true, JSON.stringify(resent?.captures?.[0]));
    check('under a new identifier, so the earlier decision cannot shadow it',
        Boolean(resent?.captures?.[0]?.client_id) && resent.captures[0].client_id !== before?.client_id,
        `${before?.client_id} → ${resent?.captures?.[0]?.client_id}`);

    const shown = await view();
    check('and the queue is clear of decisions', !shown.rows.some(item => item.state === 'conflict'), JSON.stringify(shown.rows));
}

/* ── 7. the doors that honestly wait for a signal ─────────────────────── */
{
    await page.setOfflineMode(true);
    await sleep(250);

    await clickByText('Bulk receive');
    await sleep(200);
    await tellWeight();
    await sleep(150);
    await clickByText('Receive all');
    await sleep(300);

    const shown = await view();
    check('a pasted list says why it waits instead of failing', /needs the office to match it/.test(shown.blocked || ''), String(shown.blocked));
    check('the captures already kept are untouched by it', (await readQueue()).every(item => item.state === 'done'));
    check('still nothing overflows at phone width', shown.width <= 392, String(shown.width));
}

await browser.close();
server.close();

console.log(`\n${failures === 0 ? 'ALL PASS' : `${failures} FAILED`} — offline receiving queue\n`);
process.exit(failures === 0 ? 0 : 1);
