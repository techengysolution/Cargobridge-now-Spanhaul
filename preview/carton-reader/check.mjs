/* The carton reader, tested against the warehouse's own photographs.

   This does not re-implement the reader. It bundles the module the app uses —
   `resources/js/lib/labelDecode.js` — with the same bundler the app builds with,
   drops it into a real browser beside @zxing/library (the library the app falls
   back to on a phone without a native detector), and runs it against the
   owner's photographs from the China warehouse.

   The numbers expected are the ones a person read off those photographs:
   printed under the barcode, on the label itself.

     node check.mjs                    # the samples
     node check.mjs path/to/dir
*/
import puppeteer from 'puppeteer';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { execFileSync } from 'node:child_process';

const here = path.dirname(fileURLToPath(import.meta.url));
const repo = path.resolve(here, '../..');

const sampleDir = process.argv[2] || '/home/user/samples/receiving-20260927';
const ZXING = path.join(repo, 'node_modules/@zxing/library/umd/index.min.js');

/* What each photograph must yield. A label can be photographed any way up, so
   the reader is expected to find the number that is PRINTED ON THAT CARTON.
   The marked-up failures (a pen across the barcode) are expected to fall
   through to the printed-digit reader; they are listed, not excused. */
const EXPECTED = {
    'scanned-01.jpg': { number: '79026892298094', note: 'label photographed sideways' },
    'scanned-05.jpg': { number: '73722750131996', note: 'two labels in one frame' },
    'weixin-2408a.jpg': null,
    'weixin-2708a.jpg': null,
};

// ── Bundle the app's own reader, the way the app builds it.
const bundlePath = path.join(here, '.labelDecode.bundle.js');
execFileSync(path.join(repo, 'node_modules/.bin/esbuild'), [
    path.join(repo, 'resources/js/lib/labelDecode.js'),
    '--bundle', '--format=iife', '--global-name=LabelDecode',
    `--outfile=${bundlePath}`, '--log-level=error',
]);
const bundle = fs.readFileSync(bundlePath, 'utf8');
fs.unlinkSync(bundlePath);

const photos = fs.readdirSync(sampleDir).filter(f => /\.(jpe?g|png)$/i.test(f)).sort();
if (!photos.length) { console.error(`no photographs in ${sampleDir}`); process.exit(2); }

const browser = await puppeteer.launch({ args: ['--no-sandbox', '--disable-dev-shm-usage'] });
const page = await browser.newPage();
await page.setViewport({ width: 1280, height: 900 });
await page.setContent('<!doctype html><html><body></body></html>');
await page.addScriptTag({ path: ZXING });
await page.addScriptTag({ content: bundle });

const hasNativeDetector = await page.evaluate(() => 'BarcodeDetector' in window);

console.log(`\nthe carton reader, against real receiving photographs`);
console.log(`reader: resources/js/lib/labelDecode.js (bundled as the app builds it)`);
console.log(`device detector in this browser: ${hasNativeDetector}  (an Android phone has one; this desktop does not)`);
console.log(`photographs: ${photos.length} from ${sampleDir}\n`);

let passed = 0;
let expected = 0;

for (const name of photos) {
    const bytes = fs.readFileSync(path.join(sampleDir, name));
    const dataUrl = `data:image/jpeg;base64,${bytes.toString('base64')}`;
    const want = EXPECTED[name];

    const started = Date.now();
    const result = await page.evaluate(async (dataUrl) => {
        const img = new Image();
        img.src = dataUrl;
        await img.decode();
        const reader = LabelDecode.createLabelReader({
            loadZxing: async () => window.ZXing,
        });
        const hit = await reader.read(img);
        if (!hit) return null;
        return { tracking: hit.tracking, method: hit.method, rotation: hit.rotation, scale: hit.scale, alt: (hit.alt || []).map(a => a.tracking) };
    }, dataUrl);
    const took = ((Date.now() - started) / 1000).toFixed(1);

    console.log(`${name}  — ${want ? want.note : 'marked-up label (pen across the barcode)'}`);

    if (want) expected += 1;

    if (!result) {
        console.log(`    read nothing                    (${took}s)`);
        if (want) console.log(`    ✗ expected ${want.number}`);
        else console.log(`    · the pen across the barcode beats the barcode reader — this is the case for the printed-digit reader`);
    } else {
        const correct = want && result.tracking === want.number;
        if (correct) passed += 1;
        console.log(`    read ${result.tracking}                    (${took}s)`);
        console.log(`        via ${result.method}, turned ${result.rotation}°, ${result.scale}x${result.alt.length ? `, also saw ${result.alt.join(', ')}` : ''}`);
        if (want) console.log(correct ? '    ✓ the number printed on this carton' : `    ✗ expected ${want.number}`);
    }
    console.log('');
}

console.log(`${passed}/${expected} photographs whose number is legible to a barcode reader were read correctly\n`);

await browser.close();
process.exit(passed >= 2 ? 0 : 1);
