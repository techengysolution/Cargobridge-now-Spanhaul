import puppeteer from 'puppeteer';
import fs from 'node:fs';
import path from 'node:path';

const repo = '/home/user/spanhaul-code';
const ZXING = path.join(repo, 'node_modules/@zxing/library/umd/index.min.js');
const DIR = '/home/user/samples/receiving-20260927';
const WANT = { 'scanned-01.jpg': '79026892298094', 'scanned-05.jpg': '73722750131996' };
const browser = await puppeteer.launch({ args: ['--no-sandbox', '--disable-dev-shm-usage'] });
const page = await browser.newPage();
await page.setContent('<!doctype html><html><body></body></html>');
await page.addScriptTag({ path: ZXING });

for (const name of fs.readdirSync(DIR).filter(f => /\.jpe?g$/i.test(f)).sort()) {
    const dataUrl = `data:image/jpeg;base64,${fs.readFileSync(path.join(DIR, name)).toString('base64')}`;
    const rows = await page.evaluate(async (dataUrl) => {
        const { MultiFormatReader, DecodeHintType, BarcodeFormat, BinaryBitmap, HybridBinarizer, HTMLCanvasElementLuminanceSource } = window.ZXing;
        const img = new Image(); img.src = dataUrl; await img.decode();
        const sw = img.naturalWidth, sh = img.naturalHeight;
        const L = {
            one:      [BarcodeFormat.CODE_128],
            two:      [BarcodeFormat.CODE_128, BarcodeFormat.CODE_39],
            four:     [BarcodeFormat.CODE_128, BarcodeFormat.CODE_39, BarcodeFormat.ITF, BarcodeFormat.EAN_13],
            six:      [BarcodeFormat.CODE_128, BarcodeFormat.CODE_39, BarcodeFormat.CODE_93, BarcodeFormat.ITF, BarcodeFormat.EAN_13, BarcodeFormat.UPC_A],
            mix:      [BarcodeFormat.CODE_128, BarcodeFormat.CODE_39, BarcodeFormat.ITF, BarcodeFormat.EAN_13, BarcodeFormat.QR_CODE],
            eleven:   [BarcodeFormat.CODE_128, BarcodeFormat.CODE_39, BarcodeFormat.CODE_93, BarcodeFormat.ITF, BarcodeFormat.EAN_13, BarcodeFormat.EAN_8, BarcodeFormat.UPC_A, BarcodeFormat.UPC_E, BarcodeFormat.CODABAR, BarcodeFormat.DATA_MATRIX, BarcodeFormat.QR_CODE],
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
        const run = (edge, rotation, key, tryHarder = true, binarizer = 'h') => {
            const canvas = draw(edge, rotation);
            const t = performance.now();
            let text = null;
            try {
                const hints = new Map();
                hints.set(DecodeHintType.POSSIBLE_FORMATS, L[key]);
                if (tryHarder) hints.set(DecodeHintType.TRY_HARDER, true);
                const bin = binarizer === 'g'
                    ? new window.ZXing.GlobalHistogramBinarizer(new HTMLCanvasElementLuminanceSource(canvas))
                    : new HybridBinarizer(new HTMLCanvasElementLuminanceSource(canvas));
                text = new MultiFormatReader().decode(new BinaryBitmap(bin), hints)?.getText?.() ?? null;
            } catch {}
            return { label: `${edge} r${rotation} ${key} ${tryHarder ? 'hard' : 'soft'} ${binarizer}`, ms: performance.now() - t, text };
        };
        run(640, 0, 'one');
        const out = [];
        for (const key of ['one', 'two', 'four', 'six', 'mix', 'eleven']) {
            for (const edge of [640, 1600]) {
                for (const rotation of [0, 90]) out.push(run(edge, rotation, key));
            }
        }
        out.push(run(640, 0, 'four', false));
        out.push(run(1600, 90, 'four', false));
        out.push(run(1600, 90, 'four', true, 'g'));
        return { size: `${sw}x${sh}`, out };
    }, dataUrl);
    console.log(`\n${name} (${rows.size})${WANT[name] ? '  expects ' + WANT[name] : '  (pen-marked, nothing should read)'}`);
    for (const r of rows.out) console.log(`   ${String(r.ms.toFixed(0)).padStart(5)} ms  ${r.label.padEnd(26)} ${r.text ? '→ ' + r.text.slice(0, 26) : ''}`);
}
await browser.close();
