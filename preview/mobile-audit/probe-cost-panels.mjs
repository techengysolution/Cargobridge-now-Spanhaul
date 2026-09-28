/* Read back the platform-cost lines — the batches page and the package panel —
   at phone width.

     cd preview/mobile-audit
     npx vite build --config vite.config.mjs     # after any JSX change
     node probe-cost-panels.mjs

   Why this exists: on 28 September 2026 the batches page showed "rebate saved
   GHS 2.00" for a company on the list rate with a 0% rebate — the figure was
   the consolidation discount wearing the rebate's name. The fix splits the two
   (saved_by_rebate / saved_by_shipment), and a name in a panel is worth exactly
   what it reads like on screen, so this reads the rendered text back rather
   than trusting that the component compiled.
*/
import fs from 'node:fs';
import http from 'node:http';
import path from 'node:path';
import puppeteer from 'puppeteer';

const here = '/home/user/spanhaul-code/preview/mobile-audit';
const repo = '/home/user/spanhaul-code';
const assets = path.join(repo, 'public/build/assets');
const cssFile = fs.readdirSync(assets).filter(f => f.startsWith('app-') && f.endsWith('.css')).pop();
const css = fs.readFileSync(path.join(assets, cssFile), 'utf8');
const harness = fs.readFileSync(path.join(here, 'dist/harness.js'), 'utf8');
const html = `<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>${css}</style></head><body><div id="root"></div><script>${harness}</script></body></html>`;

const server = http.createServer((req, res) => { res.writeHead(200, { 'content-type': 'text/html; charset=utf-8' }); res.end(html); });
await new Promise(r => server.listen(0, '127.0.0.1', r));
const origin = `http://127.0.0.1:${server.address().port}`;

const browser = await puppeteer.launch({ args: ['--no-sandbox', '--disable-dev-shm-usage'] });
const page = await browser.newPage();
await page.setViewport({ width: 390, height: 844, isMobile: true, hasTouch: true, deviceScaleFactor: 2 });
await page.goto(origin, { waitUntil: 'load' });
await page.waitForFunction('window.__pages && window.__pages.length > 0', { timeout: 20000 });

/* The phone card the owner reads, and the desktop row underneath it. */
for (const width of [390, 1280]) {
    await page.setViewport({ width, height: width === 390 ? 844 : 900, isMobile: width === 390, hasTouch: width === 390, deviceScaleFactor: 2 });
    await page.evaluate(() => window.__render('Batches/Index.jsx'));
    await new Promise(r => setTimeout(r, 200));

    const read = await page.evaluate(() => {
        const out = [];
        const scan = (root, label) => {
            for (const el of root.querySelectorAll('div, small, span, strong, td')) {
                const text = (el.textContent || '').replace(/\s+/g, ' ').trim();
                if (!/GHS/.test(text)) continue;
                if (el.querySelector('div, small, span, strong, td')) continue;   // leaves only
                out.push(`${label}: ${text}`);
            }
        };
        const cards = document.querySelector('.batch-cards');
        if (cards) scan(cards, 'card');
        for (const td of document.querySelectorAll('table td')) {
            const text = (td.textContent || '').replace(/\s+/g, ' ').trim();
            if (/GHS/.test(text)) out.push(`row: ${text}`);
        }
        return [...new Set(out)];
    });

    console.log(`\n${width}px`);
    for (const line of read) console.log('  ' + line);
    if (!read.length) console.log('  nothing carrying GHS on this page — the panel is not rendering');

    await page.screenshot({ path: path.join(here, 'shots', `batches-cost-${width}.png`), fullPage: false });

    /* The per-package panel, which until tonight the audit could not mount at
       all (its fixture put `histories` outside the package). */
    await page.evaluate(() => window.__render('Packages/Show.jsx'));
    await new Promise(r => setTimeout(r, 200));
    const panel = await page.evaluate(() => [...document.querySelectorAll('div, small, span, strong, p')]
        .filter(el => !el.querySelector('div, small, span, strong, p'))
        .map(el => (el.textContent || '').replace(/\s+/g, ' ').trim())
        .filter(text => /Platform cost|GHS|shipment unit|text message/i.test(text)));
    console.log(`\n${width}px — the package panel`);
    for (const line of [...new Set(panel)]) console.log('  ' + line);
    /* Bring the panel into the viewport before the shot: a fullPage screenshot
       paints the fixed bottom bar over the middle of the page, so the panel has
       to be scrolled to and photographed where a thumb would actually see it. */
    const box = await page.evaluate(() => {
        /* The panel itself, not the page: the fixed bottom bar sits over the
           bottom of the viewport, so a page screenshot of a panel that lands
           there photographs the nav instead of the numbers. */
        const heading = [...document.querySelectorAll('h2, h3')].find(n => /^Platform cost$/.test((n.textContent || '').trim()));
        const panel = heading?.closest('.panel') || heading?.parentElement?.parentElement;
        if (!panel) return null;
        const r = panel.getBoundingClientRect();
        return { x: r.x, y: r.y, width: r.width, height: r.height };
    });
    if (box && box.height > 0) {
        await page.evaluate(() => {
            const heading = [...document.querySelectorAll('h2, h3')].find(n => /^Platform cost$/.test((n.textContent || '').trim()));
            heading?.scrollIntoView({ block: 'start' });
        });
        await new Promise(r => setTimeout(r, 200));
        const el = await page.evaluateHandle(() => {
            const heading = [...document.querySelectorAll('h2, h3')].find(n => /^Platform cost$/.test((n.textContent || '').trim()));
            return heading?.closest('.panel') || heading?.parentElement?.parentElement;
        });
        await el.asElement().screenshot({ path: path.join(here, 'shots', `package-cost-${width}.png`) });
    } else {
        await page.screenshot({ path: path.join(here, 'shots', `package-cost-${width}.png`), fullPage: false });
    }
}

await browser.close();
server.close();
