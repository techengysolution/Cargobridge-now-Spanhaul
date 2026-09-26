/* ════════════════════════════════════════════════════════════════════
   The printed label sheet, measured.

     cd preview/print-sheet
     node check.mjs

   Why this exists separately from the phone sweeps: a print view fails in a
   way nothing else catches. On screen a label looks fine; on paper its last
   line prints through the border, because the box is a fixed 88mm and the
   content grew. That is exactly what happened when the group code was added
   to every carton label — the address line moved 4mm outside the box, and no
   test in the suite noticed, because a test counts barcodes, not millimetres.

   So this opens the real rendered sheet at A4, in print media, and measures:

     · does any label's content spill outside its own border
     · does every carton label carry the group code
     · does each carton label still carry exactly one barcode
     · is the group barcode still printed once
     · did the sheet get longer (fewer labels per page is real paper)

   sample-labels.html is a real dump from the test bed. Regenerate it after a
   print-view change:

     scp tools/DumpPrintFixtures.php <bed>:~/spanhaul-verify/tests/Feature/DumpPrintFixturesTest.php
     php vendor/bin/phpunit --filter=DumpPrintFixtures      # on the bed
     scp <bed>:~/verify-print-out/labels.html preview/print-sheet/sample-labels.html
     rm <bed>:~/spanhaul-verify/tests/Feature/DumpPrintFixturesTest.php
   ════════════════════════════════════════════════════════════════════ */

import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import puppeteer from 'puppeteer';

const here = path.dirname(fileURLToPath(import.meta.url));
const sample = process.argv[2] ? path.resolve(process.argv[2]) : path.join(here, 'sample-labels.html');

if (!fs.existsSync(sample)) {
    console.error(`no sheet to measure at ${sample}`);
    console.error('see the header of this file for how to regenerate it');
    process.exit(2);
}

const browser = await puppeteer.launch({ args: ['--no-sandbox'] });
const page = await browser.newPage();
await page.setViewport({ width: 794, height: 1123, deviceScaleFactor: 2 });   // A4 at 96dpi
await page.goto(`file://${sample}`, { waitUntil: 'load' });
await page.emulateMediaType('print');
await new Promise(resolve => setTimeout(resolve, 300));

const reading = await page.evaluate(() => {
    const mm = 96 / 25.4;
    const labels = [...document.querySelectorAll('.label')];
    return {
        labels: labels.length,
        sheets: document.querySelectorAll('.sheet, .page').length,
        groupBarcodes: document.querySelectorAll('.group-bc').length,
        chips: document.querySelectorAll('.label .group-chip').length,
        groupCodes: [...document.querySelectorAll('.label .group-chip')].map(el => el.innerText.trim()),
        barcodesPerLabel: labels.map(label => label.querySelectorAll('.bc svg').length),
        spill: labels.map(label => {
            const box = label.getBoundingClientRect();
            const content = Math.max(...[...label.children].map(kid => kid.getBoundingClientRect().bottom));
            return Math.round((content - box.bottom) / mm * 10) / 10;   // mm outside the border
        }),
        heights: labels.map(label => Math.round(label.getBoundingClientRect().height / mm * 10) / 10),
    };
});

await browser.close();

/* Two failure modes, and the sheet needs both checks. With a fixed 88mm box the
   content spills outside the border. With a growing box it cannot spill — but
   the label can quietly get taller, which pushes the row onto another page and
   costs paper. The first check catches the spill, the last one catches the
   growth. */
const checks = [];
const worstSpill = Math.max(...reading.spill);
checks.push(['no label prints outside its border', worstSpill <= 0, `worst ${worstSpill}mm past the border`]);
checks.push(['every carton label carries the group code', reading.chips === reading.labels && reading.labels > 0, `${reading.chips} of ${reading.labels} labels`]);
checks.push(['every carton label carries one barcode', reading.barcodesPerLabel.every(n => n === 1), `counts: ${[...new Set(reading.barcodesPerLabel)].join(', ')}`]);
checks.push(['the group barcode is printed once', reading.groupBarcodes === 1, `${reading.groupBarcodes} group barcode(s)`]);
checks.push(['the group code is the reference, not a placeholder', reading.groupCodes.every(code => /^(Group\s+)?[A-Z0-9][A-Z0-9-]{3,}$/i.test(code)), `e.g. "${reading.groupCodes[0] || 'none'}"`]);
checks.push(['the sheet is unchanged in length', reading.sheets === 3 && reading.labels === 9, `${reading.labels} labels over ${reading.sheets} sheets`]);
checks.push(['every label fills its 88mm budget', reading.heights.every(h => h >= 88 && h <= 92), `heights: ${[...new Set(reading.heights)].join(', ')}mm`]);

let failed = 0;
for (const [name, ok, detail] of checks) {
    console.log(`${ok ? '  ✓' : '  ✗'} ${name} — ${detail}`);
    if (!ok) failed++;
}

console.log(`\n${failed === 0
    ? `PASS — ${reading.labels} carton labels print inside their borders, each carrying its group code.`
    : `${failed} check(s) failed on the printed sheet.`}`);
process.exit(failed === 0 ? 0 : 1);
