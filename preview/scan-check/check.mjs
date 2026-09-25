/* ════════════════════════════════════════════════════════════════════
   Phone check for the scan panel — a real browser, the real stylesheet.

     cd preview/scan-check && npm i puppeteer
     node check.mjs                    # the stylesheet in public/build
     node check.mjs --css built/app-BEth77w2.css

   Why this exists: on 2026-09-25 the owner photographed a courier label
   on a phone and everything after the photo — the tracking field and the
   "Use this number" button — was below the screen, with no way to scroll
   to it. The overlay was `position: fixed | place-items: center` with no
   overflow, so a panel taller than the viewport is unreachable at both
   ends. This reproduces the exact markup the component renders, at phone
   sizes, and fails if the reader cannot reach the actions.

   For each device it reports:
     · is the photo preview inside the viewport
     · is the tracking field visible without scrolling
     · is "Use this number" visible without scrolling, or reachable by
       scrolling the panel
     · does the panel itself ever exceed the viewport height
   and writes shots/phone-scan.png.

   Chrome needs its shared libraries, once per machine:
     sudo apt-get install -y libnspr4 libnss3 libasound2t64 \
       libatk1.0-0t64 libatk-bridge2.0-0t64 libcups2t64 libdrm2 libgbm1 \
       libxkbcommon0 libxcomposite1 libxdamage1 libxfixes3 libxrandr2 \
       libpango-1.0-0 libcairo2 libgbm1 fonts-liberation
   ════════════════════════════════════════════════════════════════════ */

import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import puppeteer from 'puppeteer';

const here = path.dirname(fileURLToPath(import.meta.url));
const repo = path.resolve(here, '../..');
const shotDir = path.join(here, 'shots');
fs.mkdirSync(shotDir, { recursive: true });

const argv = process.argv.slice(2);
/* --legacy reproduces the panel as it was before this check existed: a photo
   fixed at 360px inside a centred overlay that could not scroll. It must
   FAIL, otherwise the check is not really testing anything. */
const legacy = argv.includes('--legacy');
const flag = argv.indexOf('--css');
let cssPath = flag !== -1
    ? path.resolve(here, argv[flag + 1] || '')
    : (() => {
        const dir = path.join(repo, 'public/build/assets');
        const file = fs.existsSync(dir)
            ? fs.readdirSync(dir).filter(f => f.startsWith('app-') && f.endsWith('.css')).pop()
            : null;
        return file ? path.join(dir, file) : null;
    })();

if (!cssPath || !fs.existsSync(cssPath)) {
    console.error('No stylesheet found. Build first (npm run build) or pass --css <file>.');
    process.exit(2);
}

const css = fs.readFileSync(cssPath, 'utf8');

/* A portrait courier label, the shape of the photo in the report: taller
   than it is wide, so `object-fit: contain` paints a tall black box. */
const LABEL = 'data:image/svg+xml;base64,' + Buffer.from(
    `<svg xmlns="http://www.w3.org/2000/svg" width="600" height="800">
       <rect width="600" height="800" fill="#f3f1ec"/>
       <rect x="40" y="40" width="520" height="180" fill="#cfd6de"/>
       <rect x="90" y="300" width="420" height="120" fill="#111"/>
       <text x="300" y="380" font-size="52" fill="#fff" font-family="monospace" text-anchor="middle">YT893472501CN</text>
     </svg>`, 'utf8').toString('base64');

/* Every string below is what the component renders; the ids are the ones the
   assertions look for. */
const page = (photoHeight) => `<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>scan panel</title><style>${css}</style>
<style>body{margin:0;font-family:'IBM Plex Sans',system-ui,sans-serif;background:#F4F1EA}</style>
</head><body>
<div class="mark-camera-overlay" id="overlay">
  <div class="mark-camera-modal" id="modal">
    <div class="mark-camera-head"><strong>Scan courier label</strong><button id="close">×</button></div>
    <div class="mark-camera-result">
      <img id="photo" src="${LABEL}" style="width:100%;border-radius:8px;object-fit:contain;background:#000;max-height:${photoHeight}">
      <div class="mark-detected" id="detected" style="margin-top:12px">
        <label>Tracking number</label>
        <input id="field" value="YT893472501CN" style="width:100%;height:42px;padding:0 12px;border:1px solid #DCD4C6;border-radius:8px;margin-top:6px;font-family:monospace;font-size:16px;font-weight:700">
        <small style="font-size:14.5px;color:#6F767D;margin-top:6px;display:block">Photo will be saved with package as reference.</small>
      </div>
      <div style="display:flex;gap:8px;margin-top:12px;flex-wrap:wrap">
        <button class="btn btn-secondary" id="again" style="flex:1">Scan another</button>
        <button class="btn btn-primary" id="use" style="flex:1">Use this number</button>
      </div>
      <button type="button" class="btn btn-secondary btn-sm" id="close2" style="width:100%;margin-top:8px">Close</button>
    </div>
  </div>
</div>
</body></html>`;

const DEVICES = [
    { name: 'iPhone-ish 390x720', width: 390, height: 720 },
    { name: 'small Android 360x640', width: 360, height: 640 },
    { name: 'phone in landscape 720x390', width: 720, height: 390 },
];

/* ── the shape of the fix, asserted in the source ────────────────────────
   On 2026-09-25 the panel opened from the bottom bar was anchored to that bar
   instead of the screen: the bar is blurred (`backdrop-filter`), which makes it
   the containing block for `position: fixed` children, so the overlay box was
   71px tall and "Use this number" sat 173px below the bottom of the screen.
   Both camera overlays therefore render through a portal onto <body>. If that
   is ever removed, this fails before the browser even starts. */
const guards = [
    ['resources/js/Components/TrackingLabelScanner.jsx', 'the scan panel'],
    ['resources/js/Components/MarkCamera.jsx', 'the mark camera'],
];
let sourceFailed = 0;
for (const [rel, label] of guards) {
    const src = fs.readFileSync(path.join(repo, rel), 'utf8');
    const portals = /createPortal\(/.test(src) && /document\.body/.test(src);
    const fixed = /mark-camera-overlay/.test(src);
    if (!fixed) continue;
    console.log(`${portals ? '  ✓' : '  ✗'} ${label} renders its overlay through a portal onto <body>`);
    if (!portals) sourceFailed++;
}

const browser = await puppeteer.launch({ args: ['--no-sandbox', '--disable-dev-shm-usage'] });
let failed = sourceFailed;

for (const device of DEVICES) {
    for (const [stage, photoHeight] of legacy
    ? [['old markup', '360px']]
    : [['while scanning', 'min(34vh, 300px)'], ['number read', 'min(16vh, 120px)']]) {
        const tab = await browser.newPage();
        await tab.setViewport({ width: device.width, height: device.height, deviceScaleFactor: 2, isMobile: true, hasTouch: true });
        await tab.setContent(page(photoHeight), { waitUntil: 'load' });

        const result = await tab.evaluate(() => {
            const seen = (el) => {
                const r = el.getBoundingClientRect();
                return r.top >= 0 && r.bottom <= window.innerHeight + 0.5;
            };
            const modal = document.getElementById('modal');

            return {
                fieldVisible: seen(document.getElementById('field')),
                useVisible: seen(document.getElementById('use')),
                closeVisible: seen(document.getElementById('close')),
                modalFits: modal.getBoundingClientRect().height <= window.innerHeight + 0.5,
                modalScrolls: modal.scrollHeight > modal.clientHeight,
            };
        });

        /* Whatever is not on screen at rest must be reachable by scrolling the
           panel — that is the property the old CSS did not have. */
        const reachable = await tab.evaluate(async () => {
            const modal = document.getElementById('modal');
            const use = document.getElementById('use');
            modal.scrollTop = modal.scrollHeight;
            const r = use.getBoundingClientRect();
            const ok = r.top >= 0 && r.bottom <= window.innerHeight + 0.5;
            modal.scrollTop = 0;
            return ok;
        });

        const pass = result.closeVisible && (result.useVisible || (result.modalScrolls && reachable));
        if (!pass) failed++;

        console.log(`\n${pass ? '  ✓' : '  ✗'} ${device.name} — ${stage}`);
        console.log(`      panel ${result.modalFits ? 'fits the viewport' : 'is taller than the viewport'} · ${result.modalScrolls ? 'scrolls' : 'does not scroll'}`);
        console.log(`      field ${result.fieldVisible ? 'on screen' : 'off screen'} · "Use this number" ${result.useVisible ? 'on screen' : (reachable ? 'reachable by scrolling' : 'UNREACHABLE')} · close button ${result.closeVisible ? 'on screen' : 'off screen'}`);

        if (device.width === 390 && (legacy || stage === 'number read')) {
            await tab.screenshot({ path: path.join(shotDir, 'phone-scan.png') });
        }
        await tab.close();
    }
}

await browser.close();
console.log(`\n${failed === 0 ? 'PASS' : `${failed} FAILED`} — screenshot: shots/phone-scan.png`);
process.exit(failed === 0 ? 0 : 1);
