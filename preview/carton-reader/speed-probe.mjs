/* What makes a live look slow? — the measurement behind the live ladder.

   The owner, 29 September 2026: *"Barcode reading by itself doesn't read
   faster."* He was right. The first live reader took one pass per frame from the
   photo ladder, and every pass carried the whole cost of a thorough search: on
   a warehouse photograph a look measured 330–465 ms, and on a phone without the
   native detector the loop then slept 500 ms before the next look. A label that
   needed two or three looks took well over a second — slower than photographing
   it, which is exactly what he said.

   This harness exists to find out where that time goes, on the owner's own
   receiving photographs, in the same browser the shipping harness uses. It
   answers three questions in order:

     1. WHAT DOES ONE PASS COST, AND WHAT IS IT SPENDING THE TIME ON?
        (a) the frame — create, draw, read the pixels; and
        (b) the decode — which is the format list, not the size.

     2. SO WHAT ORDER SHOULD THE LIVE LADDER BE IN?
        The walk below runs the REAL module (`resources/js/lib/labelDecode.js`,
        bundled the way the app bundles it) against each photograph and prints
        every look: what it cost, and which look produced the number.

     3. AND WHAT ABOUT THE FRAME?
        `--frames` prices the canvas work, to show it was never the problem.

   Run:  node speed-probe.mjs
         node speed-probe.mjs --frames
         node speed-probe.mjs /path/to/photographs
*/
import puppeteer from 'puppeteer';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { execFileSync } from 'node:child_process';

const here = path.dirname(fileURLToPath(import.meta.url));
const repo = path.resolve(here, '../..');
const argv = process.argv.slice(2).filter(a => !a.startsWith('--'));
const sampleDir = argv[0] || '/home/user/samples/receiving-20260927';
const ZXING = path.join(repo, 'node_modules/@zxing/library/umd/index.min.js');

const WANTED = {
    'scanned-01.jpg': '79026892298094',
    'scanned-05.jpg': '73722750131996',
};

const photos = fs.readdirSync(sampleDir).filter(f => /\.(jpe?g|png)$/i.test(f)).sort();
if (!photos.length) { console.error(`no photographs in ${sampleDir}`); process.exit(2); }

// The real module, bundled the way the app builds it.
const bundlePath = path.join(here, '.speed-probe.bundle.js');
execFileSync(path.join(repo, 'node_modules/.bin/esbuild'), [
    path.join(repo, 'resources/js/lib/labelDecode.js'),
    '--bundle', '--format=iife', '--global-name=LabelDecode',
    `--outfile=${bundlePath}`, '--log-level=error',
]);
const bundle = fs.readFileSync(bundlePath, 'utf8');
fs.unlinkSync(bundlePath);

const browser = await puppeteer.launch({ args: ['--no-sandbox', '--disable-dev-shm-usage'] });
const page = await browser.newPage();
await page.setViewport({ width: 1280, height: 900 });
await page.setContent('<!doctype html><html><body></body></html>');
await page.addScriptTag({ path: ZXING });
await page.addScriptTag({ content: bundle });

const dataUrlFor = name => `data:image/jpeg;base64,${fs.readFileSync(path.join(sampleDir, name)).toString('base64')}`;

/* ── 1. one pass: the frame against the format list ─────────────────────
   Both halves of a pass, timed separately. The decode column is the finding:
   the same 640 px frame is 29 ms when the decoder is asked for Code 128 alone
   and 323 ms when it is asked for all eleven symbologies. */
console.log('\n1. what one pass costs — the frame, then the decode\n');

for (const name of photos) {
    const rows = await page.evaluate(async (dataUrl) => {
        const {
            MultiFormatReader, DecodeHintType, BarcodeFormat,
            BinaryBitmap, HybridBinarizer, GlobalHistogramBinarizer, HTMLCanvasElementLuminanceSource,
        } = window.ZXing;

        const img = new Image();
        img.src = dataUrl;
        await img.decode();
        const sw = img.naturalWidth;
        const sh = img.naturalHeight;

        const LISTS = {
            'code128 alone': [BarcodeFormat.CODE_128],
            '+ code 39': [BarcodeFormat.CODE_128, BarcodeFormat.CODE_39],
            '+ itf, ean-13': [BarcodeFormat.CODE_128, BarcodeFormat.CODE_39, BarcodeFormat.ITF, BarcodeFormat.EAN_13],
            '+ qr': [BarcodeFormat.CODE_128, BarcodeFormat.CODE_39, BarcodeFormat.ITF, BarcodeFormat.EAN_13, BarcodeFormat.QR_CODE],
            'all eleven': [
                BarcodeFormat.CODE_128, BarcodeFormat.CODE_39, BarcodeFormat.CODE_93, BarcodeFormat.ITF,
                BarcodeFormat.EAN_13, BarcodeFormat.EAN_8, BarcodeFormat.UPC_A, BarcodeFormat.UPC_E,
                BarcodeFormat.CODABAR, BarcodeFormat.DATA_MATRIX, BarcodeFormat.QR_CODE,
            ],
        };

        const draw = (edge, rotation) => {
            const turned = rotation % 180 !== 0;
            const fit = Math.min(1, edge / Math.max(sw, sh));
            const canvas = document.createElement('canvas');
            canvas.width = Math.round((turned ? sh : sw) * fit);
            canvas.height = Math.round((turned ? sw : sh) * fit);
            const ctx = canvas.getContext('2d');
            ctx.imageSmoothingEnabled = true;
            ctx.translate(canvas.width / 2, canvas.height / 2);
            ctx.rotate((rotation * Math.PI) / 180);
            ctx.drawImage(img, -(sw * fit) / 2, -(sh * fit) / 2, sw * fit, sh * fit);
            return canvas;
        };

        const pass = (formats, edge, rotation, binarizer = 'hybrid') => {
            const started = performance.now();
            const canvas = draw(edge, rotation);
            const drawn = performance.now();
            let text = null;
            try {
                const hints = new Map();
                hints.set(DecodeHintType.POSSIBLE_FORMATS, formats);
                hints.set(DecodeHintType.TRY_HARDER, true);
                const luminance = new HTMLCanvasElementLuminanceSource(canvas);
                const bitmap = new BinaryBitmap(binarizer === 'histogram'
                    ? new GlobalHistogramBinarizer(luminance) : new HybridBinarizer(luminance));
                text = new MultiFormatReader().decode(bitmap, hints)?.getText?.() ?? null;
            } catch { /* most passes find nothing: that is the normal case */ }
            return { frame: drawn - started, decode: performance.now() - drawn, text };
        };

        pass(LISTS['code128 alone'], 640, 0);   // warm up

        const out = [];
        for (const [label, formats] of Object.entries(LISTS)) {
            for (const rotation of [0, 90]) {
                out.push({ label: `${label}, turned ${rotation}°`, ...pass(formats, 640, rotation) });
                out.push({ label: `${label}, turned ${rotation}°, full`, ...pass(formats, 1600, rotation) });
            }
        }
        return { size: `${sw}x${sh}`, out };
    }, dataUrlFor(name));

    console.log(`${name}  (${rows.size})${WANTED[name] ? `  — expects ${WANTED[name]}` : '  — pen-marked, nothing should read it'}`);
    for (const r of rows.out) {
        const read = r.text ? `  → ${r.text.slice(0, 24)}` : '';
        console.log(`   ${r.frame.toFixed(0).padStart(3)} ms frame + ${r.decode.toFixed(0).padStart(4)} ms decode = ${(r.frame + r.decode).toFixed(0).padStart(4)} ms  ${r.label.padEnd(34)}${read}`);
    }
    console.log('');
}

/* ── 2. the ladder itself ───────────────────────────────────────────────
   The real reader, look by look: the cost of each look and the look that
   produced the number. This is the claim the owner will judge — "does it read
   faster?" — measured rather than asserted. */
console.log('2. the live ladder, look by look (the reader the app ships)\n');

for (const name of photos) {
    const run = await page.evaluate(async (dataUrl) => {
        const img = new Image();
        img.src = dataUrl;
        await img.decode();
        const reader = LabelDecode.createLabelReader({ loadZxing: async () => window.ZXing });
        const looks = [];
        let hit = null;
        for (let i = 1; i <= 6 && !hit; i += 1) {
            const started = performance.now();
            const found = await reader.readLive(img);
            looks.push({ n: i, ms: performance.now() - started, tracking: found?.tracking ?? null, rotation: found?.rotation });
            if (found) hit = found;
        }
        return { looks, hit: hit ? { tracking: hit.tracking } : null, passes: LabelDecode.LIVE_PASSES.length };
    }, dataUrlFor(name));

    const total = run.looks.reduce((sum, look) => sum + look.ms, 0);
    const want = WANTED[name];
    const verdict = run.hit && want && run.hit.tracking === want
        ? `read on look ${run.looks.length}, ${total.toFixed(0)} ms of looking`
        : run.hit ? `wrong number ${run.hit.tracking}` : `nothing in 6 looks of ${run.passes}`;
    console.log(`${name.padEnd(20)} ${verdict}`);
    console.log(`   ${run.looks.map(l => `${l.n}:${l.ms.toFixed(0)}ms${l.tracking ? `→${l.tracking}` : ''}${l.rotation ? ` (${l.rotation}°)` : ''}`).join('  ')}`);
}

console.log(`\nThe ladder is ${(await page.evaluate(() => LabelDecode.LIVE_PASSES.length))} passes: Code 128 alone across four frames, then the other\n1D symbologies, then everything, then the two histogram rescues. The everyday carton\nis read on look 1; the sideways waybill on look 4, when the full frame comes round.\n`);

/* ── 3. and the frame, priced ───────────────────────────────────────────
   Kept because the obvious suspect was the canvas — creating one per pass,
   drawing a rotated image into it, reading its pixels back. It is 10 ms a pass,
   and `willReadFrequently` changes nothing: the time is in the decode, which is
   why the fix was the format list and the order, not the canvas. */
if (process.argv.includes('--frames')) {
    console.log('3. the frame, priced (create + draw / read pixels / decode, per pass)\n');
    for (const name of photos) {
        const rows = await page.evaluate(async (dataUrl) => {
            const { BinaryBitmap, HybridBinarizer, HTMLCanvasElementLuminanceSource, MultiFormatReader, DecodeHintType, BarcodeFormat } = window.ZXing;
            const img = new Image();
            img.src = dataUrl;
            await img.decode();
            const sw = img.naturalWidth, sh = img.naturalHeight;

            const once = (edge, rotation, mode) => {
                const started = performance.now();
                const turned = rotation % 180 !== 0;
                const fit = Math.min(1, edge / Math.max(sw, sh));
                const canvas = mode.reuse ? (mode.canvas || (mode.canvas = document.createElement('canvas'))) : document.createElement('canvas');
                const w = Math.round((turned ? sh : sw) * fit);
                const h = Math.round((turned ? sw : sh) * fit);
                if (canvas.width !== w || canvas.height !== h) { canvas.width = w; canvas.height = h; }
                const ctx = mode.frequent ? canvas.getContext('2d', { willReadFrequently: true }) : canvas.getContext('2d');
                ctx.setTransform(1, 0, 0, 1, 0, 0);
                ctx.clearRect(0, 0, w, h);
                ctx.imageSmoothingEnabled = true;
                ctx.translate(w / 2, h / 2);
                ctx.rotate((rotation * Math.PI) / 180);
                ctx.drawImage(img, -(sw * fit) / 2, -(sh * fit) / 2, sw * fit, sh * fit);
                const drawn = performance.now();
                const luminance = new HTMLCanvasElementLuminanceSource(canvas);
                const read = performance.now();
                try {
                    const hints = new Map();
                    hints.set(DecodeHintType.POSSIBLE_FORMATS, [BarcodeFormat.CODE_128, BarcodeFormat.CODE_39, BarcodeFormat.ITF, BarcodeFormat.EAN_13]);
                    hints.set(DecodeHintType.TRY_HARDER, true);
                    new MultiFormatReader().decode(new BinaryBitmap(new HybridBinarizer(luminance)), hints);
                } catch { /* timing probe */ }
                const decoded = performance.now();
                return { draw: drawn - started, read: read - drawn, decode: decoded - read, total: decoded - started };
            };

            once(640, 0, {});
            const out = [];
            for (const [label, mode] of [
                ['new canvas each pass', {}],
                ['new canvas, willReadFrequently', { frequent: true }],
                ['one reused canvas, willReadFrequently', { frequent: true, reuse: true }],
            ]) {
                const runs = [once(640, 0, mode), once(640, 90, mode), once(1000, 90, mode), once(1600, 90, mode)];
                const avg = key => runs.reduce((a, r) => a + r[key], 0) / runs.length;
                out.push({ label, draw: avg('draw'), read: avg('read'), decode: avg('decode'), total: avg('total') });
            }
            return out;
        }, dataUrlFor(name));

        console.log(`${name}`);
        for (const r of rows) console.log(`   ${r.label.padEnd(38)} ${r.draw.toFixed(0).padStart(3)} / ${r.read.toFixed(0).padStart(3)} / ${r.decode.toFixed(0).padStart(4)} / ${r.total.toFixed(0).padStart(4)} ms`);
        console.log('');
    }
}

await browser.close();
