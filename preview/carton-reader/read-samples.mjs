/* Does the carton reader actually read a carton?

   The reader exists in the app (native BarcodeDetector, then @zxing/library,
   both on the device), but it has never been put in front of a real courier
   waybill. These are the owner's own photographs from the warehouse — the same
   files kept in samples/receiving-20260927 — and this harness runs the SAME
   library the app falls back to, in a real browser, against every one of them.

   It reports, per photograph: every barcode the library finds, its format, and
   whether the digits match the numbers a person read off those same photos
   (73722750131996, 79026892298094, 8141301097411).

     node read-samples.mjs                 # the samples
     node read-samples.mjs path/to/dir     # any directory of photos
*/
import puppeteer from 'puppeteer';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const here = path.dirname(fileURLToPath(import.meta.url));
const sampleDir = process.argv[2] || '/home/user/samples/receiving-20260927';
const ZXING = '/home/user/spanhaul-code/node_modules/@zxing/library/umd/index.min.js';

// Numbers a person read off these photographs when they arrived.
const KNOWN = ['73722750131996', '79026892298094', '8141301097411'];

const photos = fs.readdirSync(sampleDir).filter(f => /\.(jpe?g|png)$/i.test(f)).sort();
if (!photos.length) { console.error(`no photos in ${sampleDir}`); process.exit(2); }

const browser = await puppeteer.launch({ args: ['--no-sandbox', '--disable-dev-shm-usage'] });
const page = await browser.newPage();
await page.setViewport({ width: 1280, height: 900 });
await page.setContent('<!doctype html><html><body></body></html>');
await page.addScriptTag({ path: ZXING });

const nativeDetector = await page.evaluate(() => 'BarcodeDetector' in window);

console.log(`\ncarton reader — a real photо test`);
console.log(`browser offers its own detector here: ${nativeDetector}  (Android does; desktop Linux does not)`);
console.log(`photos: ${photos.length} from ${sampleDir}\n`);

let read = 0;
let matched = 0;

for (const name of photos) {
    const bytes = fs.readFileSync(path.join(sampleDir, name));
    const dataUrl = `data:image/jpeg;base64,${bytes.toString('base64')}`;

    const outcome = await page.evaluate(async (dataUrl) => {
        const img = new Image();
        img.src = dataUrl;
        await img.decode();

        const found = [];
        const add = (raw, format, how) => {
            const digits = String(raw || '').replace(/\D/g, '');
            if (digits.length >= 8) found.push({ raw: String(raw), digits, format, how });
        };

        // 1. The browser's own detector, when the device has one.
        if ('BarcodeDetector' in window) {
            try {
                const det = new window.BarcodeDetector();
                for (const bc of await det.detect(img)) add(bc.rawValue, bc.format, 'device');
            } catch (e) { /* not available on this build */ }
        }

        // 2. The library the app falls back to, exactly as the app calls it.
        try {
            const { BrowserMultiFormatReader } = window.ZXing;
            const reader = new BrowserMultiFormatReader();
            const result = await reader.decodeFromImageElement(img);
            if (result) add(result.getText(), String(result.getBarcodeFormat()), 'library');
        } catch (e) { /* nothing found in the whole frame */ }

        // 3. The same library, told to work harder: courier waybills are small
        //    in a phone photo, and TRY_HARDER is what the option is for.
        try {
            const { MultiFormatReader, DecodeHintType, BarcodeFormat, BinaryBitmap, HybridBinarizer, HTMLCanvasElementLuminanceSource } = window.ZXing;
            const canvas = document.createElement('canvas');
            canvas.width = img.naturalWidth;
            canvas.height = img.naturalHeight;
            canvas.getContext('2d').drawImage(img, 0, 0);
            const hints = new Map();
            hints.set(DecodeHintType.TRY_HARDER, true);
            hints.set(DecodeHintType.POSSIBLE_FORMATS, [
                BarcodeFormat.CODE_128, BarcodeFormat.CODE_39, BarcodeFormat.CODE_93,
                BarcodeFormat.ITF, BarcodeFormat.EAN_13, BarcodeFormat.EAN_8,
                BarcodeFormat.UPC_A, BarcodeFormat.DATA_MATRIX, BarcodeFormat.QR_CODE,
            ]);
            const source = new HTMLCanvasElementLuminanceSource(canvas);
            const bitmap = new BinaryBitmap(new HybridBinarizer(source));
            const hard = new MultiFormatReader();
            const result = hard.decode(bitmap, hints);
            if (result) add(result.getText(), String(result.getBarcodeFormat()), 'library-harder');
        } catch (e) { /* nothing found */ }

        // 4. And once more on a version scaled up 2x, which is what a phone photo
        //    of a small waybill barcode usually needs.
        try {
            const { MultiFormatReader, DecodeHintType, BarcodeFormat, BinaryBitmap, HybridBinarizer, HTMLCanvasElementLuminanceSource } = window.ZXing;
            const big = document.createElement('canvas');
            big.width = img.naturalWidth * 2;
            big.height = img.naturalHeight * 2;
            const ctx = big.getContext('2d');
            ctx.imageSmoothingEnabled = true;
            ctx.drawImage(img, 0, 0, big.width, big.height);
            const hints = new Map();
            hints.set(DecodeHintType.TRY_HARDER, true);
            hints.set(DecodeHintType.POSSIBLE_FORMATS, [
                BarcodeFormat.CODE_128, BarcodeFormat.CODE_39, BarcodeFormat.CODE_93,
                BarcodeFormat.ITF, BarcodeFormat.EAN_13, BarcodeFormat.EAN_8,
                BarcodeFormat.UPC_A, BarcodeFormat.DATA_MATRIX, BarcodeFormat.QR_CODE,
            ]);
            const source = new HTMLCanvasElementLuminanceSource(big);
            const bitmap = new BinaryBitmap(new HybridBinarizer(source));
            const hard = new MultiFormatReader();
            const result = hard.decode(bitmap, hints);
            if (result) add(result.getText(), String(result.getBarcodeFormat()), 'library-harder-2x');
        } catch (e) { /* nothing found */ }

        return { width: img.naturalWidth, height: img.naturalHeight, found };
    }, dataUrl);

    const known = outcome.found.filter(f => KNOWN.includes(f.digits));
    if (outcome.found.length) read += 1;
    if (known.length) matched += 1;

    console.log(`${name}  (${outcome.width}×${outcome.height})`);
    if (!outcome.found.length) {
        console.log('    nothing decoded from the whole frame');
    } else {
        for (const f of outcome.found) {
            const isKnown = KNOWN.includes(f.digits);
            console.log(`    ${f.digits}  [${f.format}] via ${f.how}${isKnown ? '   ← matches the number read off this photo' : ''}`);
        }
    }
    console.log('');
}

console.log(`${read}/${photos.length} photos yielded a barcode · ${matched}/${photos.length} matched a remembered number\n`);
await browser.close();
process.exit(matched > 0 ? 0 : 1);
