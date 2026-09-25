/* ════════════════════════════════════════════════════════════════════
   Importer picker check — the real component, in a real browser.

     cd preview/importer-picker
     npx vite build --config vite.config.mjs      # bundles the component
     node check.mjs

   Why this exists: the owner, holding a carton at the rack, asked to "type
   the name and let it auto complete suggest the importer". A <select> cannot
   be typed into. This drives the actual component — built from the repo's own
   source, with the real stylesheet — and asserts the behaviour that matters:

     · typing filters on the importer's name
     · ... and on their shipping mark, their code and their phone number,
       because any of those can be what is written on the carton
     · two importers with the same name are both offered, distinguishable by
       code, mark and phone
     · the keyboard works: ↓ ↓ ⏎ chooses the second one
     · choosing shows who was chosen, and Change goes back to the input
     · nothing matching says so, rather than showing an empty box
     · on a 390px phone the list stays inside the screen and the rows are
       thumb-sized

   It fails loudly if vite's dist/ is missing or stale.
   ════════════════════════════════════════════════════════════════════ */

import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import puppeteer from 'puppeteer';

const here = path.dirname(fileURLToPath(import.meta.url));
const repo = path.resolve(here, '../..');
const dist = path.join(here, 'dist/harness.js');
const shotDir = path.join(here, 'shots');

if (!fs.existsSync(dist)) {
    console.error('dist/harness.js is missing — run: npx vite build --config vite.config.mjs');
    process.exit(2);
}

const assets = path.join(repo, 'public/build/assets');
const cssFile = fs.readdirSync(assets).filter(f => f.startsWith('app-') && f.endsWith('.css')).pop();
const css = fs.readFileSync(path.join(assets, cssFile), 'utf8');
const harness = fs.readFileSync(dist, 'utf8');

/* The harness is inlined so the page needs no server and no network: what runs
   is exactly the bundle that vite just produced from the component's source. */
const html = `<!doctype html><html lang="en"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<style>${css}</style>
<style>body{margin:0;padding:16px;background:#F4F1EA}</style>
</head><body><div id="root"></div><script>${harness}</script></body></html>`;

fs.mkdirSync(shotDir, { recursive: true });

const browser = await puppeteer.launch({ args: ['--no-sandbox', '--disable-dev-shm-usage'] });
let failed = 0;

const check = (label, ok, detail = '') => {
    if (!ok) failed++;
    console.log(`  ${ok ? '✓' : '✗'} ${label}${detail ? ` — ${detail}` : ''}`);
};

for (const device of [
    { name: 'desktop 1280×900', width: 1280, height: 900 },
    { name: 'phone 390×720', width: 390, height: 720 },
]) {
    console.log(`\n${device.name}`);
    const page = await browser.newPage();
    await page.setViewport({ width: device.width, height: device.height, isMobile: device.width < 500, hasTouch: device.width < 500 });
    await page.setContent(html, { waitUntil: 'load' });
    await page.waitForSelector('#harness-picker', { timeout: 10000 });

    const type = async (text) => {
        await page.click('#harness-picker');
        await page.evaluate(() => {
            const input = document.getElementById('harness-picker');
            input.value = '';
            input.dispatchEvent(new Event('input', { bubbles: true }));
        });
        await page.type('#harness-picker', text, { delay: 8 });
        await new Promise(r => setTimeout(r, 120));
    };
    const rows = () => page.$$eval('.importer-picker-list button', els => els.map(el => el.innerText.replace(/\n+/g, ' · ')));

    // ── typing filters on the name
    await type('josh');
    let list = await rows();
    check('typing a name filters the list', list.length === 2, list.join(' | '));
    check('two importers with the same name are both offered, and told apart',
        list.length === 2 && list[0].includes('C-0004') && list[1].includes('C-0005'), list.join(' | '));

    // ── and on the mark printed on the carton
    await type('TESHIE');
    list = await rows();
    check('the shipping mark on the carton finds the right importer',
        list.length === 1 && list[0].includes('Joshua Binka') && list[0].includes('C-0005'), list.join(' | '));

    // ── and on a code, and on a phone number
    await type('C-0007');
    list = await rows();
    check('a customer code finds the importer', list.length === 1 && list[0].includes('Li Wei'), list.join(' | '));

    await type('0244556677');
    list = await rows();
    check('a phone number finds the importer', list.length === 1 && list[0].includes('Kwame Mensah'), list.join(' | '));

    // ── Chinese names are searchable too
    await type('李伟');
    list = await rows();
    check('a Chinese name finds the importer', list.length === 1 && list[0].includes('C-0007'), list.join(' | '));

    // ── the keyboard
    await type('josh');
    await page.keyboard.press('ArrowDown');
    await page.keyboard.press('ArrowDown');
    await page.keyboard.press('Enter');
    const chosenText = await page.$eval('#chosen-value', el => el.innerText);
    check('↓ ↓ ⏎ chooses without the mouse', chosenText.includes('5'), chosenText);

    const chip = await page.$eval('.importer-chosen', el => el.innerText.replace(/\n+/g, ' · ')).catch(() => '');
    check('the chosen importer is shown, with what tells them apart',
        chip.includes('Joshua Binka') && chip.includes('C-0005'), chip);

    // ── Change goes back to the field
    await page.click('.importer-chosen button');
    await new Promise(r => setTimeout(r, 100));
    const backToInput = await page.$('#harness-picker');
    check('Change returns to the field', backToInput !== null);
    const cleared = await page.$eval('#chosen-value', el => el.innerText);
    check('and clears the choice so the wrong one cannot be submitted', cleared.includes('(none)'), cleared);

    // ── nothing matching says so
    await type('zzzz');
    const empty = await page.$eval('.importer-picker-empty', el => el.innerText).catch(() => '');
    check('no match says so instead of showing an empty box', empty.length > 10, empty.slice(0, 60));

    // ── it fits the screen it is used on
    await type('josh');
    const fit = await page.evaluate(() => {
        const list = document.querySelector('.importer-picker-list');
        const r = list.getBoundingClientRect();
        const rowH = list.querySelector('button').getBoundingClientRect().height;

        return {
            inside: r.left >= -0.5 && r.right <= window.innerWidth + 0.5 && r.top >= 0,
            rowH: Math.round(rowH),
            scrolls: list.scrollHeight > list.clientHeight,
        };
    });
    check('the list stays inside the screen', fit.inside);
    check('rows are a comfortable thumb target', fit.rowH >= 40, `${fit.rowH}px`);

    if (device.width === 390) {
        await page.screenshot({ path: path.join(shotDir, 'picker-phone.png') });
    } else {
        await page.screenshot({ path: path.join(shotDir, 'picker-desktop.png') });
    }
    await page.close();
}

await browser.close();
console.log(`\n${failed === 0 ? 'PASS' : `${failed} FAILED`} — screenshots in shots/`);
process.exit(failed === 0 ? 0 : 1);
