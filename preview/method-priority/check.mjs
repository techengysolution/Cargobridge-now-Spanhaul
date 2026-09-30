/* ════════════════════════════════════════════════════════════════════
   The importer's method leads, and the warehouse may insist — in the screen.

   The owner, 30 September 2026, in his own words:

     "because they get to select which shipment method, when an item is being
      added to a batch and this batch is sea, sea items should appear first, but
      if the warehouse decides to still take air to sea prompt first but allow it
      they insist. What the importers say the shipment method should be should
      always stay a priority when loading to a batch unless the warehouse still
      wants to do something else."

   This drives the REAL screens in a real browser, at phone and desktop width:

     · the picker lists the shipment's own method first, and a carton stated
       otherwise is marked in words, after the ones that agree
     · ticking only cartons that agree posts straight away — no question asked
     · ticking one stated otherwise asks FIRST, names the cartons, and only then
       posts — with `insist: true`, the flag the server refuses to infer
     · the same, on the shipment page and on the group's page, for a whole group

   A page that cannot be read on a phone is not done. Measured, not assumed.

     cd preview/method-priority && node check.mjs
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

const browser = await puppeteer.launch({ args: ['--no-sandbox', '--disable-dev-shm-usage'] });
let failed = 0;
const check = (label, ok, detail = '') => {
    if (!ok) failed++;
    console.log(`  ${ok ? '✓' : '✗'} ${label}${detail ? ` — ${detail}` : ''}`);
};

/* Every window.confirm the page raises, in order, with what the desk answered.
   A dismissed dialog is how a person says no; `answer` decides which. */
const armDialogs = (page, answer = true) => {
    const seen = [];
    page.on('dialog', async dialog => {
        seen.push({ type: dialog.type(), message: dialog.message() });
        await (answer ? dialog.accept() : dialog.dismiss());
    });
    return seen;
};

for (const device of [
    { name: 'phone 390×844', width: 390, height: 844, isMobile: true, hasTouch: true, scale: 2 },
    { name: 'desktop 1280×800', width: 1280, height: 800, isMobile: false, hasTouch: false, scale: 1 },
]) {
    console.log(`\n── ${device.name}`);
    const page = await browser.newPage();
    await page.setViewport({ width: device.width, height: device.height, isMobile: device.isMobile, hasTouch: device.hasTouch, deviceScaleFactor: device.scale });
    const errors = [];
    page.on('pageerror', e => errors.push(e.message));
    const dialogs = armDialogs(page, true);

    await page.goto(origin, { waitUntil: 'load' });
    await page.waitForFunction(() => typeof window.__render === 'function');

    /* ── the picker ────────────────────────────────────────────────────── */
    const openPicker = async target => {
        await target.evaluate(() => window.__render('Batches/Index.jsx'));
        await new Promise(resolve => setTimeout(resolve, 150));
        await target.evaluate(() => window.__interact('Batches/Index.jsx'));
        await target.waitForSelector('.picker-list li', { timeout: 5000 });
    };

    await openPicker(page);

    const list = await page.evaluate(() => {
        const rows = [...document.querySelectorAll('.picker-list li')].map(li => ({
            tracking: (li.querySelector('code') || {}).textContent || '',
            agrees: li.getAttribute('data-agrees') === 'no' ? 'no' : 'yes',
            marked: !!li.querySelector('[data-stated-other]'),
            flag: (li.querySelector('[data-stated-other]') || {}).textContent || '',
            left: li.querySelector('.picker-flag') ? Math.round(li.querySelector('.picker-flag').getBoundingClientRect().left) : null,
            right: li.querySelector('.picker-flag') ? Math.round(li.querySelector('.picker-flag').getBoundingClientRect().right) : null,
        }));
        const note = document.querySelector('[data-picker-note]');
        return {
            rows,
            note: note ? note.textContent.replace(/\s+/g, ' ').trim() : null,
            header: (document.querySelector('.picker-modal .modal-head p') || {}).textContent || '',
            overflow: document.documentElement.scrollWidth - window.innerWidth,
        };
    });

    const agreeing = list.rows.filter(r => r.agrees === 'yes');
    const differing = list.rows.filter(r => r.agrees === 'no');
    const firstDiffering = list.rows.findIndex(r => r.agrees === 'no');
    const lastAgreeing = list.rows.map(r => r.agrees).lastIndexOf('yes');

    check('the list leads with the shipment\'s own method and puts the rest after it',
        agreeing.length === 2 && differing.length === 2 && lastAgreeing < firstDiffering,
        list.rows.map(r => `${r.tracking}:${r.agrees}`).join(' · '));
    check('every carton stated otherwise is marked in words, not by colour alone',
        differing.every(r => r.marked && /Importer says AIR/i.test(r.flag)),
        differing.map(r => r.flag.trim()).join(' · '));
    check('the list says how many were stated otherwise', /2 of these were stated as the other method/.test(list.note || ''),
        list.note || 'no note');
    check('the header says the importer\'s method is the priority, in plain words',
        /importer's own SEA cargo is listed first/i.test(list.header), list.header.trim());
    check('a marked row sits inside the screen on a phone',
        differing.every(r => r.right === null || r.right <= device.width),
        differing.map(r => r.right).join(' · '));
    check('the picker does not run off the side of the screen', list.overflow <= 1, `${list.overflow}px of overflow`);

    /* ── ticking only what agrees: no question, a straight post ────────── */
    await page.evaluate(() => {
        window.__visits.length = 0;
        const li = [...document.querySelectorAll('.picker-list li')].find(node => node.getAttribute('data-agrees') === 'yes');
        li.querySelector('input[type="checkbox"]').click();
    });
    await page.evaluate(() => {
        [...document.querySelectorAll('.picker-modal button')].find(b => /^Add \d+ package/.test(b.textContent.trim())).click();
    });
    await new Promise(resolve => setTimeout(resolve, 150));

    const straight = await page.evaluate(() => window.__visits.filter(v => v.method === 'post').map(v => ({ url: String(v.url), data: v.data })));
    check('ticking only cartons that agree posts with no insist attached',
        straight.length === 1 && straight[0].data.insist === undefined,
        JSON.stringify(straight[0]?.data || {}));
    check('and raises no question at all', dialogs.filter(d => d.type === 'confirm').length === 0,
        String(dialogs.length));

    /* ── ticking one stated otherwise: the prompt, then the insistence ─── */
    await page.evaluate(() => {
        window.__visits.length = 0;
        // Re-open the picker fresh, and tick EVERYTHING — the agreeing rows and
        // the two stated otherwise.
        const close = [...document.querySelectorAll('.picker-modal button')].find(b => /^Cancel$/.test(b.textContent.trim()));
        if (close) close.click();
    });
    await new Promise(resolve => setTimeout(resolve, 120));
    await openPicker(page);
    await page.evaluate(() => {
        const selectAll = [...document.querySelectorAll('.picker-modal button')].find(b => /Select all/.test(b.textContent));
        selectAll.click();
    });
    await new Promise(resolve => setTimeout(resolve, 80));
    await page.evaluate(() => {
        [...document.querySelectorAll('.picker-modal button')].find(b => /^Add \d+ package/.test(b.textContent.trim())).click();
    });
    await new Promise(resolve => setTimeout(resolve, 200));

    const insisted = await page.evaluate(() => window.__visits.filter(v => v.method === 'post').map(v => ({ url: String(v.url), data: v.data })));
    const prompt = dialogs.filter(d => d.type === 'confirm').pop();

    check('ticking a carton stated otherwise asks before anything moves',
        !!prompt, prompt ? prompt.message.split('\n')[0].slice(0, 90) : 'no dialog');
    check('the question says how many, and in which direction',
        /2 carton\(s\) are stated as AIR cargo and this shipment is SEA/i.test(prompt?.message || ''),
        (prompt?.message || '').split('\n')[0]);
    check('the question names the cartons it is asking about',
        /YT893472501CN/.test(prompt?.message || '') && /8141301097411/.test(prompt?.message || ''),
        (prompt?.message || '').split('\n').pop());
    check('the question says what the records will say afterwards',
        /records will change to SEA/i.test(prompt?.message || ''));
    check('and the insistence is what is posted — a flag with a name, never inferred',
        insisted.length === 1 && insisted[0].data.insist === true && insisted[0].data.ids.length === 4,
        JSON.stringify(insisted[0]?.data || {}));
    check('the post goes to the shipment\'s own attach route',
        /attach/.test(insisted[0]?.url || ''), insisted[0]?.url || 'no post');

    /* ── saying no: nothing moves ──────────────────────────────────────── */
    const page2 = await browser.newPage();
    await page2.setViewport({ width: device.width, height: device.height, isMobile: device.isMobile, hasTouch: device.hasTouch, deviceScaleFactor: device.scale });
    armDialogs(page2, false);
    await page2.goto(origin, { waitUntil: 'load' });
    await page2.waitForFunction(() => typeof window.__render === 'function');
    await openPicker(page2);
    await page2.evaluate(() => {
        const selectAll = [...document.querySelectorAll('.picker-modal button')].find(b => /Select all/.test(b.textContent));
        selectAll.click();
    });
    await new Promise(resolve => setTimeout(resolve, 80));
    await page2.evaluate(() => {
        [...document.querySelectorAll('.picker-modal button')].find(b => /^Add \d+ package/.test(b.textContent.trim())).click();
    });
    await new Promise(resolve => setTimeout(resolve, 200));
    const refused = await page2.evaluate(() => window.__visits.filter(v => v.method === 'post').length);
    check('and when the desk says no, nothing is posted at all', refused === 0, `${refused} post(s)`);
    await page2.close();

    /* ── the shipment page: a whole group stated otherwise ─────────────── */
    await page.evaluate(() => window.__render('Batches/Show.jsx'));
    await page.waitForSelector('[data-add-groups]', { timeout: 5000 });
    dialogs.length = 0;
    await page.evaluate(() => {
        window.__visits.length = 0;
        const row = document.querySelector('[data-group-agrees="no"]');
        [...row.querySelectorAll('button')].find(b => /Load anyway/.test(b.textContent)).click();
    });
    await new Promise(resolve => setTimeout(resolve, 200));

    const groupPost = await page.evaluate(() => window.__visits.filter(v => v.method === 'post').map(v => ({ url: String(v.url), data: v.data })));
    const groupPrompt = dialogs.filter(d => d.type === 'confirm').pop();
    check('loading a group stated otherwise asks first, in the shipment\'s own words',
        /CONS-00011 has 3 cartons the importer says travel AIR and this shipment is SEA/.test(groupPrompt?.message || ''),
        (groupPrompt?.message || '').slice(0, 110));
    check('and posts the whole group with the insistence attached',
        groupPost.length === 1 && groupPost[0].data.insist === true && /groups/.test(groupPost[0].url || ''),
        JSON.stringify(groupPost[0] || {}));

    /* ── the group's page: choosing the shipment it is stated against ──── */
    await page.evaluate(() => window.__render('Consolidations/Show.jsx'));
    await page.waitForSelector('[data-add-to-shipment]', { timeout: 5000 });
    dialogs.length = 0;
    await page.evaluate(() => {
        window.__visits.length = 0;
        // The picker is rows now, not a dropdown: press the one stated otherwise.
        document.querySelector('[data-shipment-choice][data-agrees="no"] input[type="radio"]').click();
    });
    await new Promise(resolve => setTimeout(resolve, 120));

    const marked = await page.evaluate(() => {
        const row = document.querySelector('[data-add-to-shipment] [data-shipment-choice][data-agrees="no"]');
        const notice = document.querySelector('[data-add-to-shipment] [data-will-notice]');
        return {
            row: row ? row.textContent.replace(/\s+/g, ' ').trim() : null,
            notice: notice ? notice.textContent.replace(/\s+/g, ' ').trim() : null,
        };
    });
    check('the group\'s page marks the shipment it is stated against, on the row itself',
        /Importer says AIR/.test(marked.row || '') && /SH-0008/.test(marked.row || ''),
        marked.row || 'no row mark');
    check('and says, under the list, what will be recorded if the desk goes ahead',
        /records the cartons as SEA cargo/.test(marked.notice || ''), marked.notice || 'no notice');

    await page.evaluate(() => document.querySelector('[data-add-to-shipment] [data-group-assign]').click());
    await new Promise(resolve => setTimeout(resolve, 200));

    const choicePost = await page.evaluate(() => window.__visits.filter(v => v.method === 'post').map(v => ({ url: String(v.url), data: v.data })));
    const choicePrompt = dialogs.filter(d => d.type === 'confirm').pop();
    check('adding the group to that shipment asks first',
        /1 carton the importer says travels AIR and this shipment is SEA/.test(choicePrompt?.message || ''),
        (choicePrompt?.message || '').slice(0, 110));
    check('and posts with the insistence the server will not infer',
        choicePost.length === 1 && choicePost[0].data.insist === true,
        JSON.stringify(choicePost[0]?.data || {}));

    check('the page threw nothing', errors.length === 0, errors.slice(0, 2).join(' | '));

    await page.close();
}

await browser.close();
server.close();
console.log(failed ? `\n✗ ${failed} check(s) failed\n` : '\n✓ the importer\'s method leads every list, and the warehouse insists out loud\n');
process.exit(failed ? 1 : 0);
