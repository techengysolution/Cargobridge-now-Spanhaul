/* The printed reader, in a real browser, with the assets a phone would fetch.

   Before writing the shipped module this answers three things the Node probe
   could not:
     1. do tesseract.js, its worker, its WebAssembly core and the trained data
        all load from OUR OWN origin (nothing fetched from a CDN — the whole
        point is that the photo never leaves the phone and the reader works on
        a warehouse connection with no third party in the path);
     2. how many bytes does the first use actually cost, and how long does it
        take;
     3. does the browser read 8141301097411 off weixin-2708a the way Node did.

     node ocr-browser-probe.mjs
*/
import puppeteer from 'puppeteer';
import http from 'node:http';
import fs from 'node:fs';
import path from 'node:path';

const repo = '/home/user/spanhaul-code';
const OCR_DIR = path.join(repo, 'public/build/ocr/v1');
const SAMPLES = '/home/user/samples/receiving-20260927';

if (!fs.existsSync(OCR_DIR)) {
    console.error(`missing ${OCR_DIR} — run: node tools/copy-ocr-assets.mjs`);
    process.exit(2);
}

// ── A tiny static server standing in for the deployed webroot.
const server = http.createServer((req, res) => {
    const url = decodeURIComponent(req.url.split('?')[0]);
    const file = url.startsWith('/ocr/')
        ? path.join(OCR_DIR, url.replace('/ocr/', ''))
        : url.startsWith('/probe/')
            ? path.join('/tmp', url.replace('/probe/', ''))
        : url.startsWith('/samples/')
            ? path.join(SAMPLES, url.replace('/samples/', ''))
            : path.join(repo, 'public', url);
    fs.readFile(file, (err, body) => {
        if (err) { res.writeHead(404); return res.end('not found'); }
        const type = file.endsWith('.wasm') ? 'application/wasm'
            : file.endsWith('.gz') ? 'application/gzip'
            : file.endsWith('.js') ? 'text/javascript'
            : file.endsWith('.jpg') ? 'image/jpeg' : 'application/octet-stream';
        res.writeHead(200, { 'content-type': type, 'cache-control': 'no-cache' });
        res.end(body);
    });
});
await new Promise(r => server.listen(0, '127.0.0.1', r));
const port = server.address().port;

const browser = await puppeteer.launch({ args: ['--no-sandbox', '--disable-dev-shm-usage'] });
const page = await browser.newPage();

// ── Every byte the browser fetches, so the first-use cost is a measured number.
const fetches = [];
page.on('response', async (res) => {
    const url = res.url();
    if (!url.startsWith(`http://127.0.0.1:${port}`)) return;
    try { fetches.push({ url: url.replace(`http://127.0.0.1:${port}`, ''), bytes: Number(res.headers()['content-length'] || 0) }); }
    catch { /* body gone */ }
});

await page.goto(`http://127.0.0.1:${port}/`).catch(() => {});
await page.setContent('<!doctype html><html><body></body></html>');
await page.addScriptTag({ url: `/probe/tesseract-probe.js` });

console.log('\nprinted reader — browser probe\n');
console.log('api present:', await page.evaluate(() => Object.keys(window.Tesseract || {}).slice(0, 6).join(',') || typeof Tesseract));

const started = Date.now();
const result = await page.evaluate(async () => {
    const lib = window.Tesseract.default || window.Tesseract;
    const worker = await lib.createWorker('eng', 1, {
        workerPath: '/ocr/worker.min.js',
        corePath: '/ocr/tesseract-core-relaxedsimd-lstm.wasm.js',
        langPath: '/ocr',
        gzip: true,
        logger: () => {},
    });
    await worker.setParameters({
        tessedit_pageseg_mode: '11',
        tessedit_char_whitelist: '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ-()/',
    });

    const img = new Image();
    img.src = '/samples/weixin-2708a.jpg';
    await img.decode();

    const canvas = document.createElement('canvas');
    const scale = Math.min(1, 1400 / Math.max(img.naturalWidth, img.naturalHeight));
    canvas.width = Math.round(img.naturalWidth * scale);
    canvas.height = Math.round(img.naturalHeight * scale);
    canvas.getContext('2d').drawImage(img, 0, 0, canvas.width, canvas.height);

    const { data } = await worker.recognize(canvas, {}, { text: true, blocks: true });

    const words = [];
    for (const block of data.blocks || [])
        for (const para of block.paragraphs || [])
            for (const line of para.lines || [])
                for (const word of line.words || [])
                    if ((word.text || '').trim().length >= 8) words.push({ text: word.text.trim(), confidence: Math.round(word.confidence) });

    await worker.terminate();
    return { words, width: img.naturalWidth, height: img.naturalHeight };
});
const seconds = ((Date.now() - started) / 1000).toFixed(1);

const total = fetches.reduce((sum, f) => sum + f.bytes, 0);
console.log(`first use: ${(total / 1048576).toFixed(1)} MB over ${fetches.length} requests, ${seconds}s\n`);
for (const f of fetches) console.log(`   ${(f.bytes / 1048576).toFixed(2)} MB  ${f.url}`);

console.log('\nwords with 8+ characters:');
for (const w of result.words) console.log(`   ${String(w.confidence).padStart(3)}%  ${w.text}`);
const hit = result.words.find(w => w.text.replace(/\D/g, '') === '8141301097411');
console.log(hit ? `\n✓ 8141301097411 read in the browser at ${hit.confidence}%` : '\n✗ 8141301097411 NOT read in the browser');

await browser.close();
server.close();
