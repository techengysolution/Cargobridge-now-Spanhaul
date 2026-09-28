/* The printed-digit reader, tested against the warehouse's own photographs.

   Same discipline as the barcode half: this does not re-implement the reader.
   It bundles the module the app uses — `resources/js/lib/labelDigits.js` — with
   the bundler the app builds with, puts it in a real browser beside the same
   assets a phone fetches (from our own origin, never a CDN), and runs it against
   the owner's photographs.

   The test that matters is weixin-2708a: a marker pen is scrawled across its
   barcode, the barcode reader reads nothing, and 8141301097411 is printed
   crisply underneath. That is the case this whole half of the feature exists
   for. The other photographs are here to prove the reader does not invent a
   number where there is none — a near-miss on a label is worse than a blank.

     node check-printed.mjs
*/
import puppeteer from 'puppeteer';
import http from 'node:http';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { execFileSync } from 'node:child_process';

const here = path.dirname(fileURLToPath(import.meta.url));
const repo = path.resolve(here, '../..');
const OCR_DIR = path.join(repo, 'public/build/ocr/v1');
const SAMPLE_DIR = '/home/user/samples/receiving-20260927';

/* What the reader is expected to do with each photograph.
   `confident` means two passes agreed, which is what the app fills in.
   `accept` lists numbers that would also be defensible — a label can genuinely
   carry more than one number. Anything outside `accept` that comes back as a
   confident read is a FALSE READ, and fails this run: that is the failure mode
   that costs the warehouse money (a package filed under the wrong number). */
const EXPECTED = {
    'weixin-2708a.jpg': {
        why: 'pen across the barcode — the case this exists for',
        must: 'fill',            // the print is crisp and clear; this must work
        want: '8141301097411',
    },
    'scanned-05.jpg': {
        why: 'upright, two labels in one frame — a noisy photograph',
        must: 'never wrong',     // filling is optional; being wrong is not
        want: '73722750131996',
    },
    'scanned-01.jpg': {
        why: 'photographed sideways — where a near-miss lurks (one digit out)',
        must: 'never wrong',
        want: '79026892298094',
    },
    'weixin-2408a.jpg': {
        why: 'its number is in a QR code, not printed',
        must: 'fill nothing',
        want: null,
    },
};

/* The rule this file enforces, in one line: a number filled in on the reader's
   own authority must be the number printed on the carton — or there must be no
   number at all. "Fills nothing" is a pass wherever filling is optional, because
   the receiver can read the label in the photograph and tap a candidate; a wrong
   number filed silently is the failure that costs money. */

// ── Ship gate, before anything else (see the note in check.mjs: the barcode
//    half shipped once with the reader absent from the bundle the phone loads).
const assetsDir = path.join(repo, 'public/build/assets');
const chunks = fs.readdirSync(assetsDir).filter(f => f.endsWith('.js'));
const read = f => fs.readFileSync(path.join(assetsDir, f), 'utf8');
const scannerChunk = chunks.find(f => read(f).includes('Scan courier label'));
const printedChunk = chunks.find(f => read(f).includes('tessedit_pageseg_mode'));

console.log('\nprinted-digit reader — against real receiving photographs\n');
console.log('ship gate');
if (!scannerChunk) { console.log('  ✗ no built chunk carries the scanner — run `npm run build`'); process.exit(1); }
if (!printedChunk) {
    console.log('  ✗ the printed reader is NOT in the built bundle — the test below would be\n' +
                '    testing code no phone receives. Run `npm run build`.');
    process.exit(1);
}
console.log(`  ✓ scanner and printed reader both ship (${scannerChunk} / ${printedChunk})`);

if (!fs.existsSync(OCR_DIR)) {
    console.log(`  ✗ missing ${OCR_DIR} — run: node tools/copy-ocr-assets.mjs`);
    process.exit(1);
}

// ── Bundle the app's own readers, as the app builds them.
const bundle = (entry, global) => {
    const out = path.join(here, `.${global}.bundle.js`);
    execFileSync(path.join(repo, 'node_modules/.bin/esbuild'), [
        path.join(repo, entry), '--bundle', '--format=iife', `--global-name=${global}`,
        `--outfile=${out}`, '--log-level=error',
    ]);
    const code = fs.readFileSync(out, 'utf8');
    fs.unlinkSync(out);
    return code;
};
const digitsBundle = bundle('resources/js/lib/labelDigits.js', 'LabelDigits');
const tesseractBundle = bundle('node_modules/tesseract.js/dist/tesseract.esm.min.js', 'TesseractLib');

// ── A tiny static server standing in for the deployed webroot.
const server = http.createServer((req, res) => {
    const url = decodeURIComponent(req.url.split('?')[0]);
    if (url === '/') {
        res.writeHead(200, { 'content-type': 'text/html' });
        return res.end('<!doctype html><html><body></body></html>');
    }
    const file = url.startsWith('/ocr/') ? path.join(OCR_DIR, url.replace('/ocr/', ''))
        : url.startsWith('/samples/') ? path.join(SAMPLE_DIR, url.replace('/samples/', ''))
        : null;
    if (!file) { res.writeHead(404); return res.end(); }
    fs.readFile(file, (err, body) => {
        if (err) { res.writeHead(404); return res.end('not found'); }
        res.writeHead(200, {
            'content-type': file.endsWith('.gz') ? 'application/gzip' : file.endsWith('.jpg') ? 'image/jpeg' : 'text/javascript',
            'content-length': body.length,
        });
        res.end(body);
    });
});
await new Promise(r => server.listen(0, '127.0.0.1', r));
const base = `http://127.0.0.1:${server.address().port}`;

const browser = await puppeteer.launch({ args: ['--no-sandbox', '--disable-dev-shm-usage'] });
const page = await browser.newPage();
await page.setViewport({ width: 390, height: 844, isMobile: true, hasTouch: true });

const fetched = [];
page.on('response', res => {
    const headers = res.headers();
    if (res.url().startsWith(base) && headers['content-length']) fetched.push([res.url().replace(base, ''), Number(headers['content-length'])]);
});

await page.goto(`${base}/`);
await page.addScriptTag({ content: tesseractBundle });
await page.addScriptTag({ content: digitsBundle });

console.log('\nreading');

let failures = 0;

/* One reader for the whole run, exactly as a session has one: the worker and the
   model are fetched once and then reused, which is also what makes the download
   figure below the real first-use cost rather than four of them. */
await page.evaluate(async () => {
    window.__reader = window.LabelDigits.createPrintedReader({
        loadTesseract: async () => window.TesseractLib.default || window.TesseractLib,
        base: '/ocr',
    });
});

for (const [name, want] of Object.entries(EXPECTED)) {
    const bytes = fs.readFileSync(path.join(SAMPLE_DIR, name));
    const dataUrl = `data:image/jpeg;base64,${bytes.toString('base64')}`;

    const started = Date.now();
    const result = await page.evaluate(async (dataUrl) => {
        const img = new Image();
        img.src = dataUrl;
        await img.decode();
        const outcome = await window.__reader.read(img);
        return {
            confident: outcome.confident,
            candidates: outcome.candidates.map(c => ({ tracking: c.tracking, votes: c.votes, confidence: c.confidence })),
            passes: outcome.passes,
        };
    }, dataUrl);
    const seconds = ((Date.now() - started) / 1000).toFixed(1);

    const got = result.confident;
    const wrong = Boolean(got) && got !== want.want;
    const ok = want.must === 'fill' ? got === want.want
        : want.must === 'fill nothing' ? got === null
        : !wrong;                                    // never wrong: fill or stay silent
    if (!ok) failures += 1;

    console.log(`\n  ${name}  — ${want.why}`);
    console.log(`     ${seconds}s, ${result.passes} pass(es)`);
    console.log(`     filled in: ${got || 'nothing'}`);
    if (result.candidates.length) {
        console.log(`     offered to the receiver: ${result.candidates.slice(0, 4).map(c => `${c.tracking} (${c.votes}× / ${c.confidence}%)`).join(', ')}`);
    }
    if (ok) console.log(got ? '     ✓ the number printed on this carton' : '     ✓ nothing filled in — the receiver chooses');
    else console.log(`     ✗ ${want.must === 'fill' ? 'expected ' + want.want : 'a wrong number was filled in'}`);
}

const total = fetched.reduce((sum, [, n]) => sum + n, 0);
console.log('\nwhat the browser fetched (the first fetch of each is what a phone pays, once):');
for (const [url, n] of fetched) console.log(`   ${(n / 1048576).toFixed(2)} MB  ${url}`);
console.log(`   total ${(total / 1048576).toFixed(1)} MB — every byte from our own origin, none from a CDN`);

console.log(failures === 0
    ? `\n${Object.keys(EXPECTED).length}/${Object.keys(EXPECTED).length} photographs behaved correctly\n`
    : `\n${failures} of ${Object.keys(EXPECTED).length} photographs misbehaved\n`);

await browser.close();
server.close();
process.exit(failures === 0 ? 0 : 1);
