/* ════════════════════════════════════════════════════════════════════
   Does the consolidation screen hold up on a phone?

     cd preview/consolidation-phone
     npx vite build --config vite.config.mjs
     node check.mjs

   The owner sent a screenshot of this screen with four action buttons whose
   labels had run over each other, and set the rule that every change from now
   on has to look right on a phone first. So this measures the real page:
   overlap, sideways scroll, tap-target size, and whether the progress strip
   that answers "how do we advance its state" is actually legible.
   ════════════════════════════════════════════════════════════════════ */

import fs from 'node:fs';
import http from 'node:http';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import puppeteer from 'puppeteer';

const here = path.dirname(fileURLToPath(import.meta.url));
const repo = path.resolve(here, '../..');
const dist = path.join(here, 'dist/harness.js');
const shots = path.join(here, 'shots');

if (!fs.existsSync(dist)) {
    console.error('dist/harness.js is missing — run: npx vite build --config vite.config.mjs');
    process.exit(2);
}

const assets = path.join(repo, 'public/build/assets');
const cssFile = fs.readdirSync(assets).filter(f => f.startsWith('app-') && f.endsWith('.css')).pop();
const css = fs.readFileSync(path.join(assets, cssFile), 'utf8');
const harness = fs.readFileSync(dist, 'utf8');

const html = `<!doctype html><html lang="en"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<style>${css}</style>
</head><body><div id="root"></div><script>${harness}</script></body></html>`;

fs.mkdirSync(shots, { recursive: true });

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

let failed = 0;
const check = (label, ok, detail = '') => {
    if (!ok) failed++;
    console.log(`  ${ok ? '✓' : '✗'} ${label}${detail ? ` — ${detail}` : ''}`);
};

const VIEWPORT = { width: 390, height: 844 };
await page.setViewport({ ...VIEWPORT, isMobile: true, hasTouch: true, deviceScaleFactor: 2 });
await page.goto(origin, { waitUntil: 'load' });

try {
    await page.waitForSelector('.page-actions .btn', { timeout: 10000 });
} catch {
    console.error('\nnothing rendered. The page reported:');
    for (const message of pageErrors.length ? pageErrors : ['(no error)']) console.error(`  ✗ ${message}`);
    await browser.close();
    server.close();
    process.exit(1);
}

check('the page renders without a runtime error', pageErrors.length === 0, pageErrors[0] || '');

/* The failure the owner photographed: labels wider than the buttons, spilling
   across their neighbours. Two measurable halves — buttons must not overlap
   each other, and no button's text may be wider than the button. */
/** Measure whatever is on screen right now — the page has two states and both
    are checked, because they carry different action rows. */
const actions = await page.evaluate(() => {
    const buttons = [...document.querySelectorAll('.page-actions > *')];
    return buttons.map(element => {
        const box = element.getBoundingClientRect();
        return {
            label: (element.innerText || '').trim().replace(/\s+/g, ' ').slice(0, 28),
            x: Math.round(box.x), y: Math.round(box.y),
            width: Math.round(box.width), height: Math.round(box.height),
            right: Math.round(box.right), bottom: Math.round(box.bottom),
            textOverflows: element.scrollWidth > element.clientWidth + 1,
            clipped: element.scrollHeight > element.clientHeight + 1,
        };
    });
});

console.log(`\nphone ${VIEWPORT.width}×${VIEWPORT.height} — ${actions.length} action button(s)`);
for (const button of actions) {
    console.log(`  · ${button.label.padEnd(30)} ${String(button.width).padStart(4)}×${button.height} at y=${button.y}`);
}

const overlapsIn = (buttons) => {
    const found = [];
    for (let i = 0; i < buttons.length; i++) {
        for (let j = i + 1; j < buttons.length; j++) {
            const a = buttons[i], b = buttons[j];
            const disjoint = a.right <= b.x + 1 || b.right <= a.x + 1 || a.bottom <= b.y + 1 || b.bottom <= a.y + 1;
            if (!disjoint) found.push(`${a.label} ∩ ${b.label}`);
        }
    }
    return found;
};

const overlaps = overlapsIn(actions);
check('no two action buttons overlap', overlaps.length === 0, overlaps.join('; '));
check('no action label is wider than its button', actions.every(b => !b.textOverflows),
    (actions.find(b => b.textOverflows) || {}).label || '');
check('no action label is clipped inside its button', actions.every(b => !b.clipped),
    (actions.find(b => b.clipped) || {}).label || '');
check('every action is a thumb-sized target', actions.every(b => b.height >= 40),
    `${Math.min(...actions.map(b => b.height))}px tall`);

/* The draft state is the one with the most buttons — and the one that was
   photographed overlapping. It gets the same treatment. */
await page.evaluate(() => window.__render('draft'));
await new Promise(r => setTimeout(r, 250));
const draftActions = await page.evaluate(() => [...document.querySelectorAll('.page-actions > *')].map(element => {
    const box = element.getBoundingClientRect();
    return {
        label: (element.innerText || '').trim().replace(/\s+/g, ' ').slice(0, 28),
        x: Math.round(box.x), y: Math.round(box.y), right: Math.round(box.right), bottom: Math.round(box.bottom),
        width: Math.round(box.width), height: Math.round(box.height),
        textOverflows: element.scrollWidth > element.clientWidth + 1,
        clipped: element.scrollHeight > element.clientHeight + 1,
    };
}));
console.log(`\ndraft state — ${draftActions.length} action button(s)`);
for (const button of draftActions) console.log(`  · ${button.label.padEnd(30)} ${String(button.width).padStart(4)}×${button.height} at y=${button.y}`);
check('the draft row fits without overlapping', overlapsIn(draftActions).length === 0, overlapsIn(draftActions).join('; '));
check('no draft label is wider than its button', draftActions.every(b => !b.textOverflows),
    (draftActions.find(b => b.textOverflows) || {}).label || '');
check('no draft label is clipped inside its button', draftActions.every(b => !b.clipped),
    (draftActions.find(b => b.clipped) || {}).label || '');
check('the draft page does not scroll sideways either',
    await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth) <= 1);
await page.screenshot({ path: path.join(shots, 'consolidation-phone-draft.png'), fullPage: true });
await page.evaluate(() => window.__render('confirmed'));
await new Promise(r => setTimeout(r, 200));

/* Sideways scroll is how a phone signals "this layout was not designed for
   you". Nothing in this app may produce it. */
const overflow = await page.evaluate(() => ({
    document: document.documentElement.scrollWidth - document.documentElement.clientWidth,
    widest: [...document.querySelectorAll('body *')]
        .map(el => ({ tag: el.tagName + '.' + String(el.className).split(' ')[0], right: Math.round(el.getBoundingClientRect().right) }))
        .filter(entry => entry.right > window.innerWidth + 1)
        .slice(0, 5),
}));
check('the page does not scroll sideways', overflow.document <= 1, `${overflow.document}px wider than the screen`);
if (overflow.widest.length) console.log('    widest offenders:', overflow.widest.map(o => `${o.tag}@${o.right}`).join(', '));

/* The progress strip is the answer to "how do we advance its state" — it has to
   be on the first screen, and its next step has to be the one named. */
const progress = await page.evaluate(() => {
    const strip = document.querySelector('.consolidation-progress');
    if (!strip) return null;
    const box = strip.getBoundingClientRect();
    return {
        nextStep: strip.querySelector('.consolidation-progress-head strong')?.innerText || '',
        hint: strip.querySelector('.consolidation-progress-head p')?.innerText || '',
        cargo: strip.querySelector('.consolidation-cargo-stage')?.innerText || '',
        steps: [...strip.querySelectorAll('.consolidation-steps li')].map(li => li.innerText.trim()),
        current: [...strip.querySelectorAll('.consolidation-steps li.current')].map(li => li.innerText.trim()),
        top: Math.round(box.top),
        visible: box.bottom <= window.innerHeight,
    };
});

check('the progress strip renders', progress !== null);
check('it names the next step', !!progress?.nextStep && progress.nextStep !== 'Settled', progress?.nextStep);
check('the four steps are listed', progress?.steps.length === 4, (progress?.steps || []).join(' → '));
check('exactly one step is marked current', progress?.current.length === 1, (progress?.current || []).join(', '));
check('the carton rollup shows the group\'s stage', /3 of 3/.test(progress?.cargo || ''), progress?.cargo);
check('it is on the first screen', progress?.visible === true, `bottom at ${progress ? Math.round(progress.top) : '?'}px`);

/* Money: this screen must never label a cedi bill as dollars. */
const money = await page.evaluate(() => {
    const text = document.body.innerText;
    const usd = [...text.matchAll(/USD\s*[\d,]+\.\d{2}/g)].map(m => m[0]);
    const ghs = [...text.matchAll(/(?:GHS|GH₵)\s*[\d,]+\.\d{2}/g)].map(m => m[0]);
    return { usd, ghs };
});
check('the amount owed is shown in cedis', money.ghs.length > 0, money.ghs.slice(0, 3).join(', '));
check('no dollar figure is presented as an amount owed', money.usd.length === 0, money.usd.join(', '));

await page.screenshot({ path: path.join(shots, 'consolidation-phone.png'), fullPage: false });
await page.screenshot({ path: path.join(shots, 'consolidation-phone-full.png'), fullPage: true });

await browser.close();
server.close();
console.log(`\n${failed === 0 ? 'PASS' : `${failed} FAILED`} — screenshots: shots/consolidation-phone*.png`);
process.exit(failed === 0 ? 0 : 1);
