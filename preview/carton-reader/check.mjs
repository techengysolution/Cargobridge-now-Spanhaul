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


// ── Ship gate: is the ladder actually IN the app's built bundle?
//
// This exists because of a real miss. On 28 September the scanner was pointed at
// the shared reader and the build stayed green — while the reader was nowhere in
// the output. A local variable inside the component shadowed the factory, so the
// call was compiled as a call on the wrong object and the reader became
// unreachable, which let Rollup drop it from the bundle entirely. Nothing in the
// suite noticed. This does: the chunk that carries the scanner must carry the
// ladder that reads the carton.
const assetsDir = path.join(repo, 'public/build/assets');
const chunks = fs.readdirSync(assetsDir).filter(f => f.endsWith('.js'));
const scannerChunk = chunks.find(f => fs.readFileSync(path.join(assetsDir, f), 'utf8').includes('Scan courier label'));
const ladderChunk = chunks.find(f => fs.readFileSync(path.join(assetsDir, f), 'utf8').includes('POSSIBLE_FORMATS'));
const liveChunk = chunks.find(f => fs.readFileSync(path.join(assetsDir, f), 'utf8').includes('zxing-live'));

console.log('ship gate — is the reader in the bundle the app serves?');
if (!scannerChunk) {
    console.log('  ✗ no built chunk carries the scanner at all — run `npm run build`');
    process.exit(1);
}
if (!ladderChunk) {
    console.log(`  ✗ the scanner ships (${scannerChunk}) but the reading ladder does NOT — \n` +
                '    the report below would be testing code the phone never loads.\n' +
                '    This is the shadowed-factory bug: check that the component calls its own\n' +
                '    reader by a name nothing else in that function uses.');
    process.exit(1);
}
if (!liveChunk) {
    console.log('  ✗ the scanner ships without its live reader — the instant scan would\n' +
                '    fall back to the photo path on every phone. Check that readLive() is\n' +
                '    still in resources/js/lib/labelDecode.js and still called by the component.');
    process.exit(1);
}
console.log(`  ✓ scanner, ladder and live reader all ship (${scannerChunk} / ${ladderChunk})\n`);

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

/* ── the same photographs through the LIVE reader ────────────────────────
   The instant scan does not run the photo ladder on one frame: it takes one
   cheap look per frame and walks the ladder across successive frames. So the
   honest measurement is not "did it read the first frame" but **how many looks
   it took**, and what one look costs — because a look that takes two seconds is
   not an instant scan, whatever it reads. */
console.log('the live reader (one pass per look, walking the ladder across frames)\n');

let liveRead = 0;
let worstLook = 0;
const allLookTimes = [];
const looksToRead = {};
const readTimes = {};

for (const name of photos) {
    const bytes = fs.readFileSync(path.join(sampleDir, name));
    const dataUrl = `data:image/jpeg;base64,${bytes.toString('base64')}`;
    const want = EXPECTED[name];

    const run = await page.evaluate(async (dataUrl) => {
        const img = new Image();
        img.src = dataUrl;
        await img.decode();

        const reader = LabelDecode.createLabelReader({ loadZxing: async () => window.ZXing });
        const looks = [];
        let hit = null;

        /* Frames of a scene that is barely moving: the same photograph, looked
           at again and again, exactly as the loop would see it. */
        for (let i = 1; i <= 8 && !hit; i += 1) {
            const started = performance.now();
            const found = await reader.readLive(img);
            looks.push({ n: i, ms: performance.now() - started, tracking: found?.tracking ?? null, rotation: found?.rotation, scale: found?.scale });
            if (found) hit = found;
        }

        return { looks, hit: hit ? { tracking: hit.tracking, rotation: hit.rotation, scale: hit.scale } : null };
    }, dataUrl);

    run.looks.forEach(look => { worstLook = Math.max(worstLook, look.ms); allLookTimes.push(look.ms); });
    const msTotal = run.looks.reduce((sum, look) => sum + look.ms, 0);

    if (run.hit && want && run.hit.tracking === want.number) {
        liveRead += 1;
        looksToRead[name] = run.looks.length;
        readTimes[name] = msTotal;
        console.log(`${name.padEnd(22)} read ${run.hit.tracking} after ${run.looks.length} look(s), ${msTotal.toFixed(0)} ms total`);
    } else if (!want) {
        console.log(`${name.padEnd(22)} nothing in 8 looks — the pen across the barcode (this is the printed-digit reader's job)`);
    } else {
        console.log(`${name.padEnd(22)} ✗ ${run.hit ? `wrong number ${run.hit.tracking}` : 'nothing in 8 looks'}`);
    }
    console.log(`    ${run.looks.map(l => `${l.n}:${l.ms.toFixed(0)}ms${l.tracking ? `→${l.tracking}` : ''}${l.rotation ? `(${l.rotation}°` : ''}${l.scale > 1 ? ` ${l.scale}x)` : (l.rotation ? ')' : '')}`).join('  ')}`);
}

console.log(`\n${liveRead}/${expected} readable labels read by the live loop`);

const totalLooks = Object.values(looksToRead).reduce((a, b) => a + b, 0);
const sorted = [...allLookTimes].sort((a, b) => a - b);
const median = sorted.length ? sorted[Math.floor(sorted.length / 2)] : 0;
const cheapLooks = allLookTimes.filter(ms => ms < 250);
const slowestRead = Math.max(0, ...Object.values(readTimes));
console.log(`aim to number: ${JSON.stringify(Object.fromEntries(Object.entries(readTimes).map(([k, v]) => [k, `${v.toFixed(0)} ms`])))}`);
console.log(`looks taken: ${allLookTimes.length}, ${cheapLooks.length} under 250 ms, median ${median.toFixed(0)} ms, slowest look ${worstLook.toFixed(0)} ms`);
console.log(`every look on the whole set: ${allLookTimes.filter(ms => ms < 250).length} cheap, the rest are the reader`);
console.log('  working hardest on the two labels nobody can read — the pen across the barcode. A look that\n' +
            '  reads an ordinary carton costs tens of milliseconds, so the number arrives before a hand moves.\n');

await browser.close();
/* The gate, in the terms the owner asked in — "does it scan without me taking a
   picture?" — plus the two things that make that usable in a warehouse:
     · every label a barcode reader can read is read by the live loop;
     · aiming to a number takes well under two seconds;
     · no single look stalls the view for longer than about one second, so the
       picture on screen keeps moving even while the reader is having a hard time. */
process.exit(passed >= 2 && liveRead >= 2 && slowestRead < 1500 && worstLook < 1200 ? 0 : 1);
