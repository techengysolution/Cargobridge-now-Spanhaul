/* ════════════════════════════════════════════════════════════════════
   What an installed app actually opens, on the real hosts.

     node live.mjs                        # every portal, the live hosts
     node live.mjs --url http://localhost:8000 --lane staff

   The owner, 26 September 2026: *"I go back to open the freight portal, it
   reloads and then lands me on the … public page … let this kind of thing
   stop."*

   This harness exists because that was a real defect in our own service
   worker and no other check could see it. `cache.put(request, response)`
   keys a body by the URL that was ASKED FOR, while `fetch()` follows
   redirects and returns the page that ANSWERED — so a navigation through a
   redirect stored another address's page under this app's own URL. An
   installed app then served a page from a different portal out of its own
   cache, and it survived deploys, because the URL was ours and the bytes
   were somebody else's.

   So this drives the real thing: it registers the live worker exactly as the
   app does, then asks the two questions that matter.

     1. IDENTITY — for each portal, the manifest's start_url is on that
        portal's own host, and opening it lands on that host (no cross-host
        redirect anywhere in the chain).
     2. THE CACHE — whatever the worker has stored, every entry is a page or
        asset of THIS host. A body mentioning another portal's host under this
        host's URL is the bug, stated as a measurement.
     3. OFFLINE — with the network cut, opening the app's start_url serves
        this portal's own page (or our /offline screen), never a foreign one.
   ════════════════════════════════════════════════════════════════════ */

import puppeteer from 'puppeteer';

const flag = process.argv.indexOf('--url');
const base = flag > -1 ? process.argv[flag + 1] : null;
const laneFlag = process.argv.indexOf('--lane');
const onlyLane = laneFlag > -1 ? process.argv[laneFlag + 1] : null;

const LANES = [
    { lane: 'tracking', name: 'Spanhaul Tracking', host: 'track.techengysolutions.com', expect: 'track' },
    { lane: 'staff', name: 'Spanhaul Staff', host: 'freight.techengysolutions.com', expect: 'freight' },
    { lane: 'control', name: 'Spanhaul Control', host: 'control.techengysolutions.com', expect: 'control' },
].filter(entry => !onlyLane || entry.lane === onlyLane);

const OTHER_HOSTS = ['freight.techengysolutions.com', 'track.techengysolutions.com',
    'control.techengysolutions.com', 'spanhaul.techengysolutions.com'];

let checks = 0;
let failures = 0;
const assert = (label, condition, detail = '') => {
    checks += 1;
    if (condition) console.log(`  ✓ ${label}`);
    else { failures += 1; console.log(`  ✗ ${label}${detail ? ` — ${detail}` : ''}`); }
};

// Can we even see them from here? A build sandbox cannot; a phone can. An
// unreachable host is not a failure of the app, so it is reported as a skip and
// the caller decides.
if (!base) {
    let reachable = 0;
    for (const entry of LANES) {
        try {
            const probe = await fetch(`https://${entry.host}/manifest.webmanifest`,
                { signal: AbortSignal.timeout(10000), cache: 'no-store' });
            if (probe.ok) reachable += 1;
        } catch { /* not reachable from here */ }
    }
    if (reachable === 0) {
        console.log('\nSKIPPED — none of the live hosts answered from here.');
        console.log('This half of the harness verifies a DEPLOY; run it where the hosts are visible:');
        console.log('  node preview/app-launch/live.mjs');
        process.exit(2);
    }
    console.log(`\n(${reachable} of ${LANES.length} live hosts answered)\n`);
}

const browser = await puppeteer.launch({ args: ['--no-sandbox', '--disable-dev-shm-usage'] });
console.log(`\nInstalled-app launch${base ? ` — ${base}` : ' — the live hosts'}\n`);

for (const entry of LANES) {
    const origin = base ? base.replace(/\/$/, '') : `https://${entry.host}`;
    const page = await browser.newPage();
    await page.setViewport({ width: 390, height: 844, isMobile: true, hasTouch: true });

    const chain = [];
    page.on('response', response => {
        if (response.request().isNavigationRequest()) chain.push(`${response.status()} ${response.url()}`);
    });

    console.log(`── ${entry.name} (${origin})`);

    // Land on the host first: a page created from nothing has a null origin, so
    // a fetch from it is cross-origin and fails as a bare NetworkError (the same
    // trap preview/cjk-font hit). Then read the manifest — the app's identity —
    // from the host's own context.
    await page.goto(`${origin}/`, { waitUntil: 'domcontentloaded', timeout: 45000 }).catch(() => {});
    chain.length = 0;

    const manifest = await page.evaluate(async (url) => {
        const res = await fetch(url, { cache: 'no-store' });
        return { ok: res.ok, body: res.ok ? await res.json() : null };
    }, `${origin}/manifest.webmanifest`).catch(error => ({ ok: false, error: String(error.message) }));

    if (!manifest.ok) {
        assert(`${entry.name}: manifest served`, false, manifest.error || 'not ok');
        await page.close();
        continue;
    }

    assert(`${entry.name}: names itself`, manifest.body.name === entry.name, manifest.body.name);
    assert(`${entry.name}: opens its own address (start_url)`,
        manifest.body.start_url === '/' || manifest.body.start_url === '/login',
        manifest.body.start_url);
    assert(`${entry.name}: stays inside its own scope`, manifest.body.scope === '/', manifest.body.scope);

    // Open the start_url the way the installed app does.
    const startUrl = `${origin}${manifest.body.start_url}`;
    chain.length = 0;
    const response = await page.goto(startUrl, { waitUntil: 'networkidle2', timeout: 45000 }).catch(() => null);
    const landed = await page.evaluate(() => ({
        host: location.host,
        url: location.href,
        title: document.title,
        text: (document.body.innerText || '').replace(/\s+/g, ' ').slice(0, 120),
    }));

    assert(`${entry.name}: lands on its own host, not another portal's`,
        landed.host === new URL(origin).host, `${startUrl} → ${landed.url}`);
    assert(`${entry.name}: never redirected to another portal`,
        !chain.some(line => OTHER_HOSTS.some(host => host !== landed.host && line.includes(host))),
        chain.join(' → '));

    // The worker, registered the way the app registers it.
    await page.evaluate(async () => {
        const reg = await navigator.serviceWorker.register('/sw.js', { scope: '/' });
        await navigator.serviceWorker.ready;
        return reg.active ? 'active' : 'pending';
    }).catch(error => console.log('   (worker not registered:', String(error.message).slice(0, 60), ')'));
    await new Promise(resolve => setTimeout(resolve, 2500));

    const cache = await page.evaluate(async () => {
        const out = { names: await caches.keys(), entries: [] };
        for (const name of out.names) {
            const store = await caches.open(name);
            for (const request of await store.keys()) {
                const response = await store.match(request);
                const body = response ? await response.clone().text() : '';
                const canonical = (body.match(/rel="canonical"[^>]*href="([^"]+)"/) || [])[1] || null;
                out.entries.push({
                    url: request.url,
                    bytes: body.length,
                    redirected: response?.redirected ?? null,
                    // Where the page says IT lives. Our pages render
                    // <link inertia="canonical" rel="canonical" href="https://<host>">,
                    // which is the honest way to ask "whose page is this?" — a
                    // body scan for other hosts' names is not: every page in this
                    // product links to the other portals on purpose.
                    canonicalHost: canonical ? new URL(canonical).host : null,
                    isHtml: /<html|<!doctype html/i.test(body.slice(0, 200)),
                });
            }
        }
        return out;
    });

    const ownHost = new URL(origin).host;
    const foreign = cache.entries.filter(item =>
        item.isHtml && item.canonicalHost && item.canonicalHost !== ownHost);

    assert(`${entry.name}: the worker's cache is registered under a version of its own`,
        cache.names.every(name => name.startsWith('spanhaul-v')), cache.names.join(', '));
    assert(`${entry.name}: every cached page is this portal's own page`,
        foreign.length === 0,
        foreign.map(item => `${item.url} is ${item.canonicalHost}'s page`).join(' · '));
    assert(`${entry.name}: nothing in the cache came through a redirect`,
        cache.entries.every(item => item.redirected !== true),
        cache.entries.filter(item => item.redirected === true).map(item => item.url).join(' · '));

    // And with the network cut: the app must still be itself.
    await page.setOfflineMode(true);
    let offlinePage = null;
    try {
        offlinePage = await page.goto(startUrl, { waitUntil: 'domcontentloaded', timeout: 30000 });
    } catch {
        offlinePage = null;
    }
    const offline = await page.evaluate(() => ({
        host: location.host,
        url: location.href,
        text: (document.body.innerText || '').replace(/\s+/g, ' ').slice(0, 120),
        isOfflineScreen: /offline/i.test(document.title),
    }));
    await page.setOfflineMode(false);

    assert(`${entry.name}: opens offline as itself — same host, or our offline screen`,
        offline.host === new URL(origin).host,
        `served ${offline.url}`);
    assert(`${entry.name}: the offline page is never another portal's page`,
        offline.isOfflineScreen || !OTHER_HOSTS.some(host => host !== offline.host && offline.text.includes(host)),
        offline.text || '(empty)');

    await page.close();
}

await browser.close();

/* ── And the last rung: an old icon that opens the WEBSITE as an app ─────
   The website deliberately has no manifest, but a home-screen icon can still
   point at it — Chrome's own "add to home screen" makes a shortcut of whatever
   page you were looking at, and this address has been behind the portals'
   icons at various times. Someone who taps that sees a marketing page inside an
   app window and concludes the app is broken. So in an app window only, the
   website says what it is and hands them the two portals. In a browser tab it
   says nothing. Verified live, in a real app window (`--app` is what puts a
   page in one; there is no other way to get here from a test). */
if (!base) {
    console.log('── spanhaul.techengysolutions.com — opened as an app');
    const website = 'https://spanhaul.techengysolutions.com/';
    const chrome = await puppeteer.launch({
        args: ['--no-sandbox', '--window-size=390,844', `--app=${website}`],
    });
    await new Promise(resolve => setTimeout(resolve, 4000));
    const pages = await chrome.pages();
    const window_ = pages.find(one => one.url().includes('spanhaul.techengysolutions.com')) || pages[0];
    await window_.setViewport({ width: 390, height: 844, isMobile: true, hasTouch: true });
    await window_.waitForSelector('.cb-wrong-app', { timeout: 20000 }).catch(() => {});

    const rescue = await window_.evaluate(() => {
        const notice = document.querySelector('.cb-wrong-app');
        return {
            runningAsApp: matchMedia('(display-mode: standalone)').matches,
            shown: Boolean(notice) && notice.offsetHeight > 0,
            said: notice ? notice.innerText.replace(/\s+/g, ' ').trim() : '',
            offers: notice ? [...notice.querySelectorAll('a')].map(a => a.getAttribute('href')) : [],
        };
    });

    assert('website: a home-screen icon that opens it as an app is told what it is looking at',
        rescue.runningAsApp && rescue.shown, JSON.stringify(rescue));
    assert('website: and both portals are one tap away',
        rescue.offers.includes('https://freight.techengysolutions.com/login')
        && rescue.offers.includes('https://track.techengysolutions.com/login'),
        rescue.offers.join(', '));

    // In a plain tab it must say nothing at all — the website is not a nanny.
    const tab = await chrome.newPage();
    await tab.setViewport({ width: 390, height: 844, isMobile: true, hasTouch: true });
    await tab.goto(website, { waitUntil: 'domcontentloaded' });
    const quiet = await tab.evaluate(() => {
        const notice = document.querySelector('.cb-wrong-app');
        return { runningAsApp: matchMedia('(display-mode: standalone)').matches, shown: Boolean(notice) };
    });
    assert('website: says nothing at all in a browser tab', !quiet.runningAsApp && !quiet.shown,
        JSON.stringify(quiet));

    await chrome.close();
}

console.log(`\n${failures === 0
    ? `PASS — ${checks} checks: every portal's app opens its own address, online and offline.`
    : `${failures} of ${checks} checks failed.`}`);
process.exit(failures === 0 ? 0 : 1);
