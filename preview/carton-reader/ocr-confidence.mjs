/* Where should the confidence gate sit?

   The probe proved the printed digits are readable — and showed the risk. On the
   sideways label OCR returned 79026892296094, which is 79026892298094 with one
   digit wrong: 8 read as 6. A reader that auto-fills that is worse than one that
   says nothing. So this run prints, for every candidate line on every sample,
   the per-word confidence — so the gate is set on evidence rather than taste.

     node ocr-confidence.mjs
*/
import { createWorker } from 'tesseract.js';
import fs from 'node:fs';
import path from 'node:path';

const DIR = '/home/user/samples/receiving-20260927';
const LANG_PATH = '/home/user/spanhaul-code/node_modules/@tesseract.js-data/eng/4.0.0_best_int';
const WHITELIST = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ-()/';

const EXPECTED = {
    'scanned-01.jpg': '79026892298094',
    'scanned-05.jpg': '73722750131996',
    'weixin-2408a.jpg': null,
    'weixin-2708a.jpg': '8141301097411',
};

const worker = await createWorker('eng', 1, { langPath: LANG_PATH, cachePath: '/tmp/tess-cache', gzip: true, logger: () => {} });
await worker.setParameters({ tessedit_pageseg_mode: '11', tessedit_char_whitelist: WHITELIST });

console.log('\nper-word confidence on the real labels\n');

for (const name of fs.readdirSync(DIR).filter(f => /\.jpe?g$/i.test(f)).sort()) {
    const want = EXPECTED[name];
    const { data } = await worker.recognize(path.join(DIR, name), {}, { text: true, blocks: true });

    const words = [];
    for (const block of data.blocks || []) {
        for (const para of block.paragraphs || []) {
            for (const line of para.lines || []) {
                for (const word of line.words || []) {
                    const text = (word.text || '').trim();
                    if (text) words.push({ text, confidence: word.confidence });
                }
            }
        }
    }

    console.log(`${name}   ${want ? 'printed number: ' + want : '(no printed number expected)'}`);

    const interesting = words
        .map(w => ({ ...w, digits: w.text.replace(/\D/g, '') }))
        .filter(w => w.digits.length >= 8)
        .sort((a, b) => (b.confidence || 0) - (a.confidence || 0));

    if (!interesting.length) console.log('    no line with 8+ digits found at all');
    for (const w of interesting.slice(0, 8)) {
        const verdict = want && w.digits === want ? '← the printed number, correctly'
            : want && w.digits.length === want.length ? '← WRONG, same length as the answer'
            : '';
        console.log(`    ${String(Math.round(w.confidence)).padStart(3)}%  ${w.text.trim()}   ${verdict}`);
    }
    console.log('');
}

await worker.terminate();
