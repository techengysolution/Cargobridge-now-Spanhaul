/* ════════════════════════════════════════════════════════════════════
   Photographs every screen the way a phone lays it out, and writes one
   page you can scroll through: ../mobile-gallery.html

     cd preview/mobile-sweep
     node gallery.mjs

   Same mounts, same stylesheet and same width (390x844) as check.mjs, so
   what you see here is what the sweep measured. Full-size PNGs land in
   shots/; the gallery carries downscaled copies so it stays a single file
   that opens anywhere, with no server and no internet.
   ════════════════════════════════════════════════════════════════════ */

import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import puppeteer from 'puppeteer';
import { createServer } from 'vite';

const here = path.dirname(fileURLToPath(import.meta.url));
const repo = path.resolve(here, '../..');
const shots = path.join(here, 'shots');
fs.mkdirSync(shots, { recursive: true });

const fixtures = JSON.parse(fs.readFileSync(path.join(here, 'fixtures.json'), 'utf8'));
const cssName = fs.readdirSync(path.join(repo, 'public/build/assets')).filter(f => f.startsWith('app-') && f.endsWith('.css')).pop();
const css = fs.readFileSync(path.join(repo, 'public/build/assets', cssName), 'utf8');

const server = await createServer({ configFile: path.join(here, 'vite.config.mjs') });
await server.listen();
const origin = server.resolvedUrls.local[0].replace(/\/$/, '');

const browser = await puppeteer.launch({ args: ['--no-sandbox', '--disable-dev-shm-usage'] });
const page = await browser.newPage();
await page.setViewport({ width: 390, height: 844, isMobile: true, hasTouch: true, deviceScaleFactor: 2 });
await page.goto(origin, { waitUntil: 'load' });
await page.waitForFunction(() => typeof window.__mount === 'function', { timeout: 60000 });
await page.addStyleTag({ content: css });

await page.evaluate(pages => { window.__PAGES__ = pages; }, fixtures.map(f => ({
    componentPath: `/@fs${path.join(repo, 'resources/js', f.componentPath.replace('@/', ''))}`,
    props: JSON.parse(JSON.stringify(f.props ?? {})),
})));

const authFor = (componentPath) => {
    if (componentPath.includes('/Owner/')) return { user: { id: 1, name: 'Owner', role: 'system_admin' }, company: null };
    if (componentPath.includes('/Customer/')) return { user: { id: 12, name: 'Joshua Binka', role: 'customer' }, company: { id: 4, name: 'Goldfileds Translog', brand_color: '#16324F' }, customer: { id: 5, name: 'Joshua Binka' } };
    return { user: { id: 9, name: 'Ama Boateng', role: 'ghana_operations' }, company: { id: 4, name: 'Goldfileds Translog', brand_color: '#16324F' } };
};

/* Which set of screens a page belongs to, for the gallery's table of contents. */
const portalOf = (componentPath) => {
    if (componentPath.includes('/Owner/')) return 'Owner (the platform owner)';
    if (componentPath.includes('/Customer/')) return 'Importer portal (the customer)';
    if (componentPath.includes('/Sales/') || componentPath === '@/Pages/Welcome.jsx' || componentPath.includes('/Legal/') || componentPath.includes('/Tracking/')) return 'Public website (no login)';
    return 'Staff portal (shipping company)';
};

const escapeHtml = (value) => String(value).replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));

const cards = [];
for (const [index, fixture] of fixtures.entries()) {
    const name = fixture.componentPath.replace('@/', '').replace('.jsx', '');
    const slug = name.replace(/\W+/g, '-').toLowerCase();
    await page.evaluate(auth => { window.__AUTH__ = auth; }, authFor(fixture.componentPath));
    const mounted = await page.evaluate(i => window.__mount(i), index);
    if (!mounted.ok) {
        console.log(`· ${name} — skipped (${mounted.error})`);
        continue;
    }
    const file = path.join(shots, `${slug}.png`);
    await page.screenshot({ path: file, fullPage: true });
    const width = await page.evaluate(() => document.documentElement.scrollWidth);
    const height = await page.evaluate(() => document.documentElement.scrollHeight);
    cards.push({ name, slug, file, portal: portalOf(fixture.componentPath), width, height });
    console.log(`· ${name} — ${width}×${height}`);
}

await browser.close();
await server.close();
fs.writeFileSync(path.join(here, 'gallery-index.json'), JSON.stringify(cards, null, 2));
console.log(`\n${cards.length} screens photographed into shots/`);
