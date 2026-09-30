/* ════════════════════════════════════════════════════════════════════
   The importer's paste, rendered as a table.

   The owner, 29 September 2026:

     "The bulk paste cannot have one quantity same description. It should rather
      be rendered maybe in a take form then, the table has editable spaces by
      each one item the importer can input instant what the item is and maybe
      some other details shown in a row to each tracking number."

   Asked what belongs in a row, he chose item, cartons, weight and how it
   travels; asked how long the importer may correct the details, "until the
   carton is received in China".

   What this drives, on the REAL importer screen at phone and desktop width:
     · "Pre-alert a list" opens a form whose company picker has a real choice
       (the page must carry customer_id — it did not, and every paste from this
       screen was refused with "Select a shipping company")
     · pasting numbers renders one row per tracking number, each with its own
       editable cells: what is in it, cartons, weight, how it travels
     · columns pasted from a sheet are read into the right cells
     · "All by air / All by sea" sets every line at once
     · a correction typed into a row is what gets submitted — per number
     · a line can be removed, and the removed number is not in what is sent
     · nothing runs off the side of a phone; every cell is thumb-sized

     cd preview/importer-pre-alert && node check.mjs
     (build the harness first: npx vite build --config preview/mobile-audit/vite.config.mjs)
   ════════════════════════════════════════════════════════════════════ */
import fs from 'node:fs';
import path from 'node:path';
import { createServer } from 'node:http';
import { fileURLToPath } from 'node:url';
import puppeteer from 'puppeteer';

const here = path.dirname(fileURLToPath(import.meta.url));
const repo = path.resolve(here, '../..');
const dist = path.join(repo, 'preview/mobile-audit/dist/harness.js');

if (!fs.existsSync(dist)) {
    console.error('preview/mobile-audit/dist/harness.js is missing — run:\n'
        + '  npx vite build --config preview/mobile-audit/vite.config.mjs');
    process.exit(2);
}

const css = fs.readdirSync(path.join(repo, 'public/build/assets'))
    .filter(f => f.startsWith('app-') && f.endsWith('.css')).sort().pop();

const html = `<!doctype html><html><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="stylesheet" href="/app.css"></head><body><div id="root"></div>
<script src="/harness.js"></script></body></html>`;

const server = createServer((req, res) => {
    if (req.url.startsWith('/app.css')) {
        res.writeHead(200, { 'Content-Type': 'text/css' });
        res.end(fs.readFileSync(path.join(repo, 'public/build/assets', css)));
    } else if (req.url.startsWith('/harness.js')) {
        res.writeHead(200, { 'Content-Type': 'text/javascript' });
        res.end(fs.readFileSync(dist));
    } else {
        res.writeHead(200, { 'Content-Type': 'text/html' });
        res.end(html);
    }
});
await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
const origin = `http://127.0.0.1:${server.address().port}`;

/* The supplier's sheet, pasted as it comes: two bare numbers and one line with
   the item, the count, the weight and the mode beside it. */
const PASTE = [
    'YT893472501CN',
    '435322492298732',
    '9823019410490\tPhone cases\t3\t12.5\tsea',
].join('\n');

const browser = await puppeteer.launch({ args: ['--no-sandbox', '--disable-dev-shm-usage'] });
let failed = 0;
const check = (label, ok, detail = '') => {
    if (!ok) failed++;
    console.log(`  ${ok ? '✓' : '✗'} ${label}${detail ? ` — ${detail}` : ''}`);
};

/** Type into a React-controlled field the way a keyboard would. */
const typeInto = async (page, selector, value) => page.evaluate((sel, val) => {
    const field = document.querySelector(sel);
    const prototype = field instanceof HTMLTextAreaElement ? HTMLTextAreaElement : HTMLInputElement;
    const setter = Object.getOwnPropertyDescriptor(prototype.prototype, 'value').set;
    setter.call(field, val);
    field.dispatchEvent(new Event('input', { bubbles: true }));
    field.dispatchEvent(new Event('change', { bubbles: true }));
    return true;
}, selector, value);

for (const device of [
    { name: 'phone 390×844', width: 390, height: 844, isMobile: true, hasTouch: true, scale: 2 },
    { name: 'desktop 1280×800', width: 1280, height: 800, isMobile: false, hasTouch: false, scale: 1 },
]) {
    console.log(`\n── ${device.name}`);
    const page = await browser.newPage();
    await page.setViewport({ width: device.width, height: device.height, isMobile: device.isMobile, hasTouch: device.hasTouch, deviceScaleFactor: device.scale });
    const errors = [];
    page.on('pageerror', e => errors.push(e.message));

    await page.goto(origin, { waitUntil: 'load' });
    await page.waitForFunction(() => typeof window.__render === 'function');
    await page.evaluate(() => { window.__visits.length = 0; window.__render('Customer/Packages.jsx'); });

    /* The dialog opens the way the importer opens it. */
    await page.waitForSelector('button', { timeout: 5000 });
    const opened = await page.evaluate(() => {
        const seen = el => el.offsetParent !== null || el.getClientRects().length > 0;
        const button = [...document.querySelectorAll('button')].filter(seen).find(b => /pre-alert a list/i.test(b.textContent));
        if (!button) return false;
        button.click();
        return true;
    });
    check('the importer can open the pre-alert form', opened);
    await page.waitForSelector('.modal textarea', { timeout: 5000 });

    /* The company picker: it posts customer_id, so the page must carry one. */
    const picker = await page.evaluate(() => {
        const select = [...document.querySelectorAll('.modal select')].find(s => s.options.length > 0 && /company|shipping/i.test(s.closest('label')?.textContent || '') || true);
        const company = [...document.querySelectorAll('.modal select')][0];
        return { options: company.options.length, values: [...company.options].map(o => o.value) };
    });
    check('the form is sent a company the importer can actually choose',
        picker.options > 0 && picker.values.every(v => v !== ''), `${picker.options} option(s): ${picker.values.join(', ')}`);

    await typeInto(page, '.modal textarea', PASTE);
    await page.waitForSelector('[data-prealert-rows]', { timeout: 5000 });

    const table = await page.evaluate(() => {
        const blocks = [...document.querySelectorAll('[data-prealert-row]')];
        const cell = (block, name) => block.querySelector(`[data-cell="${name}"]`)?.value ?? null;
        const cells = [...document.querySelectorAll('.prealert-row-head span')].map(s => s.textContent.trim());
        const heights = blocks.flatMap(b => [...b.querySelectorAll('input, select')].map(el => Math.round(el.getBoundingClientRect().height)));
        const select = blocks[0]?.querySelector('[data-cell="shipping_method"]');
        return {
            rows: blocks.map(b => ({
                number: b.getAttribute('data-number'),
                description: cell(b, 'description'),
                cartons: cell(b, 'expected_quantity'),
                weight: cell(b, 'expected_weight'),
                method: cell(b, 'shipping_method'),
            })),
            cells,
            editable: blocks.every(b => ['description', 'expected_quantity', 'expected_weight', 'shipping_method'].every(n => b.querySelector(`[data-cell="${n}"]`))),
            minHeight: heights.length ? Math.min(...heights) : 0,
            options: select ? [...select.options].map(o => o.value) : [],
            overflow: document.documentElement.scrollWidth - window.innerWidth,
        };
    });

    console.log(`    cells: ${table.cells.join(' · ')}`);
    table.rows.forEach((r, i) => console.log(`    line ${i + 1}: ${r.number} | ${r.description || '—'} | ${r.cartons || '—'} | ${r.weight || '—'} | ${r.method}`));

    check('one row per tracking number', table.rows.length === 3, `${table.rows.length} rows`);
    check('the row carries the columns the owner chose',
        ['Tracking number', 'What is in it', 'Cartons', 'Weight kg', 'Travels by'].every(c => table.cells.includes(c)), table.cells.join(' · '));
    check('every cell of every line is editable', table.editable);
    check('the columns pasted from a sheet land in the right cells',
        table.rows[2]?.description === 'Phone cases' && table.rows[2]?.cartons === '3' && table.rows[2]?.weight === '12.5' && table.rows[2]?.method === 'sea',
        JSON.stringify(table.rows[2]));
    check('a bare number is a row with nothing claimed about it',
        table.rows[0]?.description === '' && table.rows[0]?.cartons === '' && table.rows[0]?.weight === '', JSON.stringify(table.rows[0]));
    check('a line with no mode of its own starts on the list default',
        table.rows[0]?.method === 'air' && table.rows[1]?.method === 'air' && table.rows[2]?.method === 'sea',
        table.rows.map(r => `${r.number}:${r.method}`).join(', '));
    check('a line travels by air or sea, and nothing else', table.options.join(',') === 'air,sea', table.options.join(','));
    check('every cell is thumb-sized', table.minHeight >= 40, `smallest ${table.minHeight}px`);
    check('the table does not run off the side of the screen', table.overflow <= 1, `${table.overflow}px of overflow`);

    /* The whole list at once, then one line and one figure by hand. */
    await page.evaluate(() => {
        const seen = el => el.offsetParent !== null || el.getClientRects().length > 0;
        [...document.querySelectorAll('button')].filter(seen).find(b => /all by sea/i.test(b.textContent.trim()))?.click();
    });
    await new Promise(r => setTimeout(r, 120));
    const allSea = await page.evaluate(() => [...document.querySelectorAll('[data-prealert-row]')].map(b => b.querySelector('[data-cell="shipping_method"]')?.value));
    check('"All by sea" sets every line at once', allSea.every(v => v === 'sea'), allSea.join(','));

    await page.evaluate(() => {
        const set = (block, name, value) => {
            const field = block.querySelector(`[data-cell="${name}"]`);
            const setter = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value').set;
            setter.call(field, value);
            field.dispatchEvent(new Event('input', { bubbles: true }));
        };
        const first = document.querySelectorAll('[data-prealert-row]')[0];
        set(first, 'description', 'Shoes — 2 pairs');
        set(first, 'expected_quantity', '2');
        set(first, 'expected_weight', '18.5');
        first.querySelector('[data-cell="shipping_method"]').value = 'air';
        first.querySelector('[data-cell="shipping_method"]').dispatchEvent(new Event('change', { bubbles: true }));

        /* ...and the third line is not theirs after all. */
        const seen = el => el.offsetParent !== null || el.getClientRects().length > 0;
        [...document.querySelectorAll('[data-prealert-row]')][2]
            .querySelector('[data-remove-row]')?.click();
    });
    await new Promise(r => setTimeout(r, 150));

    const afterEdit = await page.evaluate(() => ({
        rows: [...document.querySelectorAll('[data-prealert-row]')].map(b => ({
            number: b.getAttribute('data-number'),
            description: b.querySelector('[data-cell="description"]')?.value,
            cartons: b.querySelector('[data-cell="expected_quantity"]')?.value,
            weight: b.querySelector('[data-cell="expected_weight"]')?.value,
            method: b.querySelector('[data-cell="shipping_method"]')?.value,
        })),
        box: document.querySelector('.modal textarea')?.value || '',
    }));

    check('a line can be taken off the list', afterEdit.rows.length === 2 && !afterEdit.box.includes('9823019410490'),
        `${afterEdit.rows.length} rows; box: ${afterEdit.box.split('\n').join(' / ')}`);
    check('and the correction is on the row it was typed into',
        afterEdit.rows[0]?.description === 'Shoes — 2 pairs' && afterEdit.rows[0]?.cartons === '2' && afterEdit.rows[0]?.weight === '18.5' && afterEdit.rows[0]?.method === 'air',
        JSON.stringify(afterEdit.rows[0]));

    /* What the importer submits is what the records get — per number. */
    await page.evaluate(() => {
        const seen = el => el.offsetParent !== null || el.getClientRects().length > 0;
        const submit = [...document.querySelectorAll('.modal button')].filter(seen).find(b => b.type === 'submit');
        submit?.click();
    });
    await new Promise(r => setTimeout(r, 400));

    const submitted = await page.evaluate(() => {
        const last = [...window.__visits].reverse().find(v => v.method === 'post') || null;
        let rows = null;
        try { rows = JSON.parse(last?.data?.rows || '[]'); } catch { rows = null; }
        return {
            url: last?.url ? String(last.url) : null,
            numbers: last?.data?.numbers ?? null,
            rows,
        };
    });

    check('the paste is submitted to the records', /customer\.packages\.bulk/.test(submitted.url || ''), String(submitted.url));
    check('the numbers go as the list, exactly as before', (submitted.numbers || '').split('\n').length === 2, (submitted.numbers || '').split('\n').join(' / '));
    check('and each number carries its own details',
        submitted.rows?.length === 2
            && submitted.rows[0]?.number === 'YT893472501CN'
            && submitted.rows[0]?.description === 'Shoes — 2 pairs'
            && submitted.rows[0]?.expected_quantity === '2'
            && submitted.rows[0]?.expected_weight === '18.5'
            && submitted.rows[0]?.shipping_method === 'air',
        JSON.stringify(submitted.rows?.[0] || null));
    check('no two lines share one description any more',
        submitted.rows?.[0]?.description !== submitted.rows?.[1]?.description,
        `${submitted.rows?.[0]?.description} vs ${submitted.rows?.[1]?.description}`);
    check('the page threw nothing', errors.length === 0, errors.slice(0, 2).join(' | '));

    await page.close();
}

await browser.close();
server.close();
console.log(failed ? `\n✗ ${failed} check(s) failed\n` : '\n✓ an importer\'s paste is a table, filled in line by line, at both widths\n');
process.exit(failed ? 1 : 0);
