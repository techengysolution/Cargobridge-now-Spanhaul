/* Site audit: probes live public site at 3 viewports for responsive/a11y/SEO issues.
   Usage: node preview/audit-site.mjs   (writes JSON + screenshots to reference/audit/) */
import puppeteer from 'puppeteer-core';
import { mkdirSync } from 'node:fs';
import path from 'node:path';

const OUT = 'reference/audit';
mkdirSync(OUT, { recursive: true });
const BASE = 'https://track.techengysolutions.com';
const URLS = ['/', '/about', '/pricing', '/contact', '/for-shipping-companies', '/login', '/track/ZZZ000NOTREAL'];
const VIEWPORTS = [
    { name: 'desktop', width: 1920, height: 1080 },
    { name: 'tablet', width: 768, height: 1024 },
    { name: 'mobile', width: 390, height: 844 },
];

const browser = await puppeteer.launch({
    executablePath: '/usr/bin/chromium',
    args: ['--no-sandbox', '--disable-gpu', '--hide-scrollbars', '--force-device-scale-factor=1'],
});

const findings = [];

for (const url of URLS) {
    for (const vp of VIEWPORTS) {
        const page = await browser.newPage();
        const consoleErrors = [];
        const failed = [];
        page.on('console', m => { if (m.type() === 'error') consoleErrors.push(m.text().slice(0, 160)); });
        page.on('response', r => { if (r.status() >= 400) failed.push(`${r.status()} ${r.url().slice(0, 120)}`); });
        await page.setViewport({ width: vp.width, height: vp.height });
        try {
            await page.goto(BASE + url, { waitUntil: 'networkidle2', timeout: 25000 });
            await new Promise(r => setTimeout(r, 1200));
            const data = await page.evaluate(() => {
                const doc = document;
                const overflow = doc.documentElement.scrollWidth - doc.documentElement.clientWidth;
                const wide = [...doc.querySelectorAll('*')]
                    .filter(el => el.getBoundingClientRect().right > doc.documentElement.clientWidth + 2)
                    .slice(0, 6)
                    .map(el => `${el.tagName.toLowerCase()}.${String(el.className).split(' ').slice(0, 2).join('.')} w=${Math.round(el.getBoundingClientRect().width)}`);
                const noAlt = [...doc.querySelectorAll('img')].filter(i => !i.hasAttribute('alt')).map(i => (i.src || '').split('/').pop().slice(0, 40));
                const h1 = [...doc.querySelectorAll('h1')].map(h => h.textContent.trim().slice(0, 60));
                const tiny = [...doc.querySelectorAll('a,button')]
                    .filter(el => { const r = el.getBoundingClientRect(); return r.width > 0 && r.height > 0 && (r.height < 44) && el.offsetParent; })
                    .slice(0, 8)
                    .map(el => `${el.tagName.toLowerCase()} "${el.textContent.trim().slice(0, 24)}" h=${Math.round(el.getBoundingClientRect().height)}`);
                const labels = doc.querySelectorAll('input:not([type=hidden]),select,textarea').length;
                const labelled = [...doc.querySelectorAll('input:not([type=hidden]),select,textarea')].filter(i => i.labels?.length || i.getAttribute('aria-label') || i.getAttribute('placeholder')).length;
                return { overflow, wide, noAlt, h1, tiny, tinyCount: tiny.length, labels, labelled,
                    title: doc.title, desc: doc.querySelector('meta[name=description]')?.content?.slice(0, 120) || null,
                    canonical: doc.querySelector('link[rel=canonical]')?.href || null,
                    og: [...doc.querySelectorAll('meta[property^="og:"]')].map(m => m.getAttribute('property')),
                    robots: doc.querySelector('meta[name=robots]')?.content || null };
            });
            findings.push({ url, viewport: vp.name, ...data, consoleErrors, failed });
            const safe = url.replace(/\//g, '_') || '_root';
            await page.screenshot({ path: path.join(OUT, `${safe}-${vp.name}.jpg`), type: 'jpeg', quality: 78, fullPage: vp.name !== 'desktop' });
        } catch (e) {
            findings.push({ url, viewport: vp.name, error: e.message.split('\n')[0] });
        }
        await page.close();
    }
}
await browser.close();

import { writeFileSync } from 'node:fs';
writeFileSync(path.join(OUT, 'findings.json'), JSON.stringify(findings, null, 2));
console.log('done', findings.length, 'probes');
