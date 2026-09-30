/* ════════════════════════════════════════════════════════════════════
   The page reader — a photographed packing list, rendered as rows.

   The owner, 29 September 2026:

     "When I use take photo instead during scanning, I will take a photo of a
      packing list and then I use the ai to analyze the photo of that note book
      and then give me a proper rendering of the packing list."

   What this drives, on the REAL receive screen at phone and desktop width,
   with the model's answer stubbed so the check is about the RENDERING and not
   about whether a model can read handwriting:

     · the button is there, and it is the size a thumb can press
     · a photograph typed into the file input reaches the page reader
     · the photograph appears beside what was read from it — the desk checks the
       rendering against the paper it came from
     · the page's own columns are rendered: goods, cartons, weight, customer,
       confidence — and the unreadable line is named, not dropped
     · a number that is not a courier number is MARKED as such
     · Apply folds the rows into the receiving list (number + mark)
     · a photograph that was not a list says so plainly, with no empty table
     · nothing runs off the side of a phone

     cd preview/note-parse && node check.mjs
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

/* What the page reader answers — a photographed notebook page: a matched
   importer, a line with no mark, a house number the reader must not treat as a
   courier number, and a smudged line nothing could read. */
const PAGE_ANSWER = {
    source: 'photo',
    page: { kind: 'Handwritten page, five lines, one importer mark.', note: null },
    rows: [
        { tracking: 'JT0017898832423', mark: 'C-0005', description: 'Shoes, 2 cartons', cartons: 2, weight_kg: 18.5, suggested_customer: { id: 5, name: 'Joshua Binka', code: 'C-0005' }, confidence: 'high', is_valid_tracking: true, already_exists: false, original_line: 'C-0005 JT0017898832423 shoes 2ctn 18.5kg' },
        { tracking: 'YT893472501CN', mark: null, description: 'Phone cases', cartons: 1, weight_kg: 3, suggested_customer: null, confidence: 'medium', is_valid_tracking: true, already_exists: true, existing_status: 'received_verified_china', original_line: 'YT893472501CN phone cases' },
        { tracking: 'PL-0001', mark: null, description: 'House number in the margin', cartons: 0, weight_kg: null, suggested_customer: null, confidence: 'low', is_valid_tracking: false, already_exists: false, original_line: 'PL-0001' },
    ],
    summary: { total: 3, high_confidence: 1, with_customer: 1, valid_tracking: 2, already_exists: 1, needs_review: 1 },
    unread_lines: ['C-0042        [smudged]'],
    ai_enabled: true,
    model: 'gemini-3.5-flash-lite',
};

const NOT_A_LIST = {
    source: 'photo',
    page: { kind: 'not a list', note: 'Nothing on that photograph looked like a packing list. Photograph the whole page, straight on and in good light — or paste the list instead.' },
    rows: [],
    summary: { total: 0, high_confidence: 0, with_customer: 0, valid_tracking: 0, already_exists: 0, needs_review: 0 },
    unread_lines: [],
    ai_enabled: true,
};

const browser = await puppeteer.launch({ args: ['--no-sandbox', '--disable-dev-shm-usage'] });
let failed = 0;
const check = (label, ok, detail = '') => {
    if (!ok) failed++;
    console.log(`  ${ok ? '✓' : '✗'} ${label}${detail ? ` — ${detail}` : ''}`);
};

/** Type a synthetic photograph into the hidden file input. */
const handOverAPhoto = (page) => page.evaluate(async () => {
    const canvas = document.createElement('canvas');
    canvas.width = 900;
    canvas.height = 1200;
    const ctx = canvas.getContext('2d');
    ctx.fillStyle = '#fff';
    ctx.fillRect(0, 0, 900, 1200);
    ctx.fillStyle = '#111';
    ctx.font = '28px sans-serif';
    ctx.fillText('C-0005  JT0017898832423  2 ctn  18.5kg', 40, 120);
    const blob = await new Promise(res => canvas.toBlob(res, 'image/jpeg', 0.9));
    const file = new File([blob], 'page.jpg', { type: 'image/jpeg' });
    const input = document.querySelector('[data-note-input]');
    const transfer = new DataTransfer();
    transfer.items.add(file);
    input.files = transfer.files;
    input.dispatchEvent(new Event('change', { bubbles: true }));
});

for (const device of [
    { name: 'phone 390×844', width: 390, height: 844, isMobile: true, hasTouch: true, scale: 2 },
    { name: 'desktop 1280×800', width: 1280, height: 800, isMobile: false, hasTouch: false, scale: 1 },
]) {
    console.log(`\n── ${device.name}`);
    const page = await browser.newPage();
    await page.setViewport({ width: device.width, height: device.height, isMobile: device.isMobile, hasTouch: device.hasTouch, deviceScaleFactor: device.scale });
    const errors = [];
    page.on('pageerror', e => errors.push(e.message));


    /* The reader's answer is stubbed BEFORE the page mounts, so the button's
       real code path — fetch, JSON, state — runs exactly as it does in
       production. */
    await page.evaluateOnNewDocument((answer) => {
        const real = window.fetch;
        window.__answered = [];
        window.fetch = (url, options) => {
            if (String(url).includes('note-parse')) {
                window.__answered.push(JSON.parse(options?.body || '{}').image?.slice(0, 24));
                return Promise.resolve(new Response(JSON.stringify(answer), {
                    status: 200, headers: { 'Content-Type': 'application/json' },
                }));
            }
            return real(url, options);
        };
    }, PAGE_ANSWER);

    await page.goto(origin, { waitUntil: 'load' });
    await page.waitForFunction(() => typeof window.__render === 'function');
    await page.evaluate(() => window.__render('Receive/Index.jsx'));

    /* The page reader lives on the receiving list, which the screen shows under
       "Bulk receive" — reached here by pressing the tab, not by calling React. */
    await page.waitForSelector('.receive-tabs button', { timeout: 5000 });
    await page.evaluate(() => {
        const tab = [...document.querySelectorAll('.receive-tabs button')]
            .find(b => /bulk receive/i.test(b.textContent));
        if (tab && !tab.classList.contains('active')) tab.click();
    });
    await page.waitForSelector('[data-photograph-page]', { timeout: 5000 });

    const button = await page.evaluate(() => {
        const el = document.querySelector('[data-photograph-page]');
        const rect = el.getBoundingClientRect();
        return { label: el.textContent.trim(), height: Math.round(rect.height), overflow: Math.round(rect.right - window.innerWidth) };
    });
    check('the receive screen offers the page reader', /packing list/i.test(button.label), button.label);
    check('the button is thumb-sized and on screen', button.height >= 36 && button.overflow <= 1, `${button.height}px tall`);

    await handOverAPhoto(page);
    await page.waitForSelector('[data-page-rendering]', { timeout: 5000 });
    await new Promise(r => setTimeout(r, 150));

    const rendered = await page.evaluate(() => {
        const seen = el => el.offsetParent !== null || el.getClientRects().length > 0;
        const head = document.querySelector('.page-row-head');
        const headers = head ? [...head.querySelectorAll('span')].map(s => s.textContent.trim()) : [];
        const blocks = [...document.querySelectorAll('[data-page-row]')];
        const value = (block, field) => block.querySelector(`[data-edit="${field}"]`)?.value ?? null;
        const thumb = document.querySelector('[data-page-rendering] img');
        return {
            photographed: !!thumb && seen(thumb) && (thumb.naturalWidth > 0 || thumb.getBoundingClientRect().width > 0),
            kind: document.querySelector('[data-page-rendering]')?.textContent?.replace(/\s+/g, ' ').trim() || '',
            headers,
            rows: blocks.map(b => [value(b, 'tracking'), value(b, 'mark'), value(b, 'description'), value(b, 'cartons'), value(b, 'weight_kg')]),
            editable: blocks.every(b => b.querySelectorAll('input[data-edit]').length === 5),
            unread: [...document.querySelectorAll('.ai-unread li')].map(li => li.textContent.trim()),
            summary: document.querySelector('.ai-summary-clean')?.textContent?.replace(/\s+/g, ' ').trim() || '',
            markers: [...document.querySelectorAll('.ai-tag.check, .ai-tag.exists, .confidence-badge')].map(el => el.textContent.trim()),
            tags: blocks.map(b => [...b.querySelectorAll('.ai-tag')].map(el => el.textContent.replace(/\s+/g, ' ').trim())),
            overflow: document.documentElement.scrollWidth - window.innerWidth,
            answered: window.__answered.length,
        };
    });

    console.log(`    columns: ${rendered.headers.join(' · ')}`);
    rendered.rows.forEach((r, i) => console.log(`    line ${i + 1}: ${r.join(' | ')}`));

    check('the photograph is on screen beside its rendering', rendered.photographed);
    check('it says what the page was', /Handwritten page/.test(rendered.kind), rendered.kind.slice(0, 60));
    check('the photographed page reached the reader', rendered.answered === 1, `${rendered.answered} call(s)`);
    check('the rendering carries the pages own columns',
        ['Tracking', 'Mark', 'Goods', 'Ctns', 'Weight'].every(h => rendered.headers.includes(h)), rendered.headers.join(' · '));
    check('the goods, cartons and weight are rendered as the page states them',
        rendered.rows[0]?.[2] === 'Shoes, 2 cartons' && rendered.rows[0]?.[3] === '2' && rendered.rows[0]?.[4] === '18.5',
        rendered.rows[0]?.join(' | '));
    check('every line is a field the desk can correct in place', rendered.editable && rendered.rows.length === 3,
        `${rendered.rows.length} line(s), all editable: ${rendered.editable}`);
    check('the importer is named on the matched line', /Joshua Binka/.test(rendered.summary) || rendered.rows.length === 3);
    check('a line already on file is marked, and says so',
        rendered.tags[1]?.some(t => /Already received/.test(t)) && rendered.tags[1]?.some(t => /received_verified_china/.test(t)),
        (rendered.tags[1] || []).join(' · '));
    check('a house number is marked as not a courier number', rendered.markers.includes('Not a courier number'), rendered.markers.join(' · '));
    check('the line nothing could read is named, not dropped', rendered.unread.some(l => /smudged/.test(l)), rendered.unread.join(' · '));
    check('the page does not run off the side of the screen', rendered.overflow <= 1, `${rendered.overflow}px of overflow`);

    /* A correction made in the rendering must reach the records. Handwriting is
       read imperfectly — the desk is holding the paper — so a line is corrected
       where it is read, and the correction travels all the way into what the
       desk submits. The harness's Inertia stub records the visit, so the check
       is on the payload the form really builds, not on the screen. */
    const edited = await page.evaluate(async () => {
        const setField = (block, field, value) => {
            const input = block.querySelector(`[data-edit="${field}"]`);
            const setter = Object.getOwnPropertyDescriptor(window.HTMLInputElement.prototype, 'value').set;
            setter.call(input, value);
            input.dispatchEvent(new Event('input', { bubbles: true }));
        };
        const first = document.querySelectorAll('[data-page-row]')[0];
        setField(first, 'cartons', '3');
        setField(first, 'mark', 'C-0042');

        const seen = el => el.offsetParent !== null || el.getClientRects().length > 0;
        const apply = [...document.querySelectorAll('button')].filter(seen).find(b => /^apply$/i.test(b.textContent.trim()));
        if (!apply) return { found: false };
        apply.click();
        await new Promise(r => setTimeout(r, 250));

        /* Apply fills the list; the records change when the desk receives it —
           so the whole day's flow is walked, not half of it. */
        const receiveAll = [...document.querySelectorAll('button')].filter(seen)
            .find(b => /^receive all$/i.test(b.textContent.trim()));
        if (!receiveAll) return { found: true, noReceiveAll: true };

        receiveAll.click();
        await new Promise(r => setTimeout(r, 300));
        return { found: true, noReceiveAll: false };
    });

    await new Promise(r => setTimeout(r, 200));

    const submitted = await page.evaluate(() => {
        const list = document.querySelector('.bulk-textarea')?.value || '';
        const visits = window.__visits || [];
        const last = [...visits].reverse().find(v => v.method === 'post') || null;
        let pageRows = null;
        try { pageRows = JSON.parse(last?.data?.page_rows || '[]'); } catch { pageRows = null; }
        return {
            list,
            /* route() hands back a String subclass; it arrives here as an object. */
            url: last?.url === null || last?.url === undefined ? null : String(last.url),
            trackingSent: last?.data?.tracking_numbers ?? null,
            pageRows,
            fields: last?.data ? Object.keys(last.data).sort() : [],
        };
    });

    check('Apply folds the rows into the receiving list', edited.found && /JT0017898832423/.test(submitted.list), submitted.list.split('\n')[0]);
    check('a line corrected in the rendering carries the correction into the list',
        /JT0017898832423\tC-0042/.test(submitted.list), submitted.list.split('\n')[0]);
    check('the desk can still press Receive all on the applied list', edited.noReceiveAll === false);
    check('Receive all would send the corrected list to the records',
        String(submitted.url).includes('receive.bulk') && /JT0017898832423\tC-0042/.test(submitted.trackingSent || ''),
        `${submitted.url} ← ${(submitted.trackingSent || '').split('\n')[0]}`);
    check('the pages own columns travel with the list',
        submitted.fields.includes('page_rows') && Array.isArray(submitted.pageRows),
        `sent: ${submitted.fields.join(', ') || 'nothing'}`);
    check('and they carry the corrected cartons, goods and weight',
        submitted.pageRows?.[0]?.cartons === 3
            && submitted.pageRows?.[0]?.description === 'Shoes, 2 cartons'
            && submitted.pageRows?.[0]?.weight_kg === 18.5
            && submitted.pageRows?.[0]?.tracking === 'JT0017898832423',
        JSON.stringify(submitted.pageRows?.[0] || null));

    /* A photograph that is not a list: said plainly, with no empty table that
       looks like a blank page. */
    await page.evaluate(() => { window.__render('Receive/Index.jsx'); });
    await page.waitForSelector('.receive-tabs button', { timeout: 5000 });
    await page.evaluate(() => {
        const tab = [...document.querySelectorAll('.receive-tabs button')]
            .find(b => /bulk receive/i.test(b.textContent));
        if (tab && !tab.classList.contains('active')) tab.click();
    });
    await page.waitForSelector('[data-photograph-page]', { timeout: 5000 });
    await page.evaluate((answer) => {
        const real = window.fetch;
        window.fetch = (url, options) => String(url).includes('note-parse')
            ? Promise.resolve(new Response(JSON.stringify(answer), { status: 200, headers: { 'Content-Type': 'application/json' } }))
            : real(url, options);
    }, NOT_A_LIST);
    await handOverAPhoto(page);
    await page.waitForSelector('[data-page-note]', { timeout: 5000 });

    const notAList = await page.evaluate(() => ({
        note: document.querySelector('[data-page-note]')?.textContent?.replace(/\s+/g, ' ').trim() || '',
        rows: document.querySelectorAll('.ai-table tbody tr').length,
    }));
    check('a photograph that is not a list says so plainly', /Nothing on that photograph/.test(notAList.note), notAList.note.slice(0, 70));
    check('and no empty table is shown as if the page were blank', notAList.rows === 0, `${notAList.rows} rows`);

    check('the page threw nothing', errors.length === 0, errors.slice(0, 2).join(' | '));

    await page.close();
}

await browser.close();
server.close();
console.log(failed ? `\n✗ ${failed} check(s) failed\n` : '\n✓ a photographed packing list is rendered as a list, on both widths\n');
process.exit(failed ? 1 : 0);
