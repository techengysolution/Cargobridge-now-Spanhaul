/* Can the reader be made to read a real carton?

   The first run (read-samples.mjs) was honest and unkind: with a straight
   decode, 3 of the owner's 4 photographs yielded nothing, and the fourth gave a
   code that is not any of the numbers a person read off them.

   Looking at the photographs explains it. The waybill is photographed SIDEWAYS,
   a marker signature is scribbled straight across the barcode, and the barcode
   is small inside a wide frame. A single straight decode cannot do it.

   So this harness tries the remedies a receiving desk actually needs, in the
   order they cost least to most:

     1. the four rotations        (a label can be held any way up)
     2. the same, at 2x           (small barcodes in a phone photo)
     3. overlapping tiles, on the rotation that worked best (many small barcodes
                                   in one wide frame)

   It is the same library the app falls back to, and the same call shape.

     node try-harder.mjs                        # the samples
     node try-harder.mjs path/to/dir
*/
import puppeteer from 'puppeteer';
import fs from 'node:fs';
import path from 'node:path';

const sampleDir = process.argv[2] || '/home/user/samples/receiving-20260927';
const ZXING = '/home/user/spanhaul-code/node_modules/@zxing/library/umd/index.min.js';

const KNOWN = ['73722750131996', '79026892298094', '8141301097411'];

const photos = fs.readdirSync(sampleDir).filter(f => /\.(jpe?g|png)$/i.test(f)).sort();
const browser = await puppeteer.launch({ args: ['--no-sandbox', '--disable-dev-shm-usage'] });
const page = await browser.newPage();
await page.setContent('<!doctype html><html><body></body></html>');
await page.addScriptTag({ path: ZXING });

console.log('\nreading the real cartons — rotation, scale, tiles\n');

let correct = 0;

for (const name of photos) {
    const bytes = fs.readFileSync(path.join(sampleDir, name));
    const dataUrl = `data:image/jpeg;base64,${bytes.toString('base64')}`;

    const outcome = await page.evaluate(async (dataUrl) => {
        const {
            MultiFormatReader, DecodeHintType, BarcodeFormat,
            BinaryBitmap, HybridBinarizer, GlobalHistogramBinarizer, HTMLCanvasElementLuminanceSource,
        } = window.ZXing;

        const img = new Image();
        img.src = dataUrl;
        await img.decode();

        const FORMATS = [
            BarcodeFormat.CODE_128, BarcodeFormat.CODE_39, BarcodeFormat.CODE_93,
            BarcodeFormat.ITF, BarcodeFormat.EAN_13, BarcodeFormat.EAN_8,
            BarcodeFormat.UPC_A, BarcodeFormat.DATA_MATRIX, BarcodeFormat.QR_CODE,
        ];

        // One attempt against one prepared canvas. Quiet about failure: most
        // attempts fail, and that is the point of trying four ways up.
        const attempt = (source, scale, binarizer, rotation) => {
            try {
                const hints = new Map();
                hints.set(DecodeHintType.TRY_HARDER, true);
                hints.set(DecodeHintType.POSSIBLE_FORMATS, FORMATS);
                const bitmap = new BinaryBitmap(new binarizer(source));
                const result = new MultiFormatReader().decode(bitmap, hints);
                if (!result) return null;
                const digits = String(result.getText()).replace(/\D/g, '');
                if (digits.length < 8) return null;
                return { digits, format: String(result.getBarcodeFormat()), rotation, scale };
            } catch { return null; }
        };

        // Draw the frame to a canvas, optionally turned and optionally scales up.
        const frame = (rotation, scale, crop) => {
            const sw = crop ? crop.w : img.naturalWidth;
            const sh = crop ? crop.h : img.naturalHeight;
            const sx = crop ? crop.x : 0;
            const sy = crop ? crop.y : 0;
            const turned = rotation % 180 !== 0;
            const canvas = document.createElement('canvas');
            canvas.width = Math.round((turned ? sh : sw) * scale);
            canvas.height = Math.round((turned ? sw : sh) * scale);
            const ctx = canvas.getContext('2d');
            ctx.imageSmoothingEnabled = true;
            ctx.translate(canvas.width / 2, canvas.height / 2);
            ctx.rotate((rotation * Math.PI) / 180);
            ctx.drawImage(img, sx, sy, sw, sh, -(sw * scale) / 2, -(sh * scale) / 2, sw * scale, sh * scale);
            return canvas;
        };

        const results = [];
        const note = (hit, how) => { if (hit) results.push({ ...hit, how }); };

        // 1 & 2. Four rotations, straight, and at 2x.
        for (const rotation of [0, 90, 180, 270]) {
            for (const scale of [1, 2]) {
                const canvas = frame(rotation, scale, null);
                const source = new HTMLCanvasElementLuminanceSource(canvas);
                note(attempt(source, scale, HybridBinarizer, rotation), `rotation ${rotation}°, ${scale}x, hybrid`);
                note(attempt(source, scale, GlobalHistogramBinarizer, rotation), `rotation ${rotation}°, ${scale}x, histogram`);
            }
        }

        // 3. Tiles, at 2x, on every rotation — a wide frame with a small barcode
        //    in one corner is exactly this case. Overlapping halves and thirds.
        const tiles = [];
        const W = img.naturalWidth, H = img.naturalHeight;
        for (const cols of [2, 3]) {
            for (const rows of [2, 3]) {
                const tw = Math.round(W / cols * 1.25), th = Math.round(H / rows * 1.25);
                for (let c = 0; c < cols; c++) {
                    for (let r = 0; r < rows; r++) {
                        tiles.push({
                            x: Math.max(0, Math.min(W - tw, Math.round((W / cols) * c - tw * 0.125))),
                            y: Math.max(0, Math.min(H - th, Math.round((H / rows) * r - th * 0.125))),
                            w: Math.min(tw, W), h: Math.min(th, H),
                        });
                    }
                }
            }
        }
        for (const rotation of [0, 90, 180, 270]) {
            for (const crop of tiles) {
                const canvas = frame(rotation, 2, crop);
                const source = new HTMLCanvasElementLuminanceSource(canvas);
                note(attempt(source, 2, HybridBinarizer, rotation), `tile ${crop.w}×${crop.h}@${crop.x},${crop.y} rotation ${rotation}°, 2x`);
            }
        }

        // De-duplicate by digits, keeping the first (cheapest) way it was found.
        const seen = new Map();
        for (const r of results) if (!seen.has(r.digits)) seen.set(r.digits, r);

        return { width: img.naturalWidth, height: img.naturalHeight, found: [...seen.values()] };
    }, dataUrl);

    const known = outcome.found.filter(f => KNOWN.includes(f.digits));
    if (known.length) correct += 1;

    console.log(`${name}  (${outcome.width}×${outcome.height})`);
    if (!outcome.found.length) {
        console.log('    nothing decoded, any way up');
    } else {
        for (const f of outcome.found) {
            const isKnown = KNOWN.includes(f.digits);
            console.log(`    ${f.digits}  [format ${f.format}]  ${isKnown ? '← THE NUMBER ON THIS CARTON' : '(not a number we expected)'}`);
            console.log(`        cheapest way that worked: ${f.how}`);
        }
    }
    console.log('');
}

console.log(`${correct}/${photos.length} photographs yielded the number printed on the carton\n`);
await browser.close();
process.exit(correct > 0 ? 0 : 1);
