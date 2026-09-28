/* Put the printed reader's assets where the deploy can reach them.

   The app ships its own copy of the printed-digit reader: the library, the
   worker that runs it off the main thread, the WebAssembly core that does the
   arithmetic, and the trained data for the alphabet these labels use. Nothing
   is fetched from a CDN — the reading happens on the phone, and a warehouse
   connection must not depend on a third party being reachable.

   They live under public/build/ because that is one of the three directories
   the deploy syncs into each webroot (with public/fonts and public/images).
   The directory carries a version, v1, so a future change to any of these
   files can never be served stale from a phone's cache.

     node tools/copy-ocr-assets.mjs
*/
import fs from 'node:fs';
import path from 'node:path';

const repo = path.resolve(path.dirname(new URL(import.meta.url).pathname), '..');
const from = name => path.join(repo, 'node_modules', name);
const to = path.join(repo, 'public/build/ocr/v1');

if (!fs.existsSync(from('tesseract.js')) || !fs.existsSync(from('tesseract.js-core'))) {
    console.error('tesseract.js is not installed — run npm ci');
    process.exit(1);
}

fs.mkdirSync(to, { recursive: true });

/* Four files, and the app fetches only three of them on any one phone.

   The library itself is bundled into the app's own JavaScript, so the only
   things that must be fetched are the worker, one WebAssembly core, and the
   trained data. Both cores are kept because a phone decides which one it can
   run: the relaxed-SIMD core is roughly twice as fast and only newer devices
   have it, and the plain LSTM core runs everywhere. Putting only the fast one
   here would leave an older warehouse phone unable to read at all. Only one of
   them is ever downloaded by a given device — the app tries the fast core and
   falls back to the universal one. */
const files = [
    [from('tesseract.js/dist/worker.min.js'), 'worker.min.js'],
    [from('tesseract.js-core/tesseract-core-relaxedsimd-lstm.wasm.js'), 'tesseract-core-relaxedsimd-lstm.wasm.js'],
    [from('tesseract.js-core/tesseract-core-lstm.wasm.js'), 'tesseract-core-lstm.wasm.js'],
    [from('@tesseract.js-data/eng/4.0.0_best_int/eng.traineddata.gz'), 'eng.traineddata.gz'],
];

let total = 0;
for (const [src, name] of files) {
    if (!fs.existsSync(src)) {
        console.error(`missing ${src}`);
        process.exit(1);
    }
    fs.copyFileSync(src, path.join(to, name));
    const size = fs.statSync(path.join(to, name)).size;
    total += size;
    console.log(`   ${(size / 1048576).toFixed(2)} MB  ${name}`);
}
console.log(`printed reader assets → public/build/ocr/v1  (${(total / 1048576).toFixed(1)} MB total)`);
