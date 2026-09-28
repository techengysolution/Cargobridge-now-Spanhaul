/* Can a printed-digit reader, running on the device, read these labels?

   The barcode half of Feature 3 stops at a marker pen across the barcode
   (weixin-2708a). The number 8141301097411 is printed crisply just below it.
   This probe asks the question before any app code is written: does an
   on-device OCR read it, and at what cost?

   Node, for speed of iteration (the shipped module runs in the browser and is
   verified there by check-printed.mjs). Numbers expected are the ones printed
   on the cartons themselves.

     node ocr-probe.mjs
*/
import { createWorker } from 'tesseract.js';
import fs from 'node:fs';
import path from 'node:path';

const DIR = '/home/user/samples/receiving-20260927';
const LANG_PATH = '/home/user/spanhaul-code/node_modules/@tesseract.js-data/eng/4.0.0_best_int';
const CACHE = '/tmp/tess-cache';

const EXPECTED = {
    'scanned-01.jpg': '79026892298094',   // sideways in the photograph
    'scanned-05.jpg': '73722750131996',
    'weixin-2408a.jpg': '5156109739137',  // a QR carries this; the print is a ZTO number
    'weixin-2708a.jpg': '8141301097411',  // THE case: pen across the barcode
};

const photos = fs.readdirSync(DIR).filter(f => /\.jpe?g$/i.test(f)).sort();
fs.mkdirSync(CACHE, { recursive: true });

/* The characters these labels actually use: digits, letters, and the brackets,
   hyphens and slashes our own marks are written with. */
const WHITELIST = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ-()/';

function tokensFrom(text) {
    return text
        .split(/[^0-9A-Za-z\-()\/]+/)
        .map(t => t.trim())
        .filter(t => t.length >= 6);
}

const worker = await createWorker('eng', 1, {
    langPath: LANG_PATH,
    cachePath: CACHE,
    gzip: true,
    logger: () => {},
});

console.log('\nprinted-digit probe (on-device OCR, run in Node)\n');

for (const [mode, params] of [
    ['block, whitelist', { tessedit_pageseg_mode: '6', tessedit_char_whitelist: WHITELIST }],
    ['sparse, whitelist', { tessedit_pageseg_mode: '11', tessedit_char_whitelist: WHITELIST }],
    ['sparse, no whitelist', { tessedit_pageseg_mode: '11', tessedit_char_whitelist: '' }],
]) {
    await worker.setParameters(params);
    console.log(`── ${mode}`);

    for (const name of photos) {
        const want = EXPECTED[name];
        const started = Date.now();
        const { data } = await worker.recognize(path.join(DIR, name));
        const took = ((Date.now() - started) / 1000).toFixed(1);

        const tokens = tokensFrom(data.text);
        const found = want && tokens.some(t => t.replace(/\D/g, '') === want || t === want);
        const best = tokens.filter(t => /\d/.test(t)).slice(0, 6);

        console.log(`   ${name}  (${took}s, ${data.confidence ? data.confidence.toFixed(0) : '?'}% conf)`);
        console.log(`      ${want ? (found ? '✓ ' + want + ' read' : '✗ ' + want + ' NOT read') : '·'}`);
        if (best.length) console.log(`      tokens: ${best.join('  ')}`);
    }
    console.log('');
}

await worker.terminate();
