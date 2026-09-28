/* Read back what the audit saw on the receiving desk after the AI Parse tap. */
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
await page.setViewport({ width: 360, height: 800, isMobile: true, hasTouch: true, deviceScaleFactor: 2 });
await page.goto(origin, { waitUntil: 'load' });
await page.waitForFunction('window.__pages && window.__pages.length > 0', { timeout: 20000 });

await page.evaluate(() => window.__render('Batches/Index.jsx'));
await new Promise(r => setTimeout(r, 150));

const before = await page.evaluate(() => ({
    textareas: [...document.querySelectorAll('textarea')].map(t => ({ value: t.value.slice(0, 30), visible: t.offsetParent !== null })),
    buttons: [...document.querySelectorAll('button')].map(b => ({ text: (b.textContent || '').trim().slice(0, 24), disabled: b.disabled })).filter(b => /parse|AI|apply/i.test(b.text)),
    fetchCalls: 0,
}));

const opened = await page.evaluate(() => window.__interact('Batches/Index.jsx'));
await new Promise(r => setTimeout(r, 400));

const after = await page.evaluate(() => ({
    previewBox: Boolean(document.querySelector('.ai-preview-clean')),
    error: document.querySelector('.ai-error-clean')?.textContent?.trim() || null,
    areaValue: document.querySelector('textarea')?.value?.slice(0, 60) || null,
}));
console.log(JSON.stringify({ before, after }, null, 1));

const report = await page.evaluate(() => {
    const wrap = document.querySelector('.table-wrap');
    const table = document.querySelector('.data-table');
    const block = null; // the list itself, not the sheet
    const rows = document.querySelectorAll('.picker-list li').length;
    const doc = document.documentElement;
    const items = block ? [...block.querySelectorAll('.picker-list li')] : [];
    const boxes = items.map(li => {
        const r = li.getBoundingClientRect();
        return { w: Math.round(r.width), h: Math.round(r.height), right: Math.round(r.right), scroll: li.scrollWidth - li.clientWidth };
    });
    const head = block ? block.querySelector('.modal-head h2') : null;
    const note = block ? block.querySelector('.modal-head p') : null;
    const footer = block ? block.querySelector('.picker-count') : null;
    const primary = block ? block.querySelector('.picker-actions .btn-primary') : null;
    return {
        blockPresent: Boolean(block),
        tableWrapScroll: wrap ? wrap.scrollWidth - wrap.clientWidth : null,
        tableWidth: table ? Math.round(table.getBoundingClientRect().width) : null,
        rowsShown: rows,
        headText: head ? head.textContent.trim() : null,
        note: note ? note.textContent.trim() : null,
        footer: footer ? footer.textContent.trim() : null,
        primary: primary ? primary.textContent.trim() : null,
        primaryHeight: primary ? Math.round(primary.getBoundingClientRect().height) : null,
        items: boxes,
        docScrollWidth: doc.scrollWidth,
        docClientWidth: doc.clientWidth,
        sideways: doc.scrollWidth - doc.clientWidth,
    };
});

console.log(JSON.stringify({ opened, ...report }, null, 1));
await page.screenshot({ path: '/home/user/spanhaul-code/preview/mobile-audit/shots/batches-360.png', fullPage: true });
await browser.close();
server.close();
