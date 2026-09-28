/* The printed reader, on the live site, with the live assets.

   The harness beside this one proves the reader works with assets served from a
   test server. This proves the DEPLOYED ones work: it opens the real staff
   address, loads the printed reader's engine from `freight.techengysolutions.com`
   itself (the same paths the app asks for), and reads the owner's pen-marked
   carton. If the deploy dropped the assets, or a web server served them with a
   type the browser will not run, this fails — and nothing else would notice,
   because the phone only finds out when a receiver is standing at a carton.

     node live.mjs                                   # freight, the pen-marked carton
     node live.mjs https://control.example/ photo.jpg

   Live checks are opt-in by design: this one is run deliberately, not as part of
   the offline suite.
*/
import puppeteer from 'puppeteer';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { execFileSync } from 'node:child_process';

const here = path.dirname(fileURLToPath(import.meta.url));
const repo = path.resolve(here, '../..');

const origin = (process.argv[2] || 'https://freight.techengysolutions.com').replace(/\/$/, '');
const photo = process.argv[3] || '/home/user/samples/receiving-20260927/weixin-2708a.jpg';
const expected = process.argv[4] || '8141301097411';

const bundle = (entry, global) => {
    const out = path.join(here, `.${global}.live.js`);
    execFileSync(path.join(repo, 'node_modules/.bin/esbuild'), [
        path.join(repo, entry), '--bundle', '--format=iife', `--global-name=${global}`,
        `--outfile=${out}`, '--log-level=error',
    ]);
    const code = fs.readFileSync(out, 'utf8');
    fs.unlinkSync(out);
    return code;
};

const browser = await puppeteer.launch({ args: ['--no-sandbox', '--disable-dev-shm-usage'] });
const page = await browser.newPage();

const fetched = [];
page.on('response', res => {
    if (!res.url().startsWith(origin)) return;
    const length = Number(res.headers()['content-length'] || 0);
    if (length) fetched.push([res.url().replace(origin, ''), res.status(), res.headers()['content-type'] || '', length]);
});

console.log(`\nprinted reader — live check\norigin: ${origin}\nphoto:  ${photo} (expecting ${expected})\n`);

await page.goto(`${origin}/login`, { waitUntil: 'domcontentloaded', timeout: 60000 });
await page.addScriptTag({ content: bundle('node_modules/tesseract.js/dist/tesseract.esm.min.js', 'TesseractLib') });
await page.addScriptTag({ content: bundle('resources/js/lib/labelDigits.js', 'LabelDigits') });

const dataUrl = `data:image/jpeg;base64,${fs.readFileSync(photo).toString('base64')}`;
const started = Date.now();

const result = await page.evaluate(async (dataUrl) => {
    const img = new Image();
    img.src = dataUrl;
    await img.decode();
    // The paths the shipped component asks for, from the app's own origin.
    const reader = window.LabelDigits.createPrintedReader({
        loadTesseract: async () => window.TesseractLib.default || window.TesseractLib,
        base: '/build/ocr/v1',
    });
    const outcome = await reader.read(img);
    return { confident: outcome.confident, passes: outcome.passes, candidates: outcome.candidates.slice(0, 3).map(c => `${c.tracking} (${c.votes}× / ${c.confidence}%)`) };
}, dataUrl);

const seconds = ((Date.now() - started) / 1000).toFixed(1);

console.log(`result: ${result.confident || 'nothing'}  (${seconds}s, ${result.passes} passes)`);
if (result.candidates.length) console.log(`offered: ${result.candidates.join(', ')}`);
console.log('\nassets fetched from the live site:');
for (const [url, status, type, length] of fetched) console.log(`   ${String(length).padStart(8)} B  ${status}  ${type.padEnd(24)} ${url}`);

const ok = result.confident === expected;
console.log(ok
    ? `\n✓ the deployed reader read ${expected} off a pen-marked carton, using assets from ${origin}\n`
    : `\n✗ expected ${expected}, got ${result.confident || 'nothing'}\n`);

await browser.close();
process.exit(ok ? 0 : 1);
