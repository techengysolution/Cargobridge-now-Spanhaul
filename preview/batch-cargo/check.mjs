/* ════════════════════════════════════════════════════════════════════
   One shipment, opened — and the group's journey onto it.

   The owner, 29 September 2026:

     "The consolidate group simply is a group of packages that belongs to one
      owner … both the single item and the consolidated item will be in the
      same shipment batch … A shipment batch may have multiple consolidated
      carton of goods from different importers … A consolidated package then
      must be treated like how a package will be treated but in a different way.
      So this means we should be able to assign a consolidated goods to a
      shipment batch. When I press on a shipment batch it should be able to open
      that batch and give me items of that batch."

   What this drives, on the REAL page at phone and desktop width:

     · pressing a shipment gives its items, importer by importer
     · a consolidated group reads as ONE unit — its reference, its cartons, its
       CBM and its weight — and its cartons are listed underneath it
     · loose cartons of the same importer sit beside it as Singles
     · the figures lead with the measure the cargo is charged on (sea → CBM)
     · a carton can be taken off, and a whole group can be taken off
     · on the group's own page: every open shipment that can take the group is
       offered to "Add to shipment", the importer's own method first — and one
       stated otherwise is marked, in words, before the desk insists
     · nothing runs off the side of a phone

   A page that cannot be read on a phone is not done. Measured, not assumed.

     cd preview/batch-cargo && node check.mjs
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

const visible = el => el.offsetParent !== null || el.getClientRects().length > 0;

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

    /* ── the shipment page ─────────────────────────────────────────────── */
    await page.evaluate(() => window.__render('Batches/Show.jsx'));
    await page.waitForSelector('[data-cargo-importer]', { timeout: 5000 });

    const view = await page.evaluate(() => {
        const seen = el => el.offsetParent !== null || el.getClientRects().length > 0;
        const importers = [...document.querySelectorAll('[data-cargo-importer]')].filter(seen)
            .map(section => ({
                who: section.getAttribute('data-cargo-importer'),
                text: section.textContent.replace(/\s+/g, ' ').trim(),
                firstGroupTop: (() => {
                    const group = section.querySelector('[data-cargo-group]');
                    const table = group ? group.querySelector('table') : null;
                    return group && table ? { group: group.getBoundingClientRect().top, table: table.getBoundingClientRect().top } : null;
                })(),
            }));
        const groupTable = document.querySelector('[data-cargo-table="group"]');
        const singles = document.querySelector('[data-cargo-table="singles"]');
        const removeGroup = [...document.querySelectorAll('button')].filter(seen)
            .find(b => /take group off/i.test(b.textContent));
        const removeCarton = [...document.querySelectorAll('button[aria-label]')].filter(seen)
            .find(b => /take off shipment/i.test(b.getAttribute('aria-label') || ''));
        return {
            importers,
            hasGroupTable: !!groupTable && seen(groupTable),
            hasSingles: !!singles && seen(singles),
            removeGroupHeight: removeGroup ? Math.round(removeGroup.getBoundingClientRect().height) : 0,
            hasRemoveCarton: !!removeCarton,
            addGroups: !!document.querySelector('[data-add-groups]') && seen(document.querySelector('[data-add-groups]')),
            groupRows: [...document.querySelectorAll('[data-group-agrees]')].filter(seen).map(row => ({
                agrees: row.getAttribute('data-group-agrees'),
                text: row.textContent.replace(/\s+/g, ' ').trim(),
                marked: !!row.querySelector('[data-stated-other]'),
            })),
            /* The load tile must lead with CBM on this sea shipment. */
            cbmFirst: (() => {
                const tile = [...document.querySelectorAll('.summary-tile')]
                    .find(t => /charged on/i.test(t.textContent));
                return tile ? tile.textContent.replace(/\s+/g, ' ').trim() : null;
            })(),
            overflow: document.documentElement.scrollWidth - window.innerWidth,
        };
    });

    check('the shipment opens with its importers', view.importers.length === 2,
        view.importers.map(i => i.who).join(' · '));
    check('the group reads as one unit above its cartons',
        view.hasGroupTable && view.importers[0]?.firstGroupTop
        && view.importers[0].firstGroupTop.group < view.importers[0].firstGroupTop.table,
        view.importers[0]?.firstGroupTop
            ? `group header y=${Math.round(view.importers[0].firstGroupTop.group)} above its table y=${Math.round(view.importers[0].firstGroupTop.table)}`
            : 'no group found');
    check('the group\'s own figures are on screen (cartons · CBM · kg)',
        /3 packages · 6 cartons · 0\.960 CBM · 111\.20 kg/.test(view.importers[0]?.text || ''),
        (view.importers[0]?.text || '').slice(0, 90));
    check('the same importer\'s loose carton sits beside the group as a single',
        view.hasSingles && /Singles/.test(view.importers[0]?.text || ''),
        view.hasSingles ? 'a Singles table is on screen' : 'no Singles table');
    check('the other importer\'s cargo is listed separately', view.importers[1]?.text?.includes('Naomi')
        && !view.importers[1].text.includes('CONS-00002'), '');
    check('the sea shipment leads with volume (charged on)',
        /CBM/.test(view.cbmFirst || '') && (view.cbmFirst || '').indexOf('CBM') < (view.cbmFirst || '').indexOf('kg'),
        view.cbmFirst || 'no load tile');
    check('a whole group can be taken off, with a thumb-sized button',
        view.removeGroupHeight >= 36, `${view.removeGroupHeight}px tall`);
    check('a single carton can be taken off too', view.hasRemoveCarton);
    check('groups that can still be added whole are offered', view.addGroups);
    check('the importer\'s own method leads, and a group stated otherwise is marked in words',
        view.groupRows.length === 2
        && view.groupRows[0].agrees === 'yes'
        && view.groupRows[1].agrees === 'no'
        && view.groupRows[1].marked
        && /Importer says AIR/.test(view.groupRows[1].text),
        view.groupRows.map(r => `${r.agrees}:${r.marked}`).join(' · '));
    check('the marked group says "Load anyway" — the desk is offered the decision, not blocked',
        /Load anyway/.test(view.groupRows[1]?.text || '')
        && /Add to shipment/.test(view.groupRows[0]?.text || ''),
        (view.groupRows[1]?.text || '').slice(0, 80));
    check('the page does not run off the side of the screen', view.overflow <= 1, `${view.overflow}px of overflow`);

    /* ── the group's page: putting the whole group on a shipment ───────── */
    await page.evaluate(() => window.__render('Consolidations/Show.jsx'));
    await page.waitForSelector('[data-group-shipment]', { timeout: 5000 });

    const groupPage = await page.evaluate(() => {
        const seen = el => el.offsetParent !== null || el.getClientRects().length > 0;
        const panel = document.querySelector('[data-group-shipment]');
        const form = document.querySelector('[data-add-to-shipment]');
        const rows = [...document.querySelectorAll('[data-shipment-choice]')].filter(seen);
        return {
            panelVisible: !!panel && seen(panel),
            hasForm: !!form && seen(form),
            options: rows.map(row => row.textContent.replace(/\s+/g, ' ').trim()),
            agrees: rows.map(row => row.getAttribute('data-agrees')),
            /* The panel is the FIRST thing under the group's heading now: the
               owner could not find it below the money block on 30 September. */
            panelAboveMoney: (() => {
                const money = document.querySelector('.owner-company-summary');
                return !!panel && !!money && panel.getBoundingClientRect().top < money.getBoundingClientRect().top;
            })(),
            submit: form ? [...form.querySelectorAll('button')].some(b => /add the whole group/i.test(b.textContent) && seen(b)) : false,
            marked: (() => {
                const flag = panel ? panel.querySelector('[data-stated-other]') : null;
                return flag ? flag.textContent.replace(/\s+/g, ' ').trim() : null;
            })(),
            overflow: panel ? Math.round(panel.getBoundingClientRect().right - window.innerWidth) : 0,
        };
    });

    check('the group\'s page shows where it travels, above the money block', groupPage.panelVisible && groupPage.panelAboveMoney,
        groupPage.panelVisible ? (groupPage.panelAboveMoney ? 'first under the heading' : 'below the summary') : 'panel missing');
    check('it offers every open shipment that can take the whole group', groupPage.options.length === 2,
        groupPage.options.join(' · '));
    check('the shipment whose method the importer stated leads the list',
        /^SH-0007/.test(groupPage.options[0] || ''), groupPage.options[0] || 'none');
    check('the one stated otherwise is labelled with the importer\'s own method',
        /Importer says AIR/.test(groupPage.options[1] || ''), groupPage.options[1] || 'none');
    check('and a button to add it in one action', groupPage.submit);
    check('the panel does not run off the side of the screen', groupPage.overflow <= 1, `${groupPage.overflow}px past the edge`);

    /* ── the Bills list: the journey starts where the groups are listed ── */
    await page.evaluate(() => window.__render('Consolidations/Index.jsx'));
    await page.waitForSelector('tbody tr', { timeout: 5000 });

    const list = await page.evaluate(() => {
        const seen = el => el.offsetParent !== null || el.getClientRects().length > 0;
        const rows = [...document.querySelectorAll('tbody tr')].map(row => ({
            state: row.getAttribute('data-shipment-state'),
            text: row.textContent.replace(/\s+/g, ' ').trim(),
            action: !!row.querySelector('[data-add-group-to-shipment]'),
        }));
        const strip = document.querySelector('[data-unassigned-strip]');
        return {
            rows,
            strip: strip ? strip.textContent.replace(/\s+/g, ' ').trim() : null,
            filter: !!document.querySelector('[data-show-unassigned]'),
            overflow: document.documentElement.scrollWidth - window.innerWidth,
        };
    });

    check('the list says where each group is', list.rows.length === 3
        && list.rows[0].state === 'none' && /Not on a shipment yet/.test(list.rows[0].text)
        && list.rows[1].state === 'partly' && /Partly loaded/.test(list.rows[1].text)
        && list.rows[2].state === 'all' && /On SH-0008/.test(list.rows[2].text),
        list.rows.map(r => `${r.state}`).join(' · '));
    check('a group still waiting for a shipment can be loaded from the row',
        list.rows[0].action && list.rows[1].action && !list.rows[2].action,
        list.rows.map(r => `${r.state}:${r.action}`).join(' · '));
    check('the top of the list says how many groups are waiting, with a filter',
        /2 groups are not on a shipment yet/.test(list.strip || '') && list.filter,
        list.strip || 'no strip');
    check('the list does not run off the side of the screen', list.overflow <= 1, `${list.overflow}px of overflow`);

    /* Press "Add to shipment" on the first group: the dialog must ask the
       server for the shipments and then offer them. */
    await page.evaluate(() => {
        window.fetch = async () => ({ ok: true, status: 200, json: async () => ({
            group: { id: 2, reference: 'CONS-00002', customer: 'Joshua Binka' },
            unchosen: 3, can_assign: true,
            choices: [
                { id: 7, reference: 'SH-0007', shipping_method: 'sea', status: 'open_for_assignment', origin: 'Shenzhen', destination: 'Tema', can_take_this_group: true, why_not: [], agrees: true, against_method: 0, against_sentence: null, declared_method: 'sea' },
                { id: 9, reference: 'SH-0009', shipping_method: 'sea', status: 'loading', origin: 'Guangzhou', destination: 'Tema', can_take_this_group: true, why_not: [], agrees: false, against_method: 3, against_sentence: 'CONS-00002 has 3 cartons the importer says travel AIR and this shipment is SEA.', declared_method: 'air' },
            ],
        }) });
        window.__visits.length = 0;
        document.querySelector('[data-add-group-to-shipment]').click();
    });
    await page.waitForSelector('[data-group-shipment-dialog]', { timeout: 5000 });
    await new Promise(resolve => setTimeout(resolve, 120));

    const dialog = await page.evaluate(() => {
        const rows = [...document.querySelectorAll('[data-group-shipment-dialog] [data-shipment-choice]')];
        return {
            visible: !!document.querySelector('[data-group-shipment-dialog]'),
            rows: rows.map(row => ({ agrees: row.getAttribute('data-agrees'), text: row.textContent.replace(/\s+/g, ' ').trim() })),
            assign: !!document.querySelector('[data-group-assign]'),
        };
    });

    check('pressing it opens the group\'s shipments without leaving the list', dialog.visible && dialog.rows.length === 2);
    check('the importer\'s own method leads, and the other is marked',
        dialog.rows[0].agrees === 'yes' && dialog.rows[1].agrees === 'no' && /Importer says AIR/.test(dialog.rows[1].text),
        dialog.rows.map(r => `${r.agrees}`).join(' · '));

    /* Choose the marked one and confirm: the insistence must reach the server. */
    const dialogs = [];
    page.on('dialog', async d => { dialogs.push(d.message()); await d.accept(); });
    await page.evaluate(() => {
        document.querySelector('[data-shipment-choice][data-agrees="no"] input[type="radio"]').click();
    });
    await new Promise(resolve => setTimeout(resolve, 120));
    const warning = await page.evaluate(() => {
        const note = document.querySelector('[data-will-notice]');
        return note ? note.textContent.replace(/\s+/g, ' ').trim() : null;
    });
    check('choosing the marked shipment says what the records will say',
        /records the cartons as SEA cargo/.test(warning || ''), warning || 'no notice');

    await page.evaluate(() => document.querySelector('[data-group-assign]').click());
    await new Promise(resolve => setTimeout(resolve, 200));
    const posted = await page.evaluate(() => window.__visits.filter(v => v.method === 'post').map(v => ({ url: String(v.url), data: v.data })));

    check('the desk is asked before the group is overruled', /travel AIR and this shipment is SEA/.test(dialogs.pop() || ''),
        dialogs.join(' | '));
    check('and the whole group is posted with the insistence attached',
        posted.length === 1 && posted[0].data.insist === true && String(posted[0].data.shipment_batch_id) === '9',
        JSON.stringify(posted[0]?.data || {}));

    check('the page threw nothing', errors.length === 0, errors.slice(0, 2).join(' | '));

    await page.close();
}

await browser.close();
server.close();
console.log(failed ? `\n✗ ${failed} check(s) failed\n` : '\n✓ a shipment reads importer by importer, groups and singles, on both widths\n');
process.exit(failed ? 1 : 0);
