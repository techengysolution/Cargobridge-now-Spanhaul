/* Instant scanning, proved in a real browser.

   The owner's ask (28 September 2026): "can we make the scanner scan instantly
   instead of us having to snap the picture before scanning happens". The claim
   being tested here is exactly that, end to end, with the REAL component:

     · tapping the trigger opens a live camera — no shutter, and the file input
       (the phone's camera app) is never touched;
     · a barcode arriving in a later frame fills the tracking field and keeps
       that frame as the package's reference photo, with no second tap;
     · "Use this number" hands the number to the page;
     · a phone with no camera falls back to the photo path without a dead end;
     · and at 390×844 the field and the button are on screen (mobile first).

   The camera is stubbed — `getUserMedia` returns a synthetic MediaStream drawn
   from a canvas, and `BarcodeDetector` answers on a chosen frame. Everything
   else is the app's own source: same component, same stylesheet, same reader.

     cd preview/scan-live && node check.mjs
*/
import puppeteer from 'puppeteer';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { createServer } from 'node:http';

const here = path.dirname(fileURLToPath(import.meta.url));
const repo = path.resolve(here, '../..');
const bundle = path.join(here, 'dist', 'harness.js');

if (!fs.existsSync(bundle)) {
    console.error('dist/harness.js is missing — run: npx vite build --config preview/scan-live/vite.config.mjs');
    process.exit(2);
}

const css = fs.readdirSync(path.join(repo, 'public/build/assets'))
    .filter(f => f.startsWith('app-') && f.endsWith('.css'))
    .sort()
    .pop();

const html = `<!doctype html><html><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="stylesheet" href="/app.css">
</head><body><div id="root"></div>
<script src="/harness.js"></script></body></html>`;

const server = createServer((req, res) => {
    if (req.url.startsWith('/app.css')) {
        res.writeHead(200, { 'Content-Type': 'text/css' });
        res.end(fs.readFileSync(path.join(repo, 'public/build/assets', css)));
    } else if (req.url.startsWith('/harness.js')) {
        res.writeHead(200, { 'Content-Type': 'text/javascript' });
        res.end(fs.readFileSync(bundle));
    } else {
        res.writeHead(200, { 'Content-Type': 'text/html' });
        res.end(html);
    }
});

await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
const port = server.address().port;

const browser = await puppeteer.launch({
    headless: 'new',
    args: [
        '--no-sandbox', '--disable-setuid-sandbox',
        // A synthetic camera: Chrome is told there is a device and allowed to
        // use it, so `getUserMedia` resolves the way it does on the warehouse
        // phone rather than being stubbed at the JS level.
        '--use-fake-ui-for-media-stream',
        '--use-fake-device-for-media-stream',
        '--allow-file-access-from-files',
    ],
});

const results = [];
const check = (label, ok, detail = '') => {
    results.push({ label, ok, detail });
    console.log(`  ${ok ? '✓' : '✗'} ${label}${detail ? ` — ${detail}` : ''}`);
};

const openPage = async ({ cameraWorks = true, hitAfter = 4 } = {}) => {
    const page = await browser.newPage();
    await page.setViewport({ width: 390, height: 844, deviceScaleFactor: 2 });
    page.on('pageerror', error => console.log(`    page error: ${error.message}`));
    await page.evaluateOnNewDocument(({ cameraWorks, hitAfter }) => {
        window.__PHOTO_PATH_OPENED = false;
        window.__DETECT_CALLS = 0;
        // How many frames the detector looks at before it "sees" the label.
        // A larger number is a slower read, which is what a person aiming a
        // phone actually gets — and it is what makes the live view observable.
        window.__HIT_AFTER = hitAfter;

        const realGetUserMedia = navigator.mediaDevices?.getUserMedia?.bind(navigator.mediaDevices);
        navigator.mediaDevices.getUserMedia = async (constraints) => {
            if (!cameraWorks) throw new DOMException('Permission denied', 'NotAllowedError');
            try {
                return await realGetUserMedia(constraints);
            } catch {
                throw new DOMException('No camera on this fake', 'NotFoundError');
            }
        };

        /* The phone's own detector. It answers nothing at first and then a
           plausible courier number, the way a real one does while somebody is
           still moving the phone into place. */
        window.BarcodeDetector = class {
            static getSupportedFormats() { return Promise.resolve(['code_128']); }
            constructor() {}
            detect() {
                window.__DETECT_CALLS += 1;
                if (window.__DETECT_CALLS < window.__HIT_AFTER) return Promise.resolve([]);
                return Promise.resolve([{ rawValue: '79026892298094', format: 'code_128' }]);
            }
        };

        // The file input is the old shutter. If it is ever opened, the live
        // path failed and the check must say so.
        const click = HTMLInputElement.prototype.click;
        HTMLInputElement.prototype.click = function () {
            if (this.type === 'file') window.__PHOTO_PATH_OPENED = true;
            return click.apply(this, arguments);
        };
    }, { cameraWorks, hitAfter });
    await page.goto(`http://127.0.0.1:${port}/`, { waitUntil: 'networkidle0' });
    await page.waitForFunction(() => window.__HARNESS_READY === true, { timeout: 15000 });
    return page;
};

/* ── 1. the live path ─────────────────────────────────────────────────── */
console.log('\n── live scan (camera works, detector answers on a later frame)');
{
    // ~4s of looking before the label "reads": long enough to inspect the live
    // state, and close to what a person experiences while aiming.
    const page = await openPage({ hitAfter: 24 });

    await page.click('#trigger');
    await new Promise(r => setTimeout(r, 400));

    const opened = await page.evaluate(() => ({
        live: Boolean(document.querySelector('.scan-live')),
        video: Boolean(document.querySelector('.scan-live-video')),
        status: document.querySelector('.scan-live-status')?.textContent || '',
        photoPath: window.__PHOTO_PATH_OPENED,
    }));

    check('the camera opens live — no shutter put in front of it', opened.live && opened.video);
    check('the file input (the phone camera app) was never opened', opened.photoPath === false);
    check('the panel says the reader is looking', /Looking for a barcode|Starting camera/.test(opened.status), opened.status.trim());

    // Wait for the detector to answer and the panel to fill in.
    await page.waitForFunction(
        () => document.querySelector('.mark-detected input')?.value?.length > 0,
        { timeout: 20000 },
    );

    const scanned = await page.evaluate(() => {
        const input = document.querySelector('.mark-detected input');
        const img = document.querySelector('.mark-camera-result img');
        const live = document.querySelector('.scan-live');
        const liveBox = live?.getBoundingClientRect();
        return {
            value: input?.value || '',
            hasPhoto: Boolean(img && img.src.startsWith('data:image/jpeg')),
            /* Mounted but hidden is the new shape: the element holds the warm
               camera, and what matters is that it is not on screen. */
            liveStillOpen: Boolean(liveBox && liveBox.width > 0 && liveBox.height > 0),
            detects: window.__DETECT_CALLS,
        };
    });

    check('the number arrives with no tap at all', scanned.value === '79026892298094', scanned.value);
    check('the frame that read is kept as the reference photo', scanned.hasPhoto);
    check('the live view goes off screen once it has the number', scanned.liveStillOpen === false);

    const layout = await page.evaluate(() => {
        const button = [...document.querySelectorAll('button')].find(b => /Use this number/.test(b.textContent || ''));
        const input = document.querySelector('.mark-detected input');
        const rectOf = el => el ? el.getBoundingClientRect() : null;
        const b = rectOf(button), i = rectOf(input);
        return {
            buttonVisible: Boolean(b && b.top >= 0 && b.bottom <= window.innerHeight),
            inputVisible: Boolean(i && i.top >= 0 && i.bottom <= window.innerHeight),
            tooSmall: Boolean(b && b.height < 44),
        };
    });

    check('the number and "Use this number" are on screen without scrolling', layout.inputVisible && layout.buttonVisible);
    check('the button is a thumb-sized target', layout.tooSmall === false);

    await page.evaluate(() => {
        [...document.querySelectorAll('button')].find(b => /Use this number/.test(b.textContent || ''))?.click();
    });
    await new Promise(r => setTimeout(r, 300));

    const handed = await page.evaluate(() => window.__LAST_DETECTED || null);
    check('the page receives the number, the photo and how it was read',
        handed?.tracking === '79026892298094' && Boolean(handed?.photo) && /device/.test(handed?.method || ''),
        JSON.stringify(handed ? { tracking: handed.tracking, method: handed.method, photo: Boolean(handed.photo) } : null));

    await page.close();
}

/* ── 2. no camera: the photo path must still work ─────────────────────── */
console.log('\n── no camera (permission refused) — the photo path carries on');
{
    const page = await openPage({ cameraWorks: false });

    await page.click('#trigger');
    await new Promise(r => setTimeout(r, 400));

    const fallback = await page.evaluate(() => {
        const live = document.querySelector('.scan-live');
        const box = live?.getBoundingClientRect();
        return {
            photoPath: window.__PHOTO_PATH_OPENED,
            note: document.querySelector('.scan-live-note')?.textContent || '',
            /* The live view is kept MOUNTED now even when it is not in use —
               unmounting it throws away the <video> that holds the warm camera,
               which cost ~500 ms on the next scan. What must never happen is an
               empty black box ON SCREEN, and that is what this asks: is the live
               view showing? (display:none gives a 0×0 box and no pixels.) */
            liveVisible: Boolean(box && box.width > 0 && box.height > 0),
        };
    });

    check('the photo path is opened instead', fallback.photoPath === true);
    check('and the panel says why', /photo instead/i.test(fallback.note), fallback.note.trim());
    check('no empty live view is left on screen', fallback.liveVisible === false);

    await page.close();
}

await browser.close();
server.close();

const failed = results.filter(r => !r.ok).length;
console.log(`\n${failed === 0 ? 'PASS' : `${failed} FAILED`} — ${results.length} checks`);
process.exit(failed === 0 ? 0 : 1);
