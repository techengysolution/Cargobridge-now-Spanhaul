/* Captures the real portal UI (local demo, fake data) for the designer pack.
   Usage: node preview/capture-lookbook.mjs <out-dir> */
import puppeteer from 'puppeteer-core';
import { readFileSync, mkdirSync } from 'node:fs';
import path from 'node:path';

const OUT = process.argv[2] || 'reference/designer-pack/screenshots';
mkdirSync(OUT, { recursive: true });

function jarCookies(file) {
    return readFileSync(file, 'utf8').split('\n')
        .map(l => l.replace(/^#HttpOnly_/, ''))
        .filter(l => l && !l.startsWith('#'))
        .map(l => l.split('\t'))
        .map(c => ({ name: c[5], value: decodeURIComponent(c[6]), domain: 'localhost', path: '/' }));
}

const SHOTS = [
    // public / customer portal, desktop
    ...['home:/', 'about:/about', 'pricing:/pricing', 'contact:/contact', 'companies:/for-shipping-companies', 'login:/login', 'track-found:/track/YT893472501CN']
        .map(s => { const [n, p] = s.split(/:(.+)/); return { name: `public-${n}`, port: 8090, path: p, width: 1280 }; }),
    // public, phone width
    ...['home:/', 'about:/about', 'contact:/contact', 'login:/login', 'track-found:/track/YT893472501CN']
        .map(s => { const [n, p] = s.split(/:(.+)/); return { name: `mobile-${n}`, port: 8090, path: p, width: 390 }; }),
    // importer portal (authenticated)
    { name: 'importer-dashboard', port: 8090, path: '/', jar: '/tmp/cust2.jar', width: 1280 },
    { name: 'mobile-importer-dashboard', port: 8090, path: '/', jar: '/tmp/cust2.jar', width: 390 },
    // staff portal, company admin
    ...['dashboard:/dashboard', 'packages:/packages', 'package-show:/packages/1', 'shipments:/shipments', 'schedules:/loading-schedules', 'consolidations:/consolidations', 'customers:/customers', 'notifications:/notifications', 'settings:/company-settings']
        .map(s => { const [n, p] = s.split(/:(.+)/); return { name: `staff-${n}`, port: 8091, path: p, jar: '/tmp/staff.jar', width: 1280 }; }),
    // staff portal, china warehouse role
    { name: 'staff-receive-china', port: 8091, path: '/receive', jar: '/tmp/china.jar', width: 1280 },
    // control portal (owner)
    ...['dashboard:/dashboard', 'companies:/companies', 'company-show:/companies/1', 'staff:/staff', 'shipments:/shipments', 'reports:/reports', 'billing:/companies/1/billing', 'enquiries:/sales-enquiries', 'search:/search?q=CGH', 'activity:/activity', 'monitoring:/monitoring', 'whatsapp:/integrations/whatsapp']
        .map(s => { const [n, p] = s.split(/:(.+)/); return { name: `owner-${n}`, port: 8092, path: p, jar: '/tmp/owner.jar', width: 1280 }; }),
];

const browser = await puppeteer.launch({
    executablePath: '/usr/bin/chromium',
    args: ['--no-sandbox', '--disable-gpu', '--hide-scrollbars', '--force-device-scale-factor=1'],
});

for (const shot of SHOTS) {
    const page = await browser.newPage();
    await page.setViewport({ width: shot.width, height: 900 });
    if (shot.jar) await page.setCookie(...jarCookies(shot.jar));
    const url = `http://localhost:${shot.port}${shot.path}`;
    try {
        await page.goto(url, { waitUntil: 'networkidle2', timeout: 20000 });
        await new Promise(r => setTimeout(r, 900)); // fonts + inertia settle
        const file = path.join(OUT, `${shot.name}.png`);
        await page.screenshot({ path: file, fullPage: true });
        console.log('OK', shot.name);
    } catch (e) {
        console.log('FAIL', shot.name, e.message.split('\n')[0]);
    }
    await page.close();
}
await browser.close();
