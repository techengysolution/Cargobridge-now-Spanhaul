/* ════════════════════════════════════════════════════════════════════
   Every screen, at phone width, measured.

     cd preview/mobile-audit
     npx vite build --config vite.config.mjs
     node check.mjs                 # audit; exits non-zero on a layout defect
     node check.mjs --report-only   # report everything, fail on nothing
     node check.mjs --warnings-fail # also fail on tap sizes and type sizes

   It is also part of the standing battery: `node preview/check-all.mjs` builds
   and runs it with everything else, and deploy/guardrails/08 runs it before a
   commit. A phone layout that drifts sideways, clips a field, overlaps two
   controls or buries one under the bottom bar fails the build.

   The owner: "the app is supposed to be best look and experience on mobile …
   you may audit every aspect of the app to see when something is not looking
   good and feel and appearance or experience on mobile."

   So this renders every page component that exists, at 390x844, with the real
   stylesheet, and measures the things a person feels rather than sees:

     · sideways scroll   — the page drifts left/right under the thumb
     · off-screen        — content past the right edge, unreachable
     · small targets     — anything tappable under 44px (Apple/Google's floor)
     · tiny type         — body text under 12px, which nobody over 40 reads
     · overlap           — controls sitting on top of each other
     · wide tables       — data tables forcing the page sideways

   Pages with a fixture render with real data; the rest render empty, which is
   still a screen people see. Pages that throw are reported as NOT AUDITED
   rather than quietly counted as passing — a coverage lie is worse than a gap.
   ════════════════════════════════════════════════════════════════════ */

import fs from 'node:fs';
import http from 'node:http';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import puppeteer from 'puppeteer';

const here = path.dirname(fileURLToPath(import.meta.url));
const repo = path.resolve(here, '../..');
const dist = path.join(here, 'dist/harness.js');
const reportOnly = process.argv.includes('--report-only');
const warningsFail = process.argv.includes('--warnings-fail');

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
await page.waitForFunction('window.__pages && window.__pages.length > 0', { timeout: 20000 });

const pages = await page.evaluate(() => window.__pages);

/* ── the measurement, run in the page ─────────────────────────────────── */
const measure = () => page.evaluate(() => {
    const viewportWidth = window.innerWidth;
    const describe = (element) => {
        const name = element.tagName.toLowerCase();
        /* An SVG's className is an SVGAnimatedString, not a string — reading it
           straight gives every icon the name "[object SVGAnimatedString]". */
        const raw = typeof element.className === 'string' ? element.className : (element.getAttribute('class') || '');
        const cls = raw.split(' ').filter(Boolean).slice(0, 2).join('.');
        const text = (element.textContent || '').trim().replace(/\s+/g, ' ').slice(0, 40);
        return `${name}${cls ? '.' + cls : ''}${text ? ` "${text}"` : ''}`;
    };

    const all = [...document.querySelectorAll('body *')];
    const visible = all.filter((element) => {
        const box = element.getBoundingClientRect();
        if (box.width === 0 && box.height === 0) return false;
        const style = getComputedStyle(element);
        return style.visibility !== 'hidden' && style.display !== 'none' && Number(style.opacity) > 0.05;
    });

    /* Decoration that is deliberately allowed to bleed past the edge — the
       hero's route arc, for one — is hidden from the audit: it is aria-hidden,
       carries no text, and cannot be tapped or read. Anything a person can
       read or hit is still measured. */
    const isDecoration = (element) => {
        if (element.getAttribute('aria-hidden') !== 'true') return false;
        if (getComputedStyle(element).pointerEvents !== 'none') return false;
        return (element.textContent || '').trim().length === 0;
    };

    const offScreen = visible
        .filter((element) => {
            const box = element.getBoundingClientRect();
            return box.right > viewportWidth + 1 && box.width > 0;
        })
        .filter((element) => !isDecoration(element))
        .filter((element) => {
            // A horizontally scrollable strip is a deliberate design choice, not
            // a defect — a filter row that scrolls is fine on a phone. What is
            // not fine is content pushed off the page itself.
            let parent = element.parentElement;
            while (parent && parent !== document.body) {
                const style = getComputedStyle(parent);
                if (['auto', 'scroll'].includes(style.overflowX)) return false;
                parent = parent.parentElement;
            }
            return true;
        })
        .map(describe)
        .slice(0, 4);

    const interactive = visible.filter((element) =>
        ['BUTTON', 'A', 'SELECT', 'INPUT', 'TEXTAREA'].includes(element.tagName)
        || element.getAttribute('role') === 'button');

    /* A link inside a sentence is exempt by WCAG 2.5.8 — you cannot give it a
       44px box without destroying the paragraph. A skip link is a keyboard
       affordance parked off-screen until focused, and it is 44px when focused.
       Everything else earns its size. Under 24px in either direction is a
       miss; 24–43 is a warning worth working through. */
    const isInlineText = (element) => {
        const style = getComputedStyle(element);
        if (style.display !== 'inline') return false;
        const inText = element.closest('p, li, small, dd, figcaption, label, .cb-fine-print, .cb-consent');
        return Boolean(inText);
    };
    const isSkipLink = (element) => element.classList.contains('cb-skip-link');

    /* A checkbox or radio is never the target on its own — it is clicked
       through its label, or through the row it sits in — so its own 16px box
       is not a thumb problem. Sizing it up would knock every table row and
       every form line out of alignment for no gain. */
    const isChoiceBox = (element) => ['checkbox', 'radio'].includes(element.type);

    const sizedTargets = interactive
        .filter((element) => !isInlineText(element) && !isSkipLink(element) && !isChoiceBox(element))
        .map((element) => ({ element, box: element.getBoundingClientRect() }))
        .filter(({ box }) => box.width > 0 && box.height > 0);

    /* WCAG 2.5.8's second exception: a small target is fine when the same
       action is also reachable through a bigger one on the same screen. On the
       customer's package list the tracking number is a 20px text link, and the
       arrow beside it goes to the very same page at full size. Enlarging the
       number itself would cost 24px on every row — and the owner's standing
       complaint about that list is that the rows are too big, not too small. */
    const targetsByLink = new Map();
    for (const { element, box } of sizedTargets) {
        const href = element.getAttribute('href');
        if (!href) continue;
        const list = targetsByLink.get(href) || [];
        list.push({ width: box.width, height: box.height });
        targetsByLink.set(href, list);
    }
    /* Any one of them, not the biggest: a 143×20 text link has more area than
       a 44×44 button, and area is not the question — whether a target for the
       same action clears 24×24 is. (Written the other way round first, the
       wide link beat the square button and nothing was exempted.) */
    const hasBiggerTwin = (element) => {
        const href = element.getAttribute('href');
        if (!href) return false;
        return (targetsByLink.get(href) || []).some(t => t.width >= 24 && t.height >= 24);
    };

    const smallTargets = sizedTargets
        .filter(({ element }) => !hasBiggerTwin(element))
        .filter(({ box }) => box.height < 44 || box.width < 44)
        .map(({ element, box }) => `${describe(element)} (${Math.round(box.width)}×${Math.round(box.height)})`)
        .slice(0, 5);

    const unusableTargets = sizedTargets
        .filter(({ element }) => !hasBiggerTwin(element))
        .filter(({ box }) => box.height < 24 || box.width < 24)
        .map(({ element, box }) => `${describe(element)} (${Math.round(box.width)}×${Math.round(box.height)})`)
        .slice(0, 5);

    /* Deduplicated: five rows carrying the same 11.5px line is one finding,
       not five, and a report that repeats itself hides the rest. */
    const tinyType = [];
    const tinySeen = new Set();
    for (const element of visible) {
        if (!/^(P|SPAN|SMALL|LI|TD|DT|DD|LABEL|STRONG|EM|DIV)$/.test(element.tagName)) continue;
        /* Any real word counts. The first version of this asked for more than
            twelve characters and so walked straight past "Cargo cutoff" at
           10.5px — a label a person reads is a label a person reads. */
        const own = [...element.childNodes].some(node => node.nodeType === 3 && node.textContent.trim().length > 3);
        if (!own) continue;
        const size = parseFloat(getComputedStyle(element).fontSize);
        if (size >= 12) continue;
        const key = `${element.tagName}.${element.getAttribute('class') || ''}@${size}`;
        if (tinySeen.has(key)) continue;
        tinySeen.add(key);
        tinyType.push(`${describe(element)} at ${size}px`);
        if (tinyType.length >= 6) break;
    }

    /* Controls that collide. Two overlaps are legitimate and must not be
       reported, or the audit becomes noise nobody reads:
         · an overlay inside its own field — a password "eye" button positioned
           on the input it belongs to;
         · content passing under the fixed bottom bar while the page scrolls,
           which is what a fixed bar is for.
       What is left is a real collision: siblings sharing space in normal flow. */
    const isAncestor = (a, b) => a.contains(b) || b.contains(a);
    const isOverlay = (element) => {
        const style = getComputedStyle(element);
        return style.position === 'absolute' || style.position === 'fixed';
    };
    /* Fixed AND sticky: a header that stays put while content scrolls under it
       is chrome, and an overlap between a chrome control and passing content is
       not a collision — it is what sticky chrome does. */
    const inFixedChrome = (element) => {
        let node = element;
        while (node && node !== document.body) {
            const style = getComputedStyle(node);
            if (style.position === 'fixed' || style.position === 'sticky') return true;
            node = node.parentElement;
        }
        return false;
    };

    const overlaps = [];
    for (let i = 0; i < interactive.length; i++) {
        for (let j = i + 1; j < interactive.length; j++) {
            const one = interactive[i];
            const two = interactive[j];
            if (isAncestor(one, two)) continue;
            if (isOverlay(one) || isOverlay(two)) continue;
            if (inFixedChrome(one) || inFixedChrome(two)) continue;
            // Two controls inside the same chrome (a header's own row) are laid
            // out by that chrome; they are not the page's problem.
            if (one.closest('header, nav, [class*="bottom"], [class*="topbar"]')
                && one.closest('header, nav, [class*="bottom"], [class*="topbar"]')
                    === two.closest('header, nav, [class*="bottom"], [class*="topbar"]')) continue;

            /* Fragments, not bounding boxes: a link that wraps onto a second
               line has a union box covering both lines, which "overlaps" a
               neighbouring link on the first line even though nothing touches.
               Comparing each line fragment is what the eye actually sees. */
            const fragmentsA = [...one.getClientRects()];
            const fragmentsB = [...two.getClientRects()];
            const hit = fragmentsA.some((a) => fragmentsB.some((b) =>
                !(a.right <= b.left + 1 || b.right <= a.left + 1 || a.bottom <= b.top + 1 || b.bottom <= a.top + 1)));
            if (hit) {
                overlaps.push(`${describe(one)} ∩ ${describe(two)}`);
                if (overlaps.length >= 3) break;
            }
        }
        if (overlaps.length >= 3) break;
    }

    /* Separately: after scrolling to the end, is anything still trapped under
       the fixed bottom bar? That is the version of "under the bar" that is a
       defect — a control the thumb can never reach. The measure() call runs at
       the page bottom (the loop scrolls first), so `trapped` is about what is
       left rather than what is passing by. */
    const trapped = [];
    const fixedBars = [...document.querySelectorAll('body *')]
        .filter((element) => getComputedStyle(element).position === 'fixed')
        .map((element) => element.getBoundingClientRect())
        .filter((box) => box.height > 20 && box.width > 100 && box.top > window.innerHeight * 0.5);

    if (fixedBars.length && document.documentElement.scrollHeight > window.innerHeight + 40) {
        for (const element of interactive) {
            const box = element.getBoundingClientRect();
            if (box.width === 0 || box.height === 0) continue;
            // The bottom bar's own buttons are not trapped by it — they ARE it.
            if (inFixedChrome(element)) continue;
            for (const bar of fixedBars) {
                const intersects = !(box.right <= bar.left || box.left >= bar.right || box.bottom <= bar.top + 2 || box.top >= bar.bottom - 2);
                if (intersects) {
                    trapped.push(`${describe(element)} sits under the bottom bar`);
                    break;
                }
            }
            if (trapped.length >= 3) break;
        }
    }

    const wideTables = [...document.querySelectorAll('table')]
        .filter((table) => table.getBoundingClientRect().width > viewportWidth + 1)
        .filter((table) => {
            let parent = table.parentElement;
            while (parent) {
                if (['auto', 'scroll'].includes(getComputedStyle(parent).overflowX)) return false;
                parent = parent.parentElement;
            }
            return true;
        })
        .map(table => `${describe(table)} at ${Math.round(table.getBoundingClientRect().width)}px`);

    /* A field taller than the box that clips it: the taller touch floor is
       only an improvement if the field still fits where it lives. */
    const clippedControls = [];
    for (const element of document.querySelectorAll('input, select, textarea')) {
        const box = element.getBoundingClientRect();
        if (box.width === 0 || box.height === 0) continue;
        let parent = element.parentElement;
        while (parent && parent !== document.body) {
            const style = getComputedStyle(parent);
            const parentBox = parent.getBoundingClientRect();
            const hides = ['hidden', 'clip'].includes(style.overflowY);
            /* A 1–2px box is the standard way to keep a field away from humans
               without hiding it from the DOM (the contact form's honeypot is
               exactly that), so it is not a clipped field. */
            const isVisuallyHidden = parentBox.height <= 2;
            if (hides && !isVisuallyHidden && parentBox.height + 1 < box.height && parentBox.height > 0) {
                clippedControls.push(`${describe(element)} (${Math.round(box.height)}px) inside ${describe(parent)} (${Math.round(parentBox.height)}px, overflow ${style.overflowY})`);
                break;
            }
            if (style.overflowY !== 'visible') break;
            parent = parent.parentElement;
        }
        if (clippedControls.length >= 3) break;
    }

    return {
        clippedControls,
        unusableTargets,
        trapped,
        documentOverflow: Math.round(document.documentElement.scrollWidth - viewportWidth),
        offScreen,
        smallTargets,
        tinyType,
        overlaps,
        wideTables,
        characters: document.body.innerText.replace(/\s+/g, ' ').trim().length,
    };
});

const results = [];
fs.mkdirSync(path.join(here, 'shots'), { recursive: true });

for (const entry of pages) {
    const errors = [];
    const onError = (error) => errors.push(String(error.message || error).slice(0, 160));

    try {
        await page.evaluate((relative) => window.__render(relative), entry.relative);
        await new Promise(resolve => setTimeout(resolve, 120));
        // Measure at the bottom of the page: the fixed bottom bar only traps
        // something if it is still covering it after the page has been scrolled
        // as far as it goes.
        await page.evaluate(() => window.scrollTo(0, document.documentElement.scrollHeight));
        await new Promise(resolve => setTimeout(resolve, 80));
        const data = await measure();
        results.push({ ...entry, ...data, errors });
    } catch (error) {
        results.push({ ...entry, failed: String(error.message || error).split('\n')[0].slice(0, 160), errors });
        continue;
    }

    if (errors.length) {
        // A page that renders but throws is a page whose layout may be half-built.
        const last = results[results.length - 1];
        last.runtimeErrors = errors.slice(0, 2);
    }
}

/* ── the report ───────────────────────────────────────────────────────── */
const severe = (row) => (row.documentOverflow > 1 ? 40 : 0) + row.offScreen.length * 10
    + row.overlaps.length * 12 + row.wideTables.length * 8 + (row.trapped?.length || 0) * 6
    + (row.clippedControls?.length || 0) * 10 + (row.unusableTargets?.length || 0) * 8;
const scored = results
    .filter(row => !row.failed)
    .map(row => ({ ...row, score: severe(row) }))
    .sort((a, b) => b.score - a.score || a.relative.localeCompare(b.relative));

const failed = results.filter(row => row.failed);
const clean = scored.filter(row => row.score === 0 && row.smallTargets.length === 0 && row.tinyType.length === 0);

console.log(`\nmobile audit — ${results.length} pages rendered at 390×844`);
console.log(`  ${clean.length} clean · ${scored.length - clean.length} with findings · ${failed.length} not audited\n`);

console.log('PAGES WITH LAYOUT FINDINGS');
console.log('─'.repeat(78));
for (const row of scored.filter(r => r.score > 0)) {
    console.log(`\n${row.relative}${row.hasFixture ? '' : '  (no fixture — empty state)'}   [score ${row.score}]`);
    if (row.documentOverflow > 1) console.log(`   page scrolls sideways by ${row.documentOverflow}px`);
    for (const item of row.offScreen) console.log(`   off-screen: ${item}`);
    for (const item of row.overlaps) console.log(`   overlap: ${item}`);
    for (const item of row.wideTables) console.log(`   wide table: ${item}`);
    for (const item of (row.trapped || [])) console.log(`   unreachable: ${item}`);
    for (const item of (row.clippedControls || [])) console.log(`   clipped field: ${item}`);
    for (const item of (row.unusableTargets || [])) console.log(`   target under 24px: ${item}`);
}

const tapWeak = scored.filter(row => row.score === 0 && row.smallTargets.length > 0);
console.log('\n\nTAP TARGETS UNDER 44px (no other layout findings)');
console.log('─'.repeat(78));
for (const row of tapWeak.slice(0, 12)) {
    console.log(`  ${row.relative.padEnd(38)} ${row.smallTargets[0]}`);
}

const typeWeak = scored.filter(row => row.tinyType.length > 0);
console.log(`\n\nTINY TYPE — ${typeWeak.length} page(s) render body text under 12px`);
console.log('─'.repeat(78));
for (const row of typeWeak.slice(0, 10)) {
    console.log(`  ${row.relative.padEnd(38)} ${row.tinyType[0]}`);
}

if (failed.length) {
    console.log('\n\nNOT AUDITED — these threw while rendering');
    console.log('─'.repeat(78));
    for (const row of failed) console.log(`  ${row.relative.padEnd(38)} ${row.failed}`);
}

/* Screenshots of the worst offenders, for the owner's eye rather than mine. */
for (const row of scored.slice(0, 6)) {
    await page.evaluate((relative) => window.__render(relative), row.relative);
    await new Promise(resolve => setTimeout(resolve, 150));
    await page.screenshot({
        path: path.join(here, 'shots', `${row.relative.replace(/[^a-z0-9]+/gi, '-').toLowerCase()}.png`),
        fullPage: true,
    });
}

fs.writeFileSync(path.join(here, 'findings.json'), JSON.stringify(scored, null, 2));

const totals = {
    unusable: scored.filter(r => (r.unusableTargets || []).length).length,
    clipped: scored.filter(r => (r.clippedControls || []).length).length,
    trapped: scored.filter(r => (r.trapped || []).length).length,
    sideways: scored.filter(r => r.documentOverflow > 1).length,
    offScreen: scored.filter(r => r.offScreen.length).length,
    overlap: scored.filter(r => r.overlaps.length).length,
    wideTables: scored.filter(r => r.wideTables.length).length,
    smallTargets: scored.filter(r => r.smallTargets.length).length,
    tinyType: typeWeak.length,
};

console.log('\n\nSUMMARY');
console.log('─'.repeat(78));
console.log(`  pages scrolling sideways      ${totals.sideways}`);
console.log(`  pages with off-screen content ${totals.offScreen}`);
console.log(`  pages with overlapping controls ${totals.overlap}`);
console.log(`  pages with an unreachable control ${totals.trapped}`);
console.log(`  pages with an over-wide table ${totals.wideTables}`);
console.log(`  pages with small tap targets  ${totals.smallTargets}   (24–43px — warnings)`);
console.log(`  pages with unusable targets   ${totals.unusable}   (under 24px — defects)`);
console.log(`  pages with a clipped field    ${totals.clipped}`);
console.log(`  pages with sub-12px body text ${totals.tinyType}`);
console.log(`\n  full data: preview/mobile-audit/findings.json · screenshots: preview/mobile-audit/shots/`);

await browser.close();
server.close();

/* A layout defect fails the run by default — sideways drift, content off the
   edge, two controls on top of each other, a field taller than the box that
   clips it, a target under 24px, a control buried under the bottom bar. Tap
   sizes between 24 and 43px and type sizes are reported but do not fail:
   they are the working list, not a broken build. */
const blocking = totals.sideways + totals.offScreen + totals.overlap + totals.wideTables
    + totals.trapped + totals.clipped + totals.unusable;
const warningTotal = totals.smallTargets + totals.tinyType;

if (blocking === 0) {
    console.log(`\nNO BLOCKING LAYOUT FINDINGS${warningTotal ? ` — ${warningTotal} page(s) with warnings to work through` : ''}`);
} else {
    console.log(`\n${blocking} blocking layout finding(s) to fix`);
}

if (reportOnly) {
    console.log('(--report-only: exiting 0 regardless)');
    process.exit(0);
}
if (blocking > 0 || (warningsFail && warningTotal > 0)) process.exit(1);
process.exit(0);
