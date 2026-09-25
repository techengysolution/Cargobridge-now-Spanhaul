/* Proof of the trap: a `backdrop-filter` ancestor becomes the containing block
   for `position: fixed` descendants. The staff bottom bar has one, and the
   Scan button renders the whole scanner INSIDE that bar — so the overlay is
   anchored to the 72px bar instead of the screen. */
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import puppeteer from 'puppeteer';

const here = path.dirname(fileURLToPath(import.meta.url));
const repo = path.resolve(here, '../..');
const cssFile = process.argv[2] || (() => {
    const dir = path.join(repo, 'public/build/assets');
    return path.join(dir, fs.readdirSync(dir).filter(f => f.startsWith('app-') && f.endsWith('.css')).pop());
})();
const css = fs.readFileSync(cssFile, 'utf8');

const panel = `
  <div class="mark-camera-overlay"><div class="mark-camera-modal" id="modal">
    <div class="mark-camera-head"><strong>Scan courier label</strong><button>×</button></div>
    <div class="mark-camera-result">
      <div style="height:220px;background:#000;border-radius:8px"></div>
      <div class="mark-detected" style="margin-top:12px"><label>Tracking number</label>
        <input value="YT893472501CN" style="width:100%;height:42px;border:1px solid #DCD4C6;border-radius:8px"></div>
      <div style="display:flex;gap:8px;margin-top:12px"><button class="btn btn-secondary" style="flex:1">Scan another</button>
        <button class="btn btn-primary" id="use" style="flex:1">Use this number</button></div>
    </div>
  </div></div>`;

const shell = (inside) => `<!doctype html><html><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1"><style>${css}</style></head>
<body style="background:#F4F1EA;font-family:sans-serif">
<div style="height:1400px;padding:16px"><h2>Receiving desk</h2><p>The page is long, and scrolls.</p></div>
${inside === 'nested'
    ? `<nav class="mobile-bottom-nav" style="display:flex">${panel}</nav>`
    : `<nav class="mobile-bottom-nav" style="display:flex"><button>Scan</button></nav>${panel}`}
</body></html>`;

const browser = await puppeteer.launch({ args: ['--no-sandbox', '--disable-dev-shm-usage'] });
let bad = 0;
const shotDir = path.join(here, 'shots');
fs.mkdirSync(shotDir, { recursive: true });

for (const mode of ['nested', 'portaled']) {
    const tab = await browser.newPage();
    await tab.setViewport({ width: 390, height: 720, isMobile: true, hasTouch: true });
    await tab.setContent(shell(mode), { waitUntil: 'load' });
    const r = await tab.evaluate(() => {
        const modal = document.getElementById('modal');
        const use = document.getElementById('use');
        const m = modal.getBoundingClientRect();
        const u = use.getBoundingClientRect();
        return {
            modalTop: Math.round(m.top), modalBottom: Math.round(m.bottom),
            useBottom: Math.round(u.bottom),
            useOnScreen: u.top >= 0 && u.bottom <= window.innerHeight,
            modalOnScreen: m.top >= 0 && m.bottom <= window.innerHeight,
            overlayBox: (() => { const o = document.querySelector('.mark-camera-overlay').getBoundingClientRect(); return `top ${Math.round(o.top)}, height ${Math.round(o.height)}`; })(),
        };
    });
    const pass = r.useOnScreen && r.modalOnScreen;
    if (!pass) bad++;
    console.log(`${pass ? '  ✓' : '  ✗'} overlay ${mode === 'nested' ? 'inside the bottom bar (as shipped)' : 'outside it (portaled)'}`);
    console.log(`      overlay box: ${r.overlayBox}   modal: top ${r.modalTop} → bottom ${r.modalBottom} (screen is 720 tall)`);
    console.log(`      "Use this number" bottom edge: ${r.useBottom} → ${r.useOnScreen ? 'on screen' : 'OFF SCREEN'}`);
    /* the top of the page, exactly as the phone sees it */
    await tab.screenshot({ path: path.join(shotDir, `containing-block-${mode}.png`) });
    await tab.close();
}

await browser.close();
console.log(`\n${bad ? 'CONFIRMED: nesting the overlay in the bar anchors it to the bar.' : 'no difference'}`);
