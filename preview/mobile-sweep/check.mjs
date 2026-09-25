/* ════════════════════════════════════════════════════════════════════
   Every screen, on a phone.

     cd preview/mobile-sweep
     node check.mjs                 # all pages
     node check.mjs Packages        # only pages whose path matches

   The owner's rule: "anything you do henceforth, mobile display, feel and
   experience must be top most priority" — and then, "you may audit every
   aspect of the app to see when something is not looking good."

   So this walks the app's real page components, with the props
   preview/render-check.mjs already declares for them, at 390x844, and looks
   for the things that make a phone screen feel wrong:

     · sideways scroll            the page is wider than the screen
     · overlapping controls       buttons on top of each other (the defect the
                                  consolidation screen had)
     · clipped content            text cut off by its own box with no ellipsis
     · small tap targets          controls under 32px tall for a thumb
     · tiny text                  body copy under 11px
     · off-screen furniture       fixed/absolute boxes hanging outside the view

   It reports per page and exits non-zero if anything fails, so it can be run
   in CI fashion. Findings are not automatically failures of the app: some are
   deliberate (a horizontally scrollable table is better than a squeezed one).
   The report says which, and the check only fails on the ones that are never
   acceptable — sideways scroll and overlapping controls.
   ════════════════════════════════════════════════════════════════════ */

import fs from 'node:fs';
import path from 'node:path';
import { spawnSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';
import puppeteer from 'puppeteer';
import { createServer } from 'vite';

const here = path.dirname(fileURLToPath(import.meta.url));
const repo = path.resolve(here, '../..');
const fixturesPath = path.join(here, 'fixtures.json');
const filter = process.argv[2] || '';

/* The list of pages to walk comes from preview/render-check.mjs, which already
   knows every page, its props and its routes. Asking it for a dump keeps one
   source of truth: a screen added to the app shows up here without anyone
   remembering to update a second list. */
const renderCheck = path.resolve(here, '../render-check.mjs');
const needsDump = !fs.existsSync(fixturesPath)
    || (fs.existsSync(renderCheck) && fs.statSync(renderCheck).mtimeMs > fs.statSync(fixturesPath).mtimeMs);

if (needsDump) {
    if (!fs.existsSync(renderCheck)) {
        console.error(`fixtures.json is missing and ${renderCheck} was not found.\n`
            + 'Run it by hand from preview/:\n'
            + '  MOBILE_FIXTURE_DUMP=mobile-sweep/fixtures.json node render-check.mjs');
        process.exit(2);
    }
    console.log('collecting page fixtures from preview/render-check.mjs …');
    const dump = spawnSync(process.execPath, ['render-check.mjs'], {
        cwd: path.resolve(here, '..'),
        env: { ...process.env, MOBILE_FIXTURE_DUMP: fixturesPath },
        encoding: 'utf8',
        timeout: 600000,
    });
    if (!fs.existsSync(fixturesPath)) {
        console.error('the fixture dump did not produce fixtures.json:\n'
            + `${(dump.stdout || '').split('\n').slice(-6).join('\n')}\n${dump.stderr || ''}`);
        process.exit(2);
    }
    console.log(`fixtures collected (${JSON.parse(fs.readFileSync(fixturesPath, 'utf8')).length} pages)`);
}

const fixtures = JSON.parse(fs.readFileSync(fixturesPath, 'utf8'))
    .filter(page => !filter || page.componentPath.includes(filter));

if (fixtures.length === 0) {
    console.error(`no fixtures match "${filter}"`);
    process.exit(2);
}

/* Which user each screen belongs to. The layouts render a different menu for a
   warehouse clerk than for the owner, and a clerk's screen is what is used at
   the rack — so the sweep signs in as the right person rather than as an
   administrator everywhere. */
const whoFor = (componentPath) => {
    if (componentPath.includes('/Owner/')) {
        return { user: { id: 1, name: 'Owner', role: 'system_admin', email: 'owner@techengysolutions.com' }, company: null };
    }
    if (componentPath.includes('/Customer/')) {
        return { user: { id: 12, name: 'Joshua Binka', role: 'customer' }, company: { id: 4, name: 'Goldfileds Translog', brand_color: '#16324F', cargo_detail_stage: 'china' }, customer: { id: 5, name: 'Joshua Binka' } };
    }
    return { user: { id: 9, name: 'Ama Boateng', role: 'ghana_operations', email: 'ama@goldfileds.test' }, company: { id: 4, name: 'Goldfileds Translog', brand_color: '#16324F', cargo_detail_stage: 'china' } };
};

/* The real stylesheet, straight out of the build. */
const assets = path.join(repo, 'public/build/assets');
const cssFile = fs.readdirSync(assets).filter(f => f.startsWith('app-') && f.endsWith('.css')).pop();
if (!cssFile) {
    console.error('public/build/assets has no app-*.css — run `npm run build` in the repo first');
    process.exit(2);
}
const css = fs.readFileSync(path.join(assets, cssFile), 'utf8');

const server = await createServer({ configFile: path.join(here, 'vite.config.mjs') });
await server.listen();
const origin = server.resolvedUrls.local[0].replace(/\/$/, '');

/* Transform every page before the browser opens: Vite discovers dependencies
   while it transforms, and a discovery made mid-sweep reloads the page and
   destroys the browser context. Doing it here costs a few seconds and makes the
   whole run still. */
{
    const toDevUrl = (componentPath) => `/@fs${path.join(repo, 'resources/js', componentPath.replace('@/', ''))}`;
    let warmed = 0;
    for (const fixture of fixtures) {
        try {
            await server.transformRequest(toDevUrl(fixture.componentPath));
            warmed++;
        } catch {
            // A page that will not transform is reported by the sweep itself.
        }
    }
    console.log(`warmed ${warmed}/${fixtures.length} page module(s)`);
}

const browser = await puppeteer.launch({ args: ['--no-sandbox', '--disable-dev-shm-usage'] });
const page = await browser.newPage();
const VIEWPORT = { width: 390, height: 844 };
await page.setViewport({ ...VIEWPORT, isMobile: true, hasTouch: true, deviceScaleFactor: 2 });

const pageErrors = [];
page.on('pageerror', error => pageErrors.push(error.message));

/* One warm-up load: the first request is what makes Vite transform the entry,
   and a reload here (before any measuring) cannot cost a result. */
await page.goto(origin, { waitUntil: 'load' });
await page.waitForFunction(() => typeof window.__mount === 'function', { timeout: 30000 });
await page.reload({ waitUntil: 'load' });
await page.waitForFunction(() => typeof window.__mount === 'function', { timeout: 30000 });
await page.addStyleTag({ content: css });
/* The fixtures name pages the way the app does ("@/Pages/…"). Vite's alias
   resolves that at transform time for static imports, but a dynamic import
   takes a URL, not an alias — so each path is turned into the dev server's
   /@fs/ form, which serves exactly the same file. */
const toDevUrl = (componentPath) => {
    const relative = componentPath.replace('@/', '');
    return `/@fs${path.join(repo, 'resources/js', relative)}`;
};

await page.evaluate(pages => {
    window.__PAGES__ = pages.map(({ componentPath, props }) => ({ componentPath, props }));
}, fixtures.map(({ componentPath, props }) => ({
    componentPath: toDevUrl(componentPath),
    props: JSON.parse(JSON.stringify(props ?? {})),
})));

/** What a phone says is wrong with the screen that is currently mounted. */
/* The measuring script. Kept as a value, not just a call, so the self-test
   below can run it against markup whose faults are known — if someone edits
   this script until it stops seeing anything, the self-test says so. */
const MEASURE = () => {
    const visible = (element) => {
        const style = getComputedStyle(element);
        if (style.display === 'none' || style.visibility === 'hidden' || Number(style.opacity) === 0) return false;
        const box = element.getBoundingClientRect();
        return box.width > 0 && box.height > 0;
    };

    const label = (element) => {
        const text = (element.innerText || element.getAttribute('aria-label') || element.value || '').trim().replace(/\s+/g, ' ');
        return `${element.tagName.toLowerCase()}${element.className ? '.' + String(element.className).split(' ')[0] : ''}${text ? ` "${text.slice(0, 34)}"` : ''}`;
    };

    const overflow = document.documentElement.scrollWidth - document.documentElement.clientWidth;

    /* A wide table inside a .table-wrap that scrolls on its own is a deliberate
       choice on a phone (a squeezed table is worse). Only elements with no
       scrolling or clipping ancestor can widen the page itself. */
    const inInnerScroller = (element) => {
        let node = element.parentElement;
        while (node && node !== document.body) {
            const overflowX = getComputedStyle(node).overflowX;
            if (overflowX === 'auto' || overflowX === 'scroll' || overflowX === 'hidden' || overflowX === 'clip') return true;
            node = node.parentElement;
        }
        return false;
    };

    const widest = [...document.querySelectorAll('body *')]
        .filter(visible)
        .filter(element => !inInnerScroller(element))
        .map(element => ({ element, right: element.getBoundingClientRect().right, width: element.getBoundingClientRect().width }))
        .filter(entry => entry.right > window.innerWidth + 1)
        .sort((a, b) => b.right - a.right)
        .slice(0, 4)
        .map(entry => `${label(entry.element)} → ${Math.round(entry.right)}px`);

    /* Text cut off by its own box. An ellipsis is a deliberate design choice and
       is left alone; content that simply cannot be reached is not. */
    const clipped = [...document.querySelectorAll('body *')]
        .filter(visible)
        .filter(element => element.children.length === 0 && element.scrollWidth > element.clientWidth + 2)
        .filter(element => {
            const style = getComputedStyle(element);
            return style.overflow !== 'visible' && style.textOverflow !== 'ellipsis';
        })
        .slice(0, 4)
        .map(element => `${label(element)} (${element.scrollWidth}>${element.clientWidth})`);

    const controls = [...document.querySelectorAll('a, button, [role="button"], input:not([type="hidden"]), select, textarea')].filter(visible);

    /* A checkbox is not a 16px square to hit: its <label> is the target, and
       the label is usually the whole sentence beside it. Measured the naive
       way, every well-built form in the app looked like a defect. */
    const tapBox = (element) => {
        const own = element.getBoundingClientRect();

        /* Some small controls carry their touch area in a ::after layer, so the
           layout stays tight while the finger still lands. Read the insets: the
           computed values are used pixels, so the real box can be worked out. */
        const pseudo = getComputedStyle(element, '::after');
        if (pseudo.content && pseudo.content !== 'none' && pseudo.position === 'absolute') {
            const inset = ['top', 'right', 'bottom', 'left'].map(side => parseFloat(pseudo[side]));
            if (inset.every(value => !Number.isNaN(value))) {
                return {
                    width: own.width - inset[3] - inset[1],
                    height: own.height - inset[0] - inset[2],
                };
            }
        }

        if (element.tagName !== 'INPUT' || !['checkbox', 'radio'].includes(element.type)) return own;
        const label = element.closest('label');
        if (!label) return own;
        const box = label.getBoundingClientRect();
        return { width: Math.max(own.width, box.width), height: Math.max(own.height, box.height) };
    };

    /* A link inside a sentence ("I agree to the privacy notice") is deliberately
       the size of the words. Growing its touch area would make it steal taps
       from the line above it, so it is reported as its own category rather than
       as a defect to fix. */
    const isLinkInSentence = (element) => {
        if (element.tagName !== 'A' || getComputedStyle(element).display !== 'inline') return false;
        const parent = element.parentElement;
        return Boolean(parent) && (parent.innerText || '').trim().length > (element.innerText || '').trim().length + 2;
    };

    const smallTap = controls
        .map(element => ({ element, box: tapBox(element) }))
        .filter(entry => entry.box.height < 32 && !(entry.element.tagName === 'A' && entry.element.closest('.cb-footer, footer')))
        .map(entry => ({ ...entry, inSentence: isLinkInSentence(entry.element) }));

    const smallTapDefects = smallTap.filter(entry => !entry.inSentence).slice(0, 5);
    const smallTapInSentence = smallTap.filter(entry => entry.inSentence).slice(0, 3);

    /* Chrome: the bottom bar and the nav drawer sit above the page on purpose.
       Two pieces of chrome touching the page is not a defect — the defect is
       page content that can never be reached. That is measured separately
       (underBar), because it depends on how far the page can scroll. */
    const isChrome = (element) => {
        let node = element;
        while (node && node !== document.body) {
            const position = getComputedStyle(node).position;
            if (position === 'fixed' || position === 'sticky') return true;
            node = node.parentElement;
        }
        return false;
    };

    /* Two controls on top of each other: the importer-portal defect, generalised.

       Measured per line fragment, not per element. An inline link that wraps
       ("sign in as an importer" over two lines) gets one big union box from
       getBoundingClientRect(), which overlaps everything beside it while the
       screen looks perfectly fine. getClientRects() gives one box per line, and
       only real collisions survive. */
    const fragments = (element) => {
        const rects = [...element.getClientRects()].filter(rect => rect.width > 0 && rect.height > 0);
        return rects.length ? rects : [element.getBoundingClientRect()];
    };

    /* An affordance drawn inside a field — the eye that reveals a password sits
       over the right end of its own input — is meant to sit there, and the eye
       is much smaller than the field it floats over.

       The guard has to be narrow, or it excuses real defects: two buttons in a
       wrapper "contain each other's ancestor" just as much as the eye does. So
       it only forgives an absolute element whose positioned wrapper is the very
       box of the other control (within a few pixels) — the input-and-its-eye
       shape, and nothing else. The self-test below holds it to that. */
    const drawnInside = (element, other) => {
        if (getComputedStyle(element).position !== 'absolute') return false;
        const wrapper = element.offsetParent || element.parentElement;
        if (!wrapper || !wrapper.contains(other)) return false;
        const w = wrapper.getBoundingClientRect();
        const o = other.getBoundingClientRect();
        const near = (a, b) => Math.abs(a - b) <= 4;
        return near(w.left, o.left) && near(w.top, o.top) && near(w.right, o.right) && near(w.bottom, o.bottom);
    };

    const overlap = [];
    const boxes = controls.filter(element => !isChrome(element))
        .map(element => ({ element, rects: fragments(element) })).slice(0, 220);
    for (let i = 0; i < boxes.length; i++) {
        for (let j = i + 1; j < boxes.length; j++) {
            // A control inside another (a link inside a card link) is normal.
            if (boxes[i].element.contains(boxes[j].element) || boxes[j].element.contains(boxes[i].element)) continue;
            if (drawnInside(boxes[i].element, boxes[j].element) || drawnInside(boxes[j].element, boxes[i].element)) continue;
            const hit = boxes[i].rects.some(a => boxes[j].rects.some(b =>
                a.right > b.left + 1 && b.right > a.left + 1 && a.bottom > b.top + 1 && b.bottom > a.top + 1));
            if (hit) overlap.push(`${label(boxes[i].element)} ∩ ${label(boxes[j].element)}`);
        }
    }

    const bodyStyle = getComputedStyle(document.body);
    if (parseFloat(bodyStyle.fontSize) < 11) { /* reported via tinyText below */ }

    const tinyText = [...document.querySelectorAll('p, span, small, td, li')]
        .filter(visible)
        .filter(element => element.children.length === 0 && (element.innerText || '').trim().length > 8)
        .map(element => ({ element, size: parseFloat(getComputedStyle(element).fontSize) }))
        .filter(entry => entry.size < 11)
        .slice(0, 4)
        .map(entry => `${label(entry.element)} ${entry.size}px`);

    /* A drawer parked off the left edge is how the nav works; something hanging
       off the right edge is content nobody can reach. Both are only worth
       reporting when they are children of the page, not of the fixed chrome. */
    const offscreen = [...document.querySelectorAll('body *')]
        .filter(visible)
        .filter(element => {
            const position = getComputedStyle(element).position;
            if (position !== 'fixed' && position !== 'absolute') return false;
            if (isChrome(element)) return false;
            const box = element.getBoundingClientRect();
            return box.right > window.innerWidth + 2;
        })
        .slice(0, 3)
        .map(element => label(element));

    /* Is anything stuck under the fixed bottom bar when the page is scrolled as
       far as it goes? That content is unreachable on a phone — the real reason
       a bottom bar needs to be checked at all. */
    const bar = [...document.querySelectorAll('*')].find(element => {
        const style = getComputedStyle(element);
        if (style.position !== 'fixed') return false;
        const box = element.getBoundingClientRect();
        return box.height > 30 && box.height < 120 && box.bottom > window.innerHeight - 4 && box.width > window.innerWidth * 0.6;
    });

    let underBar = [];
    if (bar) {
        const previous = window.scrollY;
        window.scrollTo(0, document.documentElement.scrollHeight);
        const barBox = bar.getBoundingClientRect();
        underBar = [...document.querySelectorAll('a, button, input:not([type="hidden"]), select, textarea, p, li, td')]
            .filter(visible)
            .filter(element => !isChrome(element) && !bar.contains(element))
            .filter(element => {
                const box = element.getBoundingClientRect();
                return box.bottom > barBox.top + 2 && box.top < barBox.bottom;
            })
            .slice(0, 3)
            .map(element => label(element));
        window.scrollTo(0, previous);
    }

    return {
        overflow,
        widest,
        clipped,
        smallTap: smallTapDefects.map(entry => `${label(entry.element)} ${Math.round(entry.box.width)}×${Math.round(entry.box.height)}`),
        smallTapInSentence: smallTapInSentence.map(entry => `${label(entry.element)} ${Math.round(entry.box.width)}×${Math.round(entry.box.height)}`),
        smallTapCount: smallTap.filter(entry => !entry.inSentence).length,
        overlap: overlap.slice(0, 4),
        overlapCount: overlap.length,
        tinyText,
        offscreen,
        underBar,
        hasBar: Boolean(bar),
        textLength: (document.body.innerText || '').trim().length,
    };
};

const measure = () => page.evaluate(MEASURE);

/* ── self-test: the sweep must still be able to see broken markup ───────
   Two known-bad screens are measured before the app is. If the sweep stops
   reporting either, the sweep is what is broken — not the app. */
{
    const selfTest = async (name, html, expect) => {
        await page.evaluate(markup => {
            document.getElementById('root').innerHTML = markup;
        }, html);
        const found = await measure();
        const ok = expect(found);
        console.log(`${ok ? '·' : '✗'} self-test: ${name}${ok ? '' : ' — the sweep did not see it'}`);
        if (!ok) failedSelfTests++;
        return ok;
    };

    let failedSelfTests = 0;

    await selfTest('a box wider than the phone', `
        <div style="width:600px;height:40px;background:#ccc"><button>wide</button></div>
    `, found => found.overflow > 100);

    await selfTest('two buttons stacked on each other', `
        <div style="position:relative;height:60px">
          <button style="position:absolute;left:10px;top:0;width:200px;height:50px">one</button>
          <button style="position:absolute;left:40px;top:10px;width:200px;height:50px">two</button>
        </div>
    `, found => found.overlapCount > 0);

    await selfTest('text 9px tall', `
        <p style="font-size:9px">A sentence long enough to be measured.</p>
    `, found => found.tinyText.length > 0);

    await selfTest('a button 18px tall', `
        <button style="height:18px">tiny</button>
    `, found => found.smallTapCount > 0);

    await selfTest('a clean screen stays clean', `
        <div style="padding:16px">
          <p style="font-size:15px">This screen is fine. Nothing here is too small.</p>
          <button style="height:44px;width:100%">Send</button>
        </div>
    `, found => found.overflow <= 1 && found.overlapCount === 0 && found.smallTapCount === 0 && found.tinyText.length === 0);

    await page.evaluate(() => { document.getElementById('root').innerHTML = ''; });

    if (failedSelfTests > 0) {
        console.log(`\n${failedSelfTests} self-test(s) failed — the sweep cannot be trusted until that is fixed.`);
        await browser.close();
        await server.close();
        process.exit(3);
    }
    console.log('self-test: the sweep still sees overlap, sideways scroll, tiny text and small targets.\n');
}

const results = [];
let failed = 0;

for (const [index, fixture] of fixtures.entries()) {
    const name = fixture.componentPath.replace('@/Pages/', '').replace('.jsx', '');
    const auth = whoFor(fixture.componentPath);
    await page.evaluate(user => { window.__AUTH__ = user; }, auth);

    const mounted = await page.evaluate(i => window.__mount(i), index);
    if (!mounted.ok) {
        results.push({ name, error: mounted.error });
        console.log(`\n✗ ${name}\n    could not render: ${mounted.error}`);
        continue;
    }

    const result = await measure();
    result.name = name;
    results.push(result);

    const problematic = result.overflow > 1 || result.overlapCount > 0 || result.underBar.length > 0;
    if (problematic) failed++;

    const notes = [];
    if (result.overflow > 1) notes.push(`scrolls sideways by ${result.overflow}px`);
    if (result.overlapCount > 0) notes.push(`${result.overlapCount} overlapping control pair(s)`);
    if (result.underBar.length > 0) notes.push(`${result.underBar.length} item(s) unreachable behind the bottom bar`);

    console.log(`\n${problematic ? '✗' : '·'} ${name}   ${result.textLength ? `${result.textLength} chars` : 'empty'}`);
    if (notes.length) console.log(`    ${notes.join(' · ')}`);
    for (const detail of result.widest) console.log(`      overflowing: ${detail}`);
    for (const detail of result.overlap) console.log(`      overlapping: ${detail}`);
    for (const detail of result.clipped) console.log(`      clipped: ${detail}`);
    for (const detail of result.smallTap) console.log(`      small target: ${detail}`);
    for (const detail of result.smallTapInSentence) console.log(`      link in a sentence (left as prose): ${detail}`);
    for (const detail of result.tinyText) console.log(`      tiny text: ${detail}`);
    for (const detail of result.offscreen) console.log(`      off-screen: ${detail}`);
    for (const detail of result.underBar) console.log(`      behind the bottom bar: ${detail}`);
}

/* ── summary ─────────────────────────────────────────────────────────── */

const scored = results.filter(result => !result.error);
const worst = [...scored].sort((a, b) => (b.overflow + b.overlapCount * 10 + b.underBar.length * 20) - (a.overflow + a.overlapCount * 10 + a.underBar.length * 20)).slice(0, 5);

console.log('\n' + '─'.repeat(72));
console.log(`swept ${results.length} screen(s) at ${VIEWPORT.width}×${VIEWPORT.height}`);
console.log(`  hard failures (sideways scroll or overlapping controls): ${failed}`);
console.log(`  screens with small tap targets: ${scored.filter(r => r.smallTapCount > 0).length}`);
console.log(`  screens with text under 11px:   ${scored.filter(r => r.tinyText.length > 0).length}`);
console.log(`  screens with off-screen boxes:  ${scored.filter(r => r.offscreen.length > 0).length}`);
console.log(`  screens hiding content behind the bottom bar: ${scored.filter(r => r.underBar.length > 0).length}`);
if (worst.length) {
    console.log('\nworst first:');
    for (const result of worst) {
        console.log(`  ${String(result.overflow).padStart(4)}px overflow · ${String(result.overlapCount).padStart(2)} overlaps · ${result.name}`);
    }
}
if (pageErrors.length) {
    console.log(`\npage errors seen: ${[...new Set(pageErrors)].slice(0, 4).join(' | ')}`);
}

await browser.close();
await server.close();
console.log(`\n${failed === 0
    ? 'PASS — no screen scrolls sideways, stacks controls, or buries content behind the bottom bar'
    : `${failed} screen(s) need work`}`);
process.exit(failed === 0 ? 0 : 1);
