/* ════════════════════════════════════════════════════════════════════
   The row action menu — the "…" on a shipment row.

   The owner photographed this twice on 29 September 2026: on a desktop it
   "hides itself completely until you zoom in", and on a phone the "…" "doesn't
   do anything at all".

   One defect behind both: the menu is `position: fixed` and had no coordinates,
   so it sat at its static position — at the far right of a table wider than the
   window on desktop, and off the bottom of a 390px screen on a phone. A menu
   that opens off-screen looks exactly like a menu that does nothing.

   So this drives the REAL page (Batches/Index, with the same fixture the mobile
   audit uses) at both widths, taps the "…", and measures what a person sees:

     · does the menu appear at all
     · is it entirely inside the window (not clipped, not off the edge)
     · is it big enough to use
     · does it close on Escape and on an outside click
     · and does the same live for a row at the BOTTOM of the page, where a
       dropdown opening downwards has nowhere to go

   AND the other half of the same report — which figure leads. In the same
   batch of screenshots the owner wrote: "prioritize cbm if the package is sea,
   and prioritize weight of the package is air, also in the documents." So this
   also reads the two load figures off a SEA row and an AIR row, on both widths,
   and insists that the leading one is the one that matters: CBM first for sea,
   kilograms first for air, and set in the heavier type.

     cd preview/row-menu && node check.mjs      (build the harness first:
     npx vite build --config preview/mobile-audit/vite.config.mjs)
   ════════════════════════════════════════════════════════════════════ */
import fs from 'node:fs';
import path from 'node:path';
import { createServer } from 'node:http';
import { fileURLToPath } from 'node:url';
import puppeteer from 'puppeteer';

const here = path.dirname(fileURLToPath(import.meta.url));
const repo = path.resolve(here, '../..');
const dist = path.join(repo, 'preview/mobile-audit/dist/harness.js');
const PAGE = 'Batches/Index.jsx';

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

const measure = (page) => page.evaluate(() => {
    const menu = document.querySelector('.row-menu');
    if (!menu) return { present: false };
    const r = menu.getBoundingClientRect();
    const style = getComputedStyle(menu);
    const items = [...menu.querySelectorAll('button, a')].map(el => el.textContent.trim());
    /* Is any part of it under a finger's reach and on screen? */
    return {
        present: true,
        left: Math.round(r.left), top: Math.round(r.top),
        right: Math.round(r.right), bottom: Math.round(r.bottom),
        width: Math.round(r.width), height: Math.round(r.height),
        visible: style.visibility !== 'hidden' && style.display !== 'none' && Number(style.opacity) > 0,
        withinWindow: r.left >= 0 && r.top >= 0
            && r.right <= window.innerWidth + 0.5 && r.bottom <= window.innerHeight + 0.5,
        viewport: { w: window.innerWidth, h: window.innerHeight },
        items,
    };
});

/* The two load figures a row prints, in the order a person reads them, plus
   which of the two is set in the heavier type. Only the VISIBLE row counts —
   the card list and the table are both in the DOM, and a hidden copy of the
   other layout must not answer for the one on screen. */
const loadFigures = (page, reference) => page.evaluate((ref) => {
    const visible = el => el.offsetParent !== null || el.getClientRects().length > 0;
    /* The card list and the table are both in the DOM — CSS picks one — so only
       the visible row may answer. */
    const lead = [...document.querySelectorAll('[data-load-first]')]
        .filter(visible)
        .find(el => (el.closest('li.batch-card, tr')?.textContent || '').includes(ref));
    if (!lead) return { found: false };
    const container = lead.closest('li.batch-card, tr');
    const trail = container.querySelector('[data-load-second]');
    const weightOf = el => el ? (Number(getComputedStyle(el).fontWeight) || 400) : 0;
    return {
        found: true,
        first: lead.textContent.trim(),
        second: trail ? trail.textContent.trim() : '',
        firstWeight: weightOf(lead),
        secondWeight: weightOf(trail),
    };
}, reference);

for (const device of [
    { name: 'phone 390×844', width: 390, height: 844, isMobile: true, hasTouch: true, scale: 2, tap: true },
    { name: 'desktop 1280×800', width: 1280, height: 800, isMobile: false, hasTouch: false, scale: 1, tap: false },
]) {
    console.log(`\n── ${device.name}`);
    const page = await browser.newPage();
    await page.setViewport({ width: device.width, height: device.height, isMobile: device.isMobile, hasTouch: device.hasTouch, deviceScaleFactor: device.scale });
    page.on('pageerror', e => console.log(`    page error: ${e.message}`));
    await page.goto(origin, { waitUntil: 'load' });
    await page.waitForFunction(() => typeof window.__render === 'function');
    await page.evaluate((relative) => window.__render(relative), PAGE);
    await page.waitForSelector('.row-menu-wrap button', { timeout: 5000 });

    /* Only the VISIBLE triggers: the phone card list and the desktop table are
       both in the DOM at all times (CSS decides which shows), so a naive
       selector clicks the hidden one and reports the menu as broken. */
    const visibleTriggers = () => page.evaluate(() => {
        window.__menuButtons = [...document.querySelectorAll('.row-menu-wrap button')]
            .filter(b => b.offsetParent !== null || b.getClientRects().length > 0);
        return window.__menuButtons.length;
    });
    const press = async (index) => {
        /* The menu closes on scroll — deliberately, or a fixed menu would float
           away from its row. So the harness scrolls the row into view and lets
           the scroll SETTLE before the tap, the way a person's thumb arrives
           after they have finished scrolling. */
        await page.evaluate((i) => window.__menuButtons[i].scrollIntoView({ block: 'center' }), index);
        await new Promise(r => setTimeout(r, 250));
        await page.evaluate((i) => {
            const button = window.__menuButtons[i];
            button.dispatchEvent(new PointerEvent('pointerdown', { bubbles: true }));
            button.click();
        }, index);
    };
    const dismiss = async () => {
        await page.keyboard.press('Escape');
        await new Promise(r => setTimeout(r, 150));
    };

    const triggerCount = await visibleTriggers();
    check('the page shows a row to act on', triggerCount > 0, `${triggerCount} visible row(s)`);

    /* Tap/click the "…" the way a person does. */
    await press(0);
    await new Promise(r => setTimeout(r, 200));

    const opened = await measure(page);
    console.log(`    menu: ${opened.present ? `${opened.width}×${opened.height} at (${opened.left},${opened.top}) → (${opened.right},${opened.bottom})`
        + ` in a ${opened.viewport.w}×${opened.viewport.h} window` : 'did not open'}`);
    if (opened.present) console.log(`    items: ${opened.items.join(' · ')}`);

    check('the menu opens when the "…" is tapped', opened.present);
    check('it is rendered, not invisible', opened.present && opened.visible);
    check('it is entirely inside the window', opened.present && opened.withinWindow,
        opened.present ? `${opened.right}×${opened.bottom} vs ${opened.viewport.w}×${opened.viewport.h}` : '');
    check('it is big enough to use', opened.present && opened.width >= 160 && opened.height >= 80,
        opened.present ? `${opened.width}×${opened.height}` : '');
    check('it carries the batch actions', opened.present && opened.items.some(i => /audit/i.test(i)) && opened.items.some(i => /manifest/i.test(i)),
        opened.present ? `${opened.items.length} items` : '');

    /* Every row's menu must land on screen — including the last row of a long
       page, where there is no room below and it has to open upwards. */
    await dismiss();
    let offScreen = 0;
    let openedCount = 0;
    for (let index = 0; index < triggerCount; index += 1) {
        await press(index);
        await new Promise(r => setTimeout(r, 160));
        const seen = await measure(page);
        if (!seen.present) { offScreen++; }
        else { openedCount++; if (!seen.withinWindow) offScreen++; }
        await dismiss();
    }
    check(`every row's menu lands on screen (${triggerCount} row(s))`,
        offScreen === 0 && openedCount === triggerCount,
        offScreen ? `${offScreen} of ${triggerCount} off-screen or unopened` : '');

    /* The bottom row, with the page scrolled to it: the case where a menu that
       only ever opens downwards goes off the bottom of the screen. */
    await page.evaluate(() => window.scrollTo(0, document.body.scrollHeight));
    await new Promise(r => setTimeout(r, 200));
    await visibleTriggers();
    if (triggerCount > 0) {
        await press(triggerCount - 1);
        await new Promise(r => setTimeout(r, 200));
        const bottom = await measure(page);
        console.log(`    last row (page scrolled to the bottom): ${bottom.present ? `at (${bottom.left},${bottom.top}) → (${bottom.right},${bottom.bottom})` : 'did not open'}`);
        check('the bottom row\'s menu is still on screen', bottom.present && bottom.withinWindow);
    }

    /* Closing behaviour. */
    await dismiss();
    check('Escape closes it', (await measure(page)).present === false);

    await visibleTriggers();
    await press(0);
    await new Promise(r => setTimeout(r, 180));
    const openAgain = (await measure(page)).present;
    await page.evaluate(() => document.body.click());
    await new Promise(r => setTimeout(r, 150));
    const closed = (await measure(page)).present === false;
    check('a click outside closes it', openAgain && closed, openAgain ? '' : 'it did not reopen for the test');

    /* ── Which figure leads: CBM for sea, weight for air ───────────────── */

    /* The two figures are read off the row exactly as the documents print them. */

    for (const row of [
        { reference: 'SH-0007', method: 'sea', leads: 'volume (CBM)', first: /^1\.860 CBM$/, second: /^214\.40 kg$/ },
        { reference: 'SH-0008', method: 'air', leads: 'weight (kg)', first: /^88\.50 kg$/, second: /^0\.420 CBM$/ },
    ]) {
        const figures = await loadFigures(page, row.reference);
        check(`the ${row.method} row (${row.reference}) prints both figures`,
            figures.found && !!figures.second,
            figures.found ? `${figures.first} · then ${figures.second}` : 'row not found');
        /* The figures read exactly as the paperwork prints them (3 decimals of
           CBM, 2 of weight), so card and manifest cannot look like different
           numbers for one cargo. */
        check(`the ${row.method} row leads with ${row.leads}, to the paper's precision`,
            figures.found && row.first.test(figures.first) && row.second.test(figures.second),
            figures.found ? `${figures.first} first, ${figures.second} second` : '');
        check(`the leading figure is the one set in the heavier type`,
            figures.found && figures.firstWeight >= 600 && figures.firstWeight > figures.secondWeight,
            figures.found ? `${figures.firstWeight} vs ${figures.secondWeight}` : '');
    }

    await page.close();
}

await browser.close();
server.close();
console.log(`\n${failed === 0 ? '✓ the row menu opens where the thumb is, on both widths' : `✗ ${failed} check(s) failed`}\n`);
process.exit(failed === 0 ? 0 : 1);
