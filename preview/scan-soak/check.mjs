/* The scanner under constant use — the owner's question, 29 September 2026:
   "It mustn't crush when lot of items are scanning continuesly. Will it?"

   Answered by driving the REAL component the way a receiving desk does — tap
   Scan, read, Use this number, immediately again — and measuring the things that
   would betray a leak or a freeze:

     · how many camera streams are live at once, and whether any survives a
       closed panel (a leaked camera is a hot phone, a flat battery, and a
       refused getUserMedia on the next scan);
     · the page's JS heap across the soak (a scanner that grows per carton runs
       the tab out of memory somewhere around carton two hundred);
     · the time each cycle takes to a number, first cycles against last (state
       that accumulates shows up as a scanner that gets slower and slower);
     · page errors, which are a crash by another name.

   Then the awkward cases, because a warehouse finds them:
     · the panel closed while the camera is still warming up — the stream arrives
       with nobody to own it;
     · a device detector that never answers — one promise that never settles
       would freeze the single-flight loop for ever;
     · after all of that, a scan on a phone whose detector never answers at all,
       where the ZXing ladder must still read a real carton photograph off a real
       live <video> frame.

   The camera is synthetic (a canvas painting one of the owner's warehouse
   photographs, streamed) and the detector is stubbed; everything else — the
   component, the reader, the stylesheet, the portal chrome — is the app's own
   source, bundled by its own vite config.

     cd preview/scan-soak && node check.mjs
*/
import puppeteer from 'puppeteer';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { createServer } from 'node:http';
import { execFileSync } from 'node:child_process';

const here = path.dirname(fileURLToPath(import.meta.url));
const repo = path.resolve(here, '../..');
const bundle = path.join(here, '../scan-live/dist/harness.js');

/* The bundle is the scan-live harness app: the real component with a stub page.
   Built by check-all (scan-live sorts before scan-soak) or here, alone. */
if (!fs.existsSync(bundle)) {
    console.log('building the scan-live harness bundle…');
    execFileSync('npx', ['vite', 'build', '--config', 'preview/scan-live/vite.config.mjs'], { cwd: repo, stdio: 'inherit' });
}

const css = fs.readdirSync(path.join(repo, 'public/build/assets'))
    .filter(f => f.startsWith('app-') && f.endsWith('.css')).sort().pop();
const zxing = fs.readFileSync(path.join(repo, 'node_modules/@zxing/library/umd/index.min.js'), 'utf8');
const sample = fs.readFileSync('/home/user/samples/receiving-20260927/scanned-05.jpg').toString('base64');

const html = `<!doctype html><html><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="stylesheet" href="/app.css">
</head><body><div id="root"></div>
<script>${zxing}</script>
<script>window.ZXing = window.ZXing || window.zxing;</script>
<script src="/harness.js"></script></body></html>`;

const server = createServer((req, res) => {
    if (req.url.startsWith('/app.css')) {
        res.writeHead(200, { 'Content-Type': 'text/css' });
        res.end(fs.readFileSync(path.join(repo, 'public/build/assets', css)));
    } else if (req.url.startsWith('/harness.js')) {
        res.writeHead(200, { 'Content-Type': 'text/javascript' });
        res.end(fs.readFileSync(bundle));
    } else {
        res.writeHead(200, { 'Content-Type': 'text/html' });
        res.end(html);
    }
});
await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
const port = server.address().port;

const browser = await puppeteer.launch({
    headless: 'new',
    args: [
        '--no-sandbox', '--disable-setuid-sandbox',
        '--use-fake-ui-for-media-stream',
        '--use-fake-device-for-media-stream',
    ],
});

const results = [];
const check = (label, ok, detail = '') => {
    results.push({ label, ok });
    console.log(`  ${ok ? '✓' : '✗'} ${label}${detail ? ` — ${detail}` : ''}`);
};

/* ── the page, with a synthetic camera and a controllable detector ────── */
const openPage = async ({ hitAfter = 4, withLabel = false } = {}) => {
    const page = await browser.newPage();
    await page.setViewport({ width: 390, height: 844, deviceScaleFactor: 2 });
    page.on('pageerror', error => { page.__PAGE_ERRORS = (page.__PAGE_ERRORS || []).concat(error.message); });
    await page.evaluateOnNewDocument(({ hitAfter, label }) => {
        window.__HIT_AFTER = hitAfter;
        window.__DETECT_CALLS = 0;
        window.__DETECT_HANGS = false;
        window.__GUM_DELAY_MS = 0;
        window.__REAL_CAMERA = false;
        window.__STREAMS = [];

        /* Each tap of Scan is a fresh aim: the detector counts from zero. */
        document.addEventListener('click', (event) => {
            if (event.target?.closest?.('#trigger')) window.__DETECT_CALLS = 0;
        }, true);

        /* The phone's own detector: answers nothing while the person aims, then
           a courier number — or hangs, or never answers, when a test says so. */
        window.BarcodeDetector = class {
            static getSupportedFormats() { return Promise.resolve(['code_128']); }
            detect() {
                window.__DETECT_CALLS += 1;
                if (window.__DETECT_HANGS) return new Promise(() => {});
                if (window.__DETECT_CALLS < window.__HIT_AFTER) return Promise.resolve([]);
                return Promise.resolve([{ rawValue: '79026892298094', format: 'code_128' }]);
            }
        };

        /* A camera stand-in: by default the fake device Chrome provides (a
           rolling pattern, deliberately unreadable), or a canvas painting one of
           the warehouse photographs so the ladder has something real to read. */
        const realGetUserMedia = navigator.mediaDevices.getUserMedia.bind(navigator.mediaDevices);
        const environment = label
            ? new Promise(resolve => {
                const img = new Image();
                img.onload = () => resolve(img);
                img.onerror = () => resolve(null);
                img.src = `data:image/jpeg;base64,${label}`;
            })
            : null;

        navigator.mediaDevices.getUserMedia = async (constraints) => {
            if (window.__GUM_DELAY_MS) await new Promise(r => setTimeout(r, window.__GUM_DELAY_MS));
            let stream;
            if (window.__REAL_CAMERA || !environment) {
                stream = await realGetUserMedia(constraints);
            } else {
                const img = await environment;
                const scene = document.createElement('canvas');
                scene.width = img.naturalWidth; scene.height = img.naturalHeight;
                scene.getContext('2d').drawImage(img, 0, 0);
                /* Painted on every frame, like a real sensor keeps refreshing. */
                const repaint = () => { scene.getContext('2d').drawImage(img, 0, 0); requestAnimationFrame(repaint); };
                repaint();
                stream = scene.captureStream(30);
            }
            window.__STREAMS.push(stream);
            return stream;
        };

        window.__liveStreams = () => window.__STREAMS
            .filter(s => (s.getVideoTracks?.() || []).some(t => t.readyState === 'live')).length;
    }, { hitAfter, label: withLabel ? sample : null });
    await page.goto(`http://127.0.0.1:${port}/`, { waitUntil: 'networkidle0' });
    await page.waitForFunction(() => window.__HARNESS_READY === true, { timeout: 15000 });
    return page;
};

const liveStreams = (page) => page.evaluate(() => window.__liveStreams());
const heap = async (page) => (await page.metrics()).JSHeapUsedSize;
const lookCounter = (page) => page.evaluate(() => {
    const text = document.querySelector('.scan-live-status')?.textContent || '';
    const match = text.match(/·\s*(\d+)/);
    return match ? Number(match[1]) : 0;
});
const waitForNumber = (page, timeout = 20000) => page.waitForFunction(
    () => (document.querySelector('.mark-detected input')?.value || '').length > 0, { timeout });
const useThisNumber = (page) => page.evaluate(() => {
    [...document.querySelectorAll('button')].find(b => /Use this number/.test(b.textContent || ''))?.click();
});
const closePanel = (page) => page.evaluate(() => {
    const button = document.querySelector('.mark-camera-head button');
    if (!button) return false;
    button.click();
    return true;
});

/* ══ 1. opening the scanner ════════════════════════════════════════════
   The owner, 29 September 2026, on the round-3 scanner: "it doesn't respond
   fast when you open the scanner. It is slow. It has to be instant when you
   open the scanner and scan fast."

   So this measures the opener, in order: the tap, the camera panel, the first
   look the reader takes, the status counter starting to move, and the number
   arriving. The detector is the slow one a person creates by aiming — it needs
   eight calls before it sees the label — but NO look may be spent waiting on
   anything else. */
console.log('\n── opening the scanner (tap → panel → looking → number)');
{
    const page = await openPage({ hitAfter: 8 });
    const started = Date.now();

    await page.click('#trigger');

    await page.waitForSelector('.scan-live', { timeout: 5000 });
    const panelMs = Date.now() - started;

    await page.waitForFunction(() => window.__DETECT_CALLS > 0, { timeout: 5000 });
    const firstLookMs = Date.now() - started;

    await page.waitForFunction(
        () => /\d/.test(document.querySelector('.scan-live-status')?.textContent || ''),
        { timeout: 8000 },
    );
    const counterMs = Date.now() - started;

    await waitForNumber(page, 15000);
    const numberMs = Date.now() - started;

    console.log(`    panel ${panelMs} ms · first look ${firstLookMs} ms · counter moving ${counterMs} ms · number ${numberMs} ms`);
    check('the camera panel is up at once', panelMs <= 400, `${panelMs} ms`);
    check('the reader takes its first look within half a second', firstLookMs <= 500, `${firstLookMs} ms`);
    check('the counter moves while the person is still aiming', counterMs <= 1500, `${counterMs} ms`);
    check('a number lands in about a second', numberMs <= 2500, `${numberMs} ms`);

    await closePanel(page);
    await page.close();
}

/* ══ 1b. the second scan: a camera already warm ═══════════════════════════
   The cost a receiving desk pays most often is the START of each scan, and the
   camera is nearly all of it (measured here: 300–800 ms cold). So the camera is
   kept ready for a short window after a scan — see CAMERA_WARM_MS in the
   component. This measures what that buys: the second carton must start looking
   almost at once, and must NOT open a second camera to do it. */
console.log('\n── the second carton (camera already warm from the last scan)');
{
    const page = await openPage({ hitAfter: 4 });
    /* The window is shortened for the test; production keeps it for 45 s. */
    await page.evaluate(() => { window.__SPANHAUL_CAMERA_WARM_MS__ = 900; });

    /* Timed IN THE PAGE, from the finger to the number: measured from Node the
       numbers are mostly this harness's own round trips — the first version of
       this scenario reported 509 ms for a scan the page itself does in 148 ms. */
    await page.evaluate(() => {
        window.__WARM = { tapAt: null, lookAt: null, numberAt: null };
        const trigger = document.querySelector('#trigger');
        trigger.addEventListener('pointerdown', () => {
            window.__WARM = { tapAt: performance.now(), lookAt: null, numberAt: null };
            const watch = () => {
                if (!window.__WARM.tapAt || window.__WARM.numberAt) return;
                if ((document.querySelector('.mark-detected input')?.value || '').length > 0) {
                    window.__WARM.numberAt = performance.now();
                    return;
                }
                requestAnimationFrame(watch);
            };
            requestAnimationFrame(watch);
        }, { capture: true });
        /* The detector the component already built: patch the prototype, not the
           class, or an existing instance sails past. */
        const proto = window.BarcodeDetector.prototype;
        const original = proto.detect;
        proto.detect = function (...args) {
            if (window.__WARM.tapAt && !window.__WARM.lookAt) window.__WARM.lookAt = performance.now();
            return original.apply(this, args);
        };
    });

    /* First scan: a cold camera, and this fixture starts one instantly while a
       phone takes 300–800 ms — so the cold scan is given that delay, which the
       WARM scan never pays because it does not ask for a camera at all. */
    await page.evaluate(() => { window.__GUM_DELAY_MS = 350; });
    await page.click('#trigger');
    await waitForNumber(page, 15000);
    const cold = await page.evaluate(() => ({ ...window.__WARM }));
    await useThisNumber(page);
    await new Promise(r => setTimeout(r, 150));
    const streamsAfterFirst = await page.evaluate(() => window.__STREAMS.length);
    const warmLive = await liveStreams(page);

    /* Second scan, moments later: the same camera (the delay stands, to prove
       the warm path never waits on getUserMedia). */
    await page.evaluate(() => { window.__DETECT_CALLS = 0; });
    await page.click('#trigger');
    await waitForNumber(page, 15000);
    const warm = await page.evaluate(() => ({ ...window.__WARM }));
    const streamsAfterSecond = await page.evaluate(() => window.__STREAMS.length);

    const coldMs = Math.round(cold.numberAt - cold.tapAt);
    const warmMs = Math.round(warm.numberAt - warm.tapAt);
    const warmFirstLookMs = Math.round((warm.lookAt ?? warm.numberAt) - warm.tapAt);

    console.log(`    cold scan ${coldMs} ms (looking after ${Math.round(cold.lookAt - cold.tapAt)} ms)`
        + ` · warm scan ${warmMs} ms (looking after ${warmFirstLookMs} ms) — finger to number, timed in the page`);
    console.log(`    cameras opened: ${streamsAfterFirst} after the first scan, ${streamsAfterSecond} after the second`
        + ` · camera still live after the first scan: ${warmLive}`);

    check('the camera is kept ready after a scan (that is the point of the window)', warmLive === 1);
    check('the second scan does not open a second camera', streamsAfterSecond === streamsAfterFirst,
        `${streamsAfterFirst} → ${streamsAfterSecond}`);
    check('the second scan is looking almost at once', warmFirstLookMs <= 250, `${warmFirstLookMs} ms`);
    check('the warm carton is read in a quarter of a second', warmMs <= 400, `${warmMs} ms`);
    check('and the second carton is read faster than the first', warmMs < coldMs, `${coldMs} ms → ${warmMs} ms`);

    /* ── the camera is let go when it should be ─────────────────────────── */
    await useThisNumber(page);
    await new Promise(r => setTimeout(r, 1200));            // the warm window runs out
    const afterWindow = await liveStreams(page);
    check('the camera is put away when the warm window runs out', afterWindow === 0, `${afterWindow} still live`);

    /* Hidden tab / locked screen: the camera goes at once. */
    await page.click('#trigger');
    await new Promise(r => setTimeout(r, 300));
    await page.evaluate(() => {
        Object.defineProperty(document, 'visibilityState', { value: 'hidden', configurable: true });
        document.dispatchEvent(new Event('visibilitychange'));
    });
    await new Promise(r => setTimeout(r, 250));
    const afterHidden = await liveStreams(page);
    check('the camera is put away the moment the page is hidden', afterHidden === 0, `${afterHidden} still live`);
    await page.evaluate(() => {
        Object.defineProperty(document, 'visibilityState', { value: 'visible', configurable: true });
        document.dispatchEvent(new Event('visibilitychange'));
    });
    await closePanel(page);
    await page.close();
}

/* ══ 2. carton after carton, twenty-five times ══════════════════════════ */
console.log('\n── twenty-five scans in a row (camera reused, panel opened and closed each time)');
let failed = 0;
{
    const page = await openPage({ hitAfter: 4 });
    const cycleTimes = [];
    const seen = {};
    let worstLive = 0;
    let leakedAfterCycle = 0;
    let heapEarly = 0, heapLate = 0;

    for (let cycle = 1; cycle <= 25; cycle += 1) {
        const started = Date.now();
        await page.click('#trigger');

        /* Watch the camera DURING the scan: the peak is what matters, and the
           component stops the stream the moment it has a number. */
        let watching = true;
        let peak = 0;
        const watch = (async () => {
            while (watching) {
                try { peak = Math.max(peak, await liveStreams(page)); } catch { /* page busy */ }
                await new Promise(r => setTimeout(r, 80));
            }
        })();

        await waitForNumber(page);
        const value = await page.evaluate(() => document.querySelector('.mark-detected input')?.value || '');
        watching = false;
        await watch;
        worstLive = Math.max(worstLive, peak);
        if (value !== '79026892298094') { failed += 1; seen[value || 'nothing'] = (seen[value || 'nothing'] || 0) + 1; }
        if (cycle <= 3) console.log(`    scan ${cycle}: read ${value || 'nothing'} in ${Date.now() - started} ms`);

        /* The receiver hands the number over — which closes the panel and,
           with it, the camera. */
        await useThisNumber(page);
        await new Promise(r => setTimeout(r, 150));
        /* The camera is deliberately kept warm between cartons now; what must
           never happen is a SECOND one being opened, or one being left behind. */
        if ((await liveStreams(page)) > 1) leakedAfterCycle += 1;
        cycleTimes.push(Date.now() - started);
        if (cycle === 3) heapEarly = await heap(page);
        if (cycle === 25) heapLate = await heap(page);
    }

    const errors = page.__PAGE_ERRORS || [];
    const firstFive = cycleTimes.slice(0, 5).reduce((a, b) => a + b, 0) / 5;
    const lastFive = cycleTimes.slice(-5).reduce((a, b) => a + b, 0) / 5;
    const growthMb = (heapLate - heapEarly) / (1024 * 1024);

    if (failed) console.log(`    what came back instead: ${JSON.stringify(seen)}`);
    console.log(`    every carton: ${failed === 0 ? 'all 25 read' : `${failed} failed to read`}`
        + ` · per scan ${Math.round(firstFive)} ms first, ${Math.round(lastFive)} ms last`);
    const camerasOpened = await page.evaluate(() => window.__STREAMS.length);
    console.log(`    camera streams — most at once ${worstLive}, cycles with more than one ${leakedAfterCycle},`
        + ` cameras opened in 25 scans: ${camerasOpened}`);
    console.log(`    JS heap after scan 3 ${(heapEarly / 1048576).toFixed(1)} MB → after scan 25 ${(heapLate / 1048576).toFixed(1)} MB`
        + ` (${growthMb >= 0 ? '+' : ''}${growthMb.toFixed(1)} MB)`);
    console.log(`    page errors: ${errors.length}${errors.length ? ` — ${errors[0]}` : ''}`);

    check('all twenty-five cartons read, none dropped', failed === 0, `${failed} failures`);
    check('never more than one camera open at a time', worstLive <= 1, `most at once: ${worstLive}`);
    check('no second camera opened mid-soak', leakedAfterCycle === 0, `${leakedAfterCycle} of 25 cycles`);
    /* Twenty-five cartons through ONE camera: the warm window is what makes
       carton 25 as quick to start as carton 2. */
    check('twenty-five scans reused the camera instead of reopening it', camerasOpened <= 3,
        `${camerasOpened} camera(s) opened for 25 scans`);
    check('no page errors through the soak', errors.length === 0);
    check('the scanner does not slow down as it is used', lastFive < Math.max(firstFive * 3, 1500),
        `${Math.round(firstFive)} ms → ${Math.round(lastFive)} ms`);
    check('memory does not grow with each carton', growthMb < 12, `${growthMb.toFixed(1)} MB over 22 scans`);

    /* ── 2. the panel closed while the camera is still warming up ───────── */
    console.log('\n── the panel closed mid-start (the stream arrives with nobody to own it)');
    await page.evaluate(() => { window.__GUM_DELAY_MS = 900; window.__SPANHAUL_CAMERA_WARM_MS__ = 700; });
    await page.click('#trigger');
    await new Promise(r => setTimeout(r, 150));
    const closed = await closePanel(page);
    check('the panel closed while the camera was still warming up (the case being tested)', closed);
    await new Promise(r => setTimeout(r, 1600));           // the camera arrives late, the window runs out
    const abandoned = await liveStreams(page);
    console.log(`    camera streams still live 1.8 s after the panel was closed (window 700 ms): ${abandoned}`);
    check('a camera that arrives after the panel closed is still let go', abandoned === 0, `${abandoned} left live`);
    await page.evaluate(() => { window.__SPANHAUL_CAMERA_WARM_MS__ = 900; });

    /* and the scanner must still be usable immediately afterwards */
    await page.evaluate(() => { window.__GUM_DELAY_MS = 0; });
    await page.click('#trigger');
    await waitForNumber(page);
    const recovered = await page.evaluate(() => document.querySelector('.mark-detected input')?.value || '');
    check('the very next scan still works', recovered === '79026892298094', recovered);
    await closePanel(page);
    await new Promise(r => setTimeout(r, 1300));
    check('and its camera is put away too when the window runs out', (await liveStreams(page)) === 0);

    /* ── 3. a detector that never answers ───────────────────────────────── */
    console.log('\n── a device detector that never answers (one promise that never settles)');
    await page.evaluate(() => { window.__DETECT_HANGS = true; });
    await page.click('#trigger');
    await new Promise(r => setTimeout(r, 700));
    const asked1 = await page.evaluate(() => window.__DETECT_CALLS);
    await new Promise(r => setTimeout(r, 5000));
    const asked2 = await page.evaluate(() => window.__DETECT_CALLS);
    const hint = await page.evaluate(() => document.querySelector('.scan-live-status')?.textContent?.trim() || '');
    console.log(`    the hung detector was asked ${asked1}× then ${asked2}× — the panel says "${hint}"`);
    check('a hung detector cannot freeze the loop: it came round again', asked2 > asked1, `${asked1} → ${asked2}`);
    check('and the panel keeps telling the truth while it waits',
        /Nothing yet|Looking for a barcode|take a photo/i.test(hint), hint);
    await closePanel(page);

    /* the detector is given up on, so the ladder gets every look from here */
    await page.evaluate(() => { window.__DETECT_HANGS = false; window.__HIT_AFTER = 1e9; });
    await page.close();
}

/* ══ 4. a phone whose detector never answers, reading a real photograph ═ */
console.log('\n── after all that: a real carton photograph, live, on the ladder alone');
{
    const page = await openPage({ hitAfter: 1e9, withLabel: true });   // detector answers NOTHING
    await page.evaluate(() => { window.__SPANHAUL_CAMERA_WARM_MS__ = 900; });
    await page.click('#trigger');
    await waitForNumber(page, 25000);
    const read = await page.evaluate(() => ({
        value: document.querySelector('.mark-detected input')?.value || '',
        hasPhoto: Boolean(document.querySelector('.mark-camera-result img')?.src?.startsWith('data:image/jpeg')),
    }));
    console.log(`    read ${read.value || 'nothing'} from the live frame`
        + `${read.hasPhoto ? ', frame kept as the reference photo' : ''}`);
    check('the ladder reads a real label off the live video with no detector at all',
        read.value === '73722750131996', read.value || 'nothing');
    check('and keeps that frame as the package photo', read.hasPhoto);
    await closePanel(page);
    await new Promise(r => setTimeout(r, 1300));
    check('camera put away when the warm window runs out', (await liveStreams(page)) === 0);
    await page.close();
}

/* ══ last: heap after everything, and no leaks across pages ════════════ */
await browser.close();
server.close();

const bad = results.filter(r => !r.ok);
console.log(`\n${bad.length === 0
    ? `✓ the scanner holds up under constant use — ${results.length} checks`
    : `✗ ${bad.length} of ${results.length} checks failed: ${bad.map(b => b.label).join('; ')}`}\n`);
process.exit(bad.length === 0 ? 0 : 1);
