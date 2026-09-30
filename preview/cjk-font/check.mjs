/* ════════════════════════════════════════════════════════════════════
   Chinese typography, measured in a real browser.

     cd preview && node cjk-font/check.mjs
     (the app must be built first: cd .. && npm run build)

   The Chinese interface is the one the Guangzhou warehouse team reads all
   day. Until 26 September 2026 it was drawn in whatever face the phone
   happened to have, because the self-hosted Plex files carry Latin only —
   so every Han character fell through to the system font, at a weight
   nobody chose, beside Plex's Latin in the same sentence.

   This harness proves the three promises the subset makes, in the engine
   that has to keep them, because each of them is invisible in a screenshot
   of a machine that has a Chinese font installed:

     1. the face is DOWNLOADED when a page has Chinese on it, and the file
        is a real WOFF2 the browser accepts (a plain TTF named .woff2 fails
        here — that mistake was made once already);
     2. it is USED — the same Chinese string measures differently with the
        face than without it, which is the only way to tell "loaded" from
        "loaded and ignored";
     3. an ENGLISH page downloads NOTHING: `unicode-range` is what makes
        self-hosting a 131 KB CJK font acceptable, and an assertion is what
        makes that claim true rather than hopeful.

   It also writes shots/chinese.png — the Chinese portal copy drawn with
   the system fallback above and the new face below, side by side, on the
   same screen. That image is the artefact to show the owner.
   ════════════════════════════════════════════════════════════════════ */

import fs from 'node:fs';
import http from 'node:http';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import puppeteer from 'puppeteer';

const here = path.dirname(fileURLToPath(import.meta.url));
const repo = path.resolve(here, '../..');
const publicDir = path.join(repo, 'public');
const shots = path.join(here, 'shots');
fs.mkdirSync(shots, { recursive: true });

/* ── the built stylesheet and the faces it points at ─────────────────── */
const assets = path.join(publicDir, 'build/assets');
const cssName = fs.readdirSync(assets).filter(f => /^app-.*\.css$/.test(f)).sort().pop();
if (!cssName) {
    console.error('no built stylesheet in public/build/assets — run `npm run build` in the repo');
    process.exit(2);
}
const css = fs.readFileSync(path.join(assets, cssName), 'utf8');
const fontUrls = [...new Set([...css.matchAll(/url\(([^)]*SpanhaulCJK[^)]*\.woff2)\)/g)].map(m => m[1]))];
if (fontUrls.length !== 2) {
    console.error(`expected two Chinese faces in ${cssName}, found ${fontUrls.length}`);
    process.exit(1);
}
const unicodeRanges = [...css.matchAll(/unicode-range:\s*([^;}]+)/g)].map(m => m[1].trim());
const charset = fs.readFileSync(path.join(repo, 'resources/fonts/spanhaul-cjk-charset.txt'), 'utf8')
    .split('\n').filter(line => !line.startsWith('#')).join('');

/* ── a static server over public/, so the page fetches the real files ── */
const TYPES = {
    '.css': 'text/css', '.js': 'text/javascript', '.woff2': 'font/woff2',
    '.html': 'text/html', '.json': 'application/json',
};
/* The probe pages are SERVED, not injected with `setContent`. A page created
   that way has a null origin, so the stylesheet's font URLs are cross-origin,
   and a font fetch needs CORS — it fails as a bare NetworkError, which is
   what this harness did on its first run. Serving the page from the same
   little server makes it same-origin with the fonts, exactly like the real
   app, and the CORS header is there for anyone who loads the probe page from
   somewhere else. */
const probePages = new Map();

const server = http.createServer((request, response) => {
    const rel = decodeURIComponent(request.url.split('?')[0]).replace(/^\/+/, '');
    if (probePages.has('/' + rel)) {
        response.writeHead(200, {
            'content-type': 'text/html; charset=utf-8',
            'access-control-allow-origin': '*',
        }).end(probePages.get('/' + rel));
        return;
    }
    if (rel === 'harness.js') {
        const bundle = path.join(repo, 'preview/mobile-audit/dist/harness.js');
        if (!fs.existsSync(bundle)) { response.writeHead(404).end('not built'); return; }
        response.writeHead(200, { 'content-type': 'text/javascript' });
        fs.createReadStream(bundle).pipe(response);
        return;
    }
    const file = path.join(publicDir, rel);
    if (!file.startsWith(publicDir) || !fs.existsSync(file) || fs.statSync(file).isDirectory()) {
        response.writeHead(404).end('not found');
        return;
    }
    response.writeHead(200, {
        'content-type': TYPES[path.extname(file)] || 'application/octet-stream',
        'access-control-allow-origin': '*',
    });
    fs.createReadStream(file).pipe(response);
});
await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
const origin = `http://127.0.0.1:${server.address().port}`;

/* Copy that is on the real screens when the interface is in Chinese: the
   importer's dashboard greeting, a warehouse line, a customs stage, the
   collection notice, and a tracking number inside a sentence — the everyday
   case where Plex's Latin and the Han face meet in one line. */
const CHINESE = [
    '欢迎回来，Joshua Binka',
    '包裹已到加纳，正在清关中。',
    '关税已评估，请准备提货码 483920。',
    '广州仓库已收件：9823019410490（18.40 kg）',
    '清关阶段由加纳团队、公司管理员或清关代理记录。',
];
const LATIN = 'Track your package · Spanhaul · 9823019410490';
/* 耀 is a real Chinese character that the interface copy does not use — it
   stands in for a company's own name in Chinese, which is data, not copy. */
const OUTSIDE_THE_SUBSET = '耀';

const page = await (await puppeteer.launch({ args: ['--no-sandbox', '--disable-dev-shm-usage'] })).newPage();
const requested = [];
page.on('request', request => requested.push(request.url()));
const statuses = new Map();
page.on('response', response => statuses.set(response.url(), response.status()));

await page.setViewport({ width: 390, height: 844, isMobile: true, hasTouch: true });

const body = (stack) => `
  <div id="probe" style="font-family: ${stack}; font-size: 17px; line-height: 1.75;">
    ${CHINESE.map((line, index) => `<p class="line" data-i="${index}">${line}</p>`).join('')}
    <p class="line latin">${LATIN}</p>
    <p class="line rare">${OUTSIDE_THE_SUBSET}</p>
  </div>`;

/* ── 1. a Chinese page: the faces must be fetched, and be real ───────── */
probePages.set('/probe-chinese.html', `<!doctype html><html lang="zh-CN"><head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="stylesheet" href="/build/assets/${cssName}">
  </head><body>${body("'Plex', 'PlexCJK'")}</body></html>`);
await page.goto(`${origin}/probe-chinese.html`, { waitUntil: 'networkidle0' });

await page.evaluate(() => document.fonts.ready);
// Force the faces to be needed: `document.fonts.load` is what a page does when
// the text is on screen, and it is what triggers the download.
await page.evaluate(async () => {
    await Promise.all([
        document.fonts.load("400 17px PlexCJK", '货物已到加纳'),
        document.fonts.load("700 17px PlexCJK", '货物已到加纳'),
    ]);
});

const fetched = new Set(requested.filter(url => url.includes('SpanhaulCJK')).map(url => url.split('/').pop()));
const cjkStatuses = [...statuses.entries()]
    .filter(([url]) => url.includes('SpanhaulCJK'))
    .map(([url, status]) => [url.split('/').pop(), status]);

let checks = 0;
let failures = 0;
const assert = (label, condition, detail = '') => {
    checks += 1;
    if (condition) console.log(`  ✓ ${label}`);
    else { failures += 1; console.log(`  ✗ ${label}${detail ? ` — ${detail}` : ''}`); }
};

console.log(`\nChinese typography — ${cssName}, ${fontUrls.length} faces\n`);

assert('a Chinese page fetches the Chinese face', fetched.size >= 1, `fetched: ${[...fetched].join(', ') || 'nothing'}`);
assert('both weights are served 200', cjkStatuses.length >= 1 && cjkStatuses.every(([, s]) => s === 200),
    cjkStatuses.map(([f, s]) => `${f} ${s}`).join(' · '));
/* Read the artefact off the disk the server is serving, not through the page:
   `fetch` from a setContent page has a null origin and no CORS header to accept,
   which fails as a bare NetworkError and hides the thing being tested. The
   browser's own verdict is the assertion below it — a font it could not parse
   never becomes usable. */
{
    /* The promise is about the pair the stylesheet actually points at — one face
       per weight — and that those files are real WOFF2, not a TTF someone
       renamed. Which pair that is comes from the browser above, not from a count
       over the folder: this repository keeps the previous generation of build
       assets on purpose (guardrail 06 — staging a public/build deletion is how a
       browser holding an older page loses its assets), so the folder legitimately
       holds more than one generation the moment a face is rebuilt, and a
       `readdirSync().length === 2` would fail on a perfectly good build. */
    const live = [...fetched];
    assert('the built faces are WOFF2 on disk, not renamed TTFs',
        live.length === 2 && live.every(f => fs.readFileSync(path.join(assets, f)).subarray(0, 4).toString() === 'wOF2'),
        live.map(f => `${f}: ${fs.readFileSync(path.join(assets, f)).subarray(0, 4).toString()}`).join(' · '));
    assert('the browser parsed them and they are the family the stylesheet names',
        await page.evaluate(() => document.fonts.check("400 17px PlexCJK", '货')
            && [...document.fonts].some(face => face.family.replace(/['"]/g, '') === 'PlexCJK' && face.status === 'loaded')),
        [...(await page.evaluate(() => [...document.fonts].map(f => `${f.family}/${f.status}`)))].join(' · '));
}
assert('every face is scoped by unicode-range, so English pages fetch nothing',
    unicodeRanges.length >= 2 && unicodeRanges.every(range => /U\+4E00-9FFF/.test(range)),
    unicodeRanges.join(' | ') || 'none found');

const loaded = await page.evaluate(async () => ({
    regular: document.fonts.check("400 17px PlexCJK", '货物'),
    bold: document.fonts.check("700 17px PlexCJK", '货物'),
}));
assert('the face claims the Chinese copy it was subset for', loaded.regular && loaded.bold);
assert('the subset is exactly the copy it was built from — 耀 is not in it',
    !charset.includes('耀') && charset.length > 800,
    `${charset.length} characters in the manifest`);

/* A character outside the subset — 耀 stands in for a company's own name in
   Chinese, which is DATA, not copy: the interface must not hide it.

   `document.fonts.check()` is the wrong witness here: Chrome answers it from
   the family being loaded and the unicode-range, not from the glyph actually
   being in the file (measured — it says true for 耀). So the fallback is
   proven by geometry instead: draw 耀 with Plex alone and with Plex + the
   Chinese face, and require the same width. Same width means the same face
   drew it — ours never touched it, and the reader still sees a real glyph
   instead of a missing-glyph box. */
const outsideWidth = await page.evaluate((rare) => {
    const measure = (stack) => {
        const probe = document.createElement('span');
        probe.style.cssText = `position:fixed;top:-999px;white-space:nowrap;font-size:17px;font-family:${stack}`;
        probe.textContent = rare;
        document.body.appendChild(probe);
        const box = probe.getBoundingClientRect();
        probe.remove();
        return { width: box.width, height: box.height };
    };
    return { withFace: measure("'Plex', 'PlexCJK'"), fallback: measure("'Plex'") };
}, OUTSIDE_THE_SUBSET);

assert('a character outside the subset renders as a real glyph, not a missing-glyph box',
    outsideWidth.withFace.width > 4 && outsideWidth.withFace.height > 10,
    `${Math.round(outsideWidth.withFace.width)}×${Math.round(outsideWidth.withFace.height)}px`);
assert('…and it is the SYSTEM font that draws it — the subset never touches data it does not cover',
    Math.abs(outsideWidth.withFace.width - outsideWidth.fallback.width) < 0.5,
    `with the face ${outsideWidth.withFace.width.toFixed(2)}px vs fallback ${outsideWidth.fallback.width.toFixed(2)}px`);

/* ── 2. loaded vs used: draw the same text both ways and compare pixels ─
   Width is the wrong witness for Chinese and this harness learned that the
   hard way: a Han glyph is one em wide in every CJK font, so two different
   faces measure identically and the assertion passed while proving nothing.
   (Its first version compared a mixed line — the Latin half moved and the
   check went green for the wrong reason.) Rasterising the same string with
   and without the face and comparing the images is the direct question: did
   the pixels change? */
const rasterised = await page.evaluate((sample) => {
    /* The weight and the stack are separate arguments on purpose: the first
       version of this passed a whole shorthand ("700 56px 'Plex', 'PlexCJK'")
       into a helper that already wrote "400 56px" in front of it, so both
       canvases were asked for an invalid font, both fell back to the default,
       and the two rasters matched — a green-looking check that drew nothing. */
    const raster = (weight, stack) => {
        const canvas = document.createElement('canvas');
        canvas.width = 260; canvas.height = 90;
        const context = canvas.getContext('2d');
        context.fillStyle = '#ffffff';
        context.fillRect(0, 0, canvas.width, canvas.height);
        context.fillStyle = '#000000';
        context.font = `${weight} 56px ${stack}`;
        context.textBaseline = 'top';
        context.fillText(sample, 4, 8);
        return canvas.toDataURL();
    };
    return {
        withFace: raster(400, "'Plex', 'PlexCJK'"),
        fallback: raster(400, "'Plex'"),
        weightBold: raster(700, "'Plex', 'PlexCJK'"),
        weightRegular: raster(400, "'Plex', 'PlexCJK'"),
        blank: raster(400, "'NotAFontAnywhere'"),
    };
}, CHINESE[1]);

assert('the face is used, not merely loaded — the same Chinese draws different pixels with it',
    rasterised.withFace !== rasterised.fallback,
    'identical rasters: the browser drew the system font');
assert('the two weights are two real faces, not one drawn twice',
    rasterised.weightBold !== rasterised.weightRegular,
    'the bold face is not being used for bold text');
// Guards the guard: everything above compares rasters, so a page whose canvases
// draw nothing would satisfy half of them. The fallback raster must be a real
// drawing, and an unknown family must render differently from a real one.
assert('the rasters are real drawings, not blank canvases',
    rasterised.fallback !== rasterised.blank && rasterised.withFace.length > 500,
    'the comparison above would pass on two empty images');

/* ── 3. an English page pays nothing ─────────────────────────────────── */
const englishRequests = [];
const englishPage = await page.browser().newPage();
englishPage.on('request', request => englishRequests.push(request.url()));
await englishPage.setViewport({ width: 390, height: 844, isMobile: true, hasTouch: true });
probePages.set('/probe-english.html', `<!doctype html><html lang="en"><head>
    <meta charset="utf-8"><link rel="stylesheet" href="/build/assets/${cssName}">
  </head><body><p style="font-family:'Plex','PlexCJK';font-size:17px">${LATIN}</p></body></html>`);
await englishPage.goto(`${origin}/probe-english.html`, { waitUntil: 'networkidle0' });
await englishPage.evaluate(() => document.fonts.ready);

const englishCjk = englishRequests.filter(url => url.includes('SpanhaulCJK'));
assert('an English-only page downloads no Chinese face', englishCjk.length === 0,
    englishCjk.map(u => u.split('/').pop()).join(', '));
assert('…but still gets its Latin face from Plex',
    englishRequests.some(url => url.includes('IBMPlexSans')),
    englishRequests.map(u => u.split('/').pop()).filter(n => /woff2/.test(n)).join(', ') || 'no font fetched at all');

/* ── the screens themselves, in Chinese, on a phone ────────────────────
   Numbers can say the font loaded; they cannot say the Chinese interface
   looks right. The mobile audit's harness renders the REAL page components,
   so it is reused here: the built stylesheet (with the faces) and
   preview/mobile-audit/dist/harness.js are served from this same little
   server, window.i18n is seeded with the Chinese dictionary the way the
   Blade root seeds it, and a few screens are rendered and photographed.

   That image is the first look anyone has had at the Chinese interface at
   phone width with a chosen typeface — the audit measures it, nobody has
   seen it. */
const harnessBundle = path.join(repo, 'preview/mobile-audit/dist/harness.js');
if (fs.existsSync(harnessBundle)) {
    probePages.set('/probe-screens.html', `<!doctype html><html lang="zh-CN"><head>
        <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
        <link rel="stylesheet" href="/build/assets/${cssName}">
      </head><body><div id="root"></div>
      <script>window.i18n = ${JSON.stringify({
          locale: 'zh',
          translations: JSON.parse(fs.readFileSync(path.join(repo, 'lang/zh.json'), 'utf8')),
          available: [{ code: 'en', name: 'English', native: 'English' }, { code: 'zh', name: 'Chinese (simplified)', native: '中文' }],
      })};</script>
      <script type="module">import('/harness.js')</script></body></html>`);

    const screens = await page.browser().newPage();
    await screens.setViewport({ width: 390, height: 844, isMobile: true, hasTouch: true, deviceScaleFactor: 2 });
    await screens.goto(`${origin}/probe-screens.html`, { waitUntil: 'networkidle0' });
    await screens.waitForFunction('window.__pages && window.__pages.length > 0', { timeout: 30000 });

    const wanted = [
        ['Customer/Dashboard.jsx', 'importer-dashboard'],
        ['Customer/Packages.jsx', 'importer-packages'],
        ['Clearance/Index.jsx', 'customs-worklist'],
    ];
    for (const [relative, name] of wanted) {
        await screens.evaluate((page) => window.__render(page), relative);
        await new Promise(resolve => setTimeout(resolve, 350));
        await screens.evaluate(() => document.fonts.ready);
        await screens.screenshot({ path: path.join(shots, `${name}.png`), fullPage: true });
        console.log(`  screenshot: preview/cjk-font/shots/${name}.png`);
    }

    // The same measurement as above, on a real page rather than a probe: the
    // Chinese on the importer's dashboard must be drawn by the face we ship.
    const onScreen = await screens.evaluate(async () => {
        await document.fonts.ready;
        const text = (document.body.innerText.match(/[\u4e00-\u9fff]{2,}/) || [''])[0];
        const raster = (stack) => {
            const canvas = document.createElement('canvas');
            canvas.width = 260; canvas.height = 90;
            const context = canvas.getContext('2d');
            context.fillStyle = '#ffffff';
            context.fillRect(0, 0, canvas.width, canvas.height);
            context.fillStyle = '#000000';
            context.font = `400 56px ${stack}`;
            context.textBaseline = 'top';
            context.fillText(text, 4, 8);
            return canvas.toDataURL();
        };
        return {
            text,
            faces: [...document.fonts].map(face => `${face.family}/${face.weight}/${face.status}`),
            body: getComputedStyle(document.body).fontFamily,
            withFace: raster(getComputedStyle(document.body).fontFamily),
            fallback: raster("'Plex'"),
        };
    });
    assert('the real page asks for the Chinese face in its own font stack',
        /PlexCJK/.test(onScreen.body), onScreen.body);
    assert('…and the faces are loaded on it', onScreen.faces.some(f => /PlexCJK/.test(f) && /loaded/.test(f)),
        onScreen.faces.join(' · ') || 'no faces registered');
    assert('a real page renders Chinese, and the shipped face draws it — pixels, not widths',
        onScreen.text.length > 1 && onScreen.withFace !== onScreen.fallback,
        `"${onScreen.text}" rendered identically with and without the face`);
} else {
    console.log('  (preview/mobile-audit/dist/harness.js not built — skipped the screen pictures)');
}

/* ── the picture: fallback above, the new face below ─────────────────── */
probePages.set('/probe-picture.html', `<!doctype html><html lang="zh-CN"><head>
    <meta charset="utf-8"><link rel="stylesheet" href="/build/assets/${cssName}">
    <style>
      body { margin: 0; padding: 18px; background: #F4F1EA; color: #16212A; }
      h3 { font: 600 14px 'Plex', 'PlexCJK'; color: #6F767D; margin: 18px 0 8px; }
      .line { font-size: 17px; line-height: 1.8; margin: 0 0 6px; }
      .fallback { font-family: ui-sans-serif, system-ui, sans-serif; }
      .newface { font-family: 'Plex', 'PlexCJK'; }
      .weight { font-weight: 700; }
    </style>
  </head><body>
    <h3>BEFORE — the system font picks its own face for every Chinese character</h3>
    <div class="fallback">${CHINESE.map(l => `<p class="line">${l}</p>`).join('')}<p class="line weight">${CHINESE[1]}</p></div>
    <h3>AFTER — Spanhaul's own Chinese face, Plex alongside it</h3>
    <div class="newface">${CHINESE.map(l => `<p class="line">${l}</p>`).join('')}<p class="line weight">${CHINESE[1]}</p></div>
  </body></html>`);
await page.goto(`${origin}/probe-picture.html`, { waitUntil: 'networkidle0' });
await page.evaluate(() => document.fonts.ready);
await page.evaluate(async () => {
    await Promise.all([document.fonts.load("400 17px PlexCJK", '货物已到加纳'), document.fonts.load("700 17px PlexCJK", '货物已到加纳')]);
});
await new Promise(resolve => setTimeout(resolve, 200));
await page.screenshot({ path: path.join(shots, 'chinese.png'), fullPage: true });
console.log(`\n  screenshot: ${path.relative(repo, path.join(shots, 'chinese.png'))}`);

await page.browser().close();
server.close();

console.log(`\n${failures === 0 ? `PASS — ${checks} checks: the Chinese face is fetched for Chinese, used, and free for everyone else.` : `${failures} of ${checks} checks failed.`}`);
process.exit(failures === 0 ? 0 : 1);
