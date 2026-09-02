/* Renders the brand SVGs to PNG (light + dark) for the designer pack. */
import puppeteer from 'puppeteer-core';
import { readFileSync } from 'node:fs';
import path from 'node:path';

const OUT = 'reference/designer-pack';
const mark = readFileSync(path.join(OUT, 'spanhaul-mark.svg'), 'utf8');
const lockup = readFileSync(path.join(OUT, 'spanhaul-lockup.svg'), 'utf8');

const darkLockup = lockup
    .replaceAll('fill="#0B1728"', 'fill="#FFFFFF"')
    .replace('rx="25.984" fill="#FFFFFF"', 'rx="25.984" fill="#16324F"');
const darkMark = mark.replace('fill="#0B1728"', 'fill="#16324F"');

const html = bg => {
    const m = bg === '#ffffff' ? mark : darkMark;
    const l = bg === '#ffffff' ? lockup : darkLockup;
    return `<!doctype html><html><body style="margin:0;background:${bg}">
  <div id="a" style="display:inline-block;padding:24px">${m.replace('<svg', '<svg width="256" height="256"')}</div>
  <div id="b" style="display:inline-block;padding:24px">${l.replace('<svg', '<svg width="480"')}</div>
</body></html>`;
};

const browser = await puppeteer.launch({ executablePath: '/usr/bin/chromium', args: ['--no-sandbox'] });
for (const [name, bg] of [['light', '#ffffff'], ['dark', '#0B1728']]) {
    const page = await browser.newPage();
    await page.setViewport({ width: 900, height: 400, deviceScaleFactor: 2 });
    await page.setContent(html(bg), { waitUntil: 'networkidle0' });
    await (await page.$('#a')).screenshot({ path: `${OUT}/spanhaul-mark-${name}.png` });
    await (await page.$('#b')).screenshot({ path: `${OUT}/spanhaul-lockup-${name}.png` });
    await page.close();
    console.log('OK', name);
}
await browser.close();
