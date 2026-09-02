/* Captures the designer's 12 requested screens from the local demo tenant
   (fake data only). Usage: node preview/capture-designer-12.mjs <out-dir> */
import puppeteer from 'puppeteer-core';
import { readFileSync, mkdirSync } from 'node:fs';
import path from 'node:path';

const OUT = process.argv[2] || 'reference/designer-pack/requested-12';
mkdirSync(OUT, { recursive: true });

function jarCookies(file) {
    return readFileSync(file, 'utf8').split('\n')
        .map(l => l.replace(/^#HttpOnly_/, ''))
        .filter(l => l && !l.startsWith('#'))
        .map(l => l.split('\t'))
        .map(c => ({ name: c[5], value: decodeURIComponent(c[6]), domain: 'localhost', path: '/' }));
}

const TOKEN = '150df7f4-472f-4340-aa4e-3504e7e10ca4';
const SHOTS = [
    { name: '01-homepage-tracking', port: 8090, path: '/', width: 1920, height: 1080, fullPage: true },
    { name: '02-shipping-companies-hero', port: 8090, path: '/for-shipping-companies', width: 1920, height: 1080 },
    { name: '03-china-verification', port: 8091, path: '/receive', jar: '/tmp/china.jar', width: 1920, height: 1080, fullPage: true },
    { name: '03b-verification-form', port: 8091, path: '/receive', jar: '/tmp/china.jar', width: 1920, height: 1080, fullPage: true,
      prefill: { placeholder: 'e.g. YT893472501CN', value: 'YT893472501CN', click: 'Find package' } },
    { name: '04-batch-grouping', port: 8091, path: '/shipments', jar: '/tmp/staff.jar', width: 1920, height: 1080, fullPage: true },
    { name: '05-ghana-inbound-consolidation', port: 8091, path: '/consolidations/1', jar: '/tmp/staff.jar', width: 1920, height: 1080, fullPage: true },
    { name: '06-bill-payment-status', port: 8091, path: '/consolidations/1', jar: '/tmp/staff.jar', width: 1920, height: 1080, scrollText: 'Billing' },
    { name: '07-importer-top', port: 8090, path: '/dashboard', jar: '/tmp/cust2.jar', width: 1920, height: 1080 },
    { name: '08-importer-packages-cards', port: 8090, path: '/dashboard', jar: '/tmp/cust2.jar', width: 1920, height: 1080, fullPage: true },
    { name: '09-package-timeline', port: 8090, path: `/track/${TOKEN}`, width: 1920, height: 1080, fullPage: true },
    { name: '10-updates-feed', port: 8090, path: '/dashboard', jar: '/tmp/cust2.jar', width: 1920, height: 1080, scrollText: 'Updates' },
    { name: '11-register-expected-form', port: 8090, path: '/dashboard', jar: '/tmp/cust2.jar', width: 1920, height: 1080, clickText: 'Register expected package' },
    { name: '12-login-mobile', port: 8090, path: '/login', width: 390, height: 844 },
    { name: '12b-track-result-mobile', port: 8090, path: `/track/${TOKEN}`, width: 390, height: 844, fullPage: true },
];

const browser = await puppeteer.launch({
    executablePath: '/usr/bin/chromium',
    args: ['--no-sandbox', '--disable-gpu', '--hide-scrollbars', '--force-device-scale-factor=1'],
});

for (const shot of SHOTS) {
    const page = await browser.newPage();
    await page.setViewport({ width: shot.width, height: shot.height });
    if (shot.jar) await page.setCookie(...jarCookies(shot.jar));
    const url = `http://localhost:${shot.port}${shot.path}`;
    try {
        await page.goto(url, { waitUntil: 'networkidle2', timeout: 20000 });
        await new Promise(r => setTimeout(r, 900));
        if (shot.prefill) {
            await page.type(`input[placeholder="${shot.prefill.placeholder}"]`, shot.prefill.value);
            await page.evaluate(t => {
                const el = [...document.querySelectorAll('button')].find(b => b.textContent.includes(t));
                if (el) el.click();
            }, shot.prefill.click);
            await new Promise(r => setTimeout(r, 1200));
        }
        if (shot.clickText) {
            await page.evaluate(t => {
                const el = [...document.querySelectorAll('button')].find(b => b.textContent.includes(t));
                if (el) el.click();
            }, shot.clickText);
            await new Promise(r => setTimeout(r, 700));
        }
        if (shot.scrollText) {
            await page.evaluate(t => {
                const el = [...document.querySelectorAll('h1,h2,h3,strong,summary,button')]
                    .find(e => e.textContent.includes(t));
                if (el) el.scrollIntoView({ block: 'start' });
            }, shot.scrollText);
            await new Promise(r => setTimeout(r, 500));
        }
        const file = path.join(OUT, `${shot.name}.png`);
        await page.screenshot({ path: file, fullPage: !!shot.fullPage });
        console.log('OK', shot.name);
    } catch (e) {
        console.log('FAIL', shot.name, e.message.split('\n')[0]);
    }
    await page.close();
}
await browser.close();
