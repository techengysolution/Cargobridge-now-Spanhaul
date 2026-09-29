/* ════════════════════════════════════════════════════════════════════
   The service worker, put on trial directly.

     node sw-semantics.mjs

   The owner's report — *"I go back to open the freight portal, it reloads
   and then lands me on the … public page"* — was a defect in this worker, and
   it survived every deploy because the poisoned entry was stored under the
   APP'S OWN URL: the page inside it came from somewhere else.

   `cache.put(request, response)` keys a body by the URL that was ASKED FOR.
   `fetch()` follows redirects and returns the page that ANSWERED. Put those
   two facts together and an address that redirects can have its destination's
   page filed under our address, permanently.

   So this harness takes the worker's actual source — extracted from
   PwaController, not a copy — and runs the failing shape against it. The old
   version is required to FAIL (that is the bug, reproduced without touching a
   live host) and the shipped version is required to PASS. A change that
   re-broke this would show up here as v7 going red.
   ════════════════════════════════════════════════════════════════════ */

import puppeteer from 'puppeteer';
import http from 'node:http';
import fs from 'node:fs';

const REPO = new URL('../..', import.meta.url).pathname.replace(/\/$/, '');

/** Pull the literal worker source out of a PwaController revision. */
function extract(php, where) {
    const match = php.match(/<<<'JS'\n([\s\S]*?)\nJS;/);
    if (!match) throw new Error(`worker source not found in ${where}`);
    return match[1];
}

// The working tree, as it stands — that is what we are about to ship…
const SHIPPED = extract(
    fs.readFileSync(`${REPO}/app/Http/Controllers/PwaController.php`, 'utf8'), 'the working tree');
/* …and the version that was live while the owner was complaining.

   PINNED IN THE REPO, not fetched from git history. It used to be read with
   `git show 587c51b9:…`, which broke the day the workspace was slimmed: the
   local clone is deliberately shallow now (the pack was 48 MB of history that
   no build needs), so an old commit is simply not here. A harness that cannot
   run is worse than one that carries 4 KB of evidence, and this file is
   evidence — the exact source whose defect the owner reported, kept so the
   reproduction cannot quietly disappear with a trimmed history. */
const OLD_SOURCE = `${REPO}/preview/app-launch/old-worker-587c51b9.js.txt`;
const OLD = extract(fs.readFileSync(OLD_SOURCE, 'utf8'), 'the pinned old revision (587c51b9)');

if (!OLD.includes('c.put(event.request, copy)')) {
    throw new Error("the old revision does not contain the bug this harness is about — check the revision");
}

let checks = 0;
let failures = 0;
const assert = (label, condition, detail = '') => {
    checks += 1;
    if (condition) console.log(`  ✓ ${label}`);
    else { failures += 1; console.log(`  ✗ ${label}${detail ? ` — ${detail}` : ''}`); }
};

// ── A portal whose front door redirects, which is exactly what happened ──
const PAGES = {
    '/welcome': '<!doctype html><title>Moved</title><h1>ELSEWHERE — this is the page the redirect lands on</h1>',
    '/offline': '<!doctype html><title>Offline</title><h1>OUR OFFLINE SCREEN</h1>',
    '/login': '<!doctype html><title>Sign in</title><h1>SIGN IN TO THIS PORTAL</h1>',
    '/dashboard': '<!doctype html><title>Dashboard</title><h1>THIS PORTAL DASHBOARD</h1>',
};

let currentWorker = SHIPPED;
const server = http.createServer((request, response) => {
    const url = new URL(request.url, 'http://localhost');

    if (url.pathname === '/sw.js') {
        response.writeHead(200, { 'Content-Type': 'application/javascript' });
        return response.end(currentWorker);
    }
    if (url.pathname === '/') {                      // the redirect, as on the live host
        response.writeHead(302, { Location: '/welcome' });
        return response.end();
    }
    const body = PAGES[url.pathname];
    if (!body) { response.writeHead(404); return response.end('not found'); }
    response.writeHead(200, { 'Content-Type': 'text/html' });
    response.end(body);
});

await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
const PORT = server.address().port;
const origin = `http://127.0.0.1:${PORT}`;

/* Chrome's own "offline" does not reach a service worker — the worker keeps its
   own network context, so a fetch inside it still answers while the page
   believes it is offline. (Found the hard way: the first run of this harness
   showed the worker replying 302 to a navigation that was supposedly offline.)
   The only honest offline is a network that is really gone, so this scenario
   stops the server. */
const cutNetwork = () => new Promise(resolve => {
    server.closeAllConnections?.();
    server.close(() => resolve());
});
const restoreNetwork = () => new Promise(resolve => server.listen(PORT, '127.0.0.1', resolve));
console.log(`\nThe service worker on trial — ${origin}\n`);

const browser = await puppeteer.launch({ args: ['--no-sandbox', '--disable-dev-shm-usage'] });

async function scenario(label, source) {
    currentWorker = source;
    const page = await browser.newPage();
    await page.setViewport({ width: 390, height: 844, isMobile: true, hasTouch: true });
    // Chrome keeps its own HTTP cache, and puppeteer's "offline" leaves it
    // readable — which would answer a navigation without the worker saying a
    // word and make this trial meaningless in either direction.
    await page.setCacheEnabled(false);

    await page.goto(`${origin}/login`, { waitUntil: 'domcontentloaded' });
    await page.evaluate(async () => {
        await navigator.serviceWorker.register('/sw.js', { scope: '/' });
        await navigator.serviceWorker.ready;
    });
    await new Promise(resolve => setTimeout(resolve, 1500));

    // A normal, honest visit to the front door. Online, both versions show the
    // same thing — the redirect is followed as it always was.
    await page.goto(`${origin}/`, { waitUntil: 'networkidle2' });
    const online = await page.evaluate(() => location.pathname);
    await page.goto(`${origin}/login`, { waitUntil: 'networkidle2' });   // a page that should be cached
    await new Promise(resolve => setTimeout(resolve, 800));

    const stored = await page.evaluate(async () => {
        const out = [];
        out.names = await caches.keys();
        for (const name of await caches.keys()) {
            const store = await caches.open(name);
            for (const request of await store.keys()) {
                const response = await store.match(request);
                out.push({
                    key: new URL(request.url).pathname,
                    servedAs: response ? new URL(response.url).pathname : null,
                    redirected: response?.redirected ?? null,
                    body: response ? (await response.clone().text()).slice(0, 60) : '',
                });
            }
        }
        return out;
    });
    const cacheNames = stored.names || [];
    delete stored.names;

    // Now the network goes away, and the person taps the app's own icon: the
    // front door address, offline.
    const hops = [];
    page.on('response', response => {
        if (!response.request().isNavigationRequest()) return;
        hops.push({
            url: new URL(response.url()).pathname,
            status: response.status(),
            fromWorker: response.fromServiceWorker(),
            via: response.request().redirectChain().map(step => new URL(step.url()).pathname),
        });
    });
    const workerState = await page.evaluate(async () => {
        const reg = await navigator.serviceWorker.getRegistration();
        return { controlled: Boolean(navigator.serviceWorker.controller), state: reg?.active?.state || null };
    });
    hops.length = 0;
    // The network is gone for real now; no renderer-level offline flag, so the
    // navigation goes through the worker exactly as it does on a phone with no
    // signal.
    await cutNetwork();
    await page.goto(`${origin}/`, { waitUntil: 'domcontentloaded', timeout: 20000 }).catch(() => {});
    console.log(`  [diagnostic] offline navigation to / — worker ${JSON.stringify(workerState)}, answered by ${JSON.stringify(hops)}`);
    const read = async () => {
        for (let attempt = 0; attempt < 3; attempt += 1) {
            try {
                return await page.evaluate(() => ({
                    path: location.pathname,
                    text: (document.body.innerText || '').replace(/\s+/g, ' ').slice(0, 70),
                }));
            } catch { await new Promise(resolve => setTimeout(resolve, 500)); }
        }
        return { path: '?', text: '' };
    };
    const offline = await read();

    // And a page we did visit should still open from the worker's cache.
    await page.goto(`${origin}/login`, { waitUntil: 'domcontentloaded', timeout: 20000 }).catch(() => {});
    const offlineLogin = await read();
    await restoreNetwork();
    await page.close();

    return { label, online, stored, cacheNames, offline, offlineLogin };
}

const old = await scenario('v6 (as it shipped on 26 September)', OLD);
console.log(`  [diagnostic] v6 stored: ${JSON.stringify(old.stored.map(i => ({ key: i.key, servedAs: i.servedAs, redirected: i.redirected })))}`);
const now = await scenario('v7 (what we are shipping)', SHIPPED);

// ── v6 must reproduce the defect. If it does not, this harness is lying
//    about something and its green run below means nothing.
console.log("v6 — the version the owner's phone was running");
const poisoned = old.stored.find(item => item.key === '/' && item.servedAs !== '/');
assert("stores the redirect's destination body under the front-door URL",
    Boolean(poisoned), JSON.stringify(old.stored));
assert('that stored response remembers it came from another address',
    poisoned?.redirected === true, JSON.stringify(poisoned));
const oldOffline = old.offline;
const outcome = /OUR OFFLINE SCREEN/.test(oldOffline.text) ? 'our own page'
    : /ELSEWHERE/.test(oldOffline.text) ? "the redirect destination's page"
    : 'a network error';
assert("OFFLINE, the app's front door does not open as itself",
    outcome !== 'our own page',
    `${outcome} — ${oldOffline.path} · ${oldOffline.text}`);
console.log(`  [what the owner lived with] front door, offline → ${outcome}`);

// ── v7 must not.
console.log('\nv7 — the version we are shipping');
console.log(`  [diagnostic] v7 stored: ${JSON.stringify(now.stored.map(i => ({ key: i.key, servedAs: i.servedAs, redirected: i.redirected })))}`);
console.log(`  (online the front door still follows the redirect: ${now.online})`);
const vendored = now.stored.find(item => item.key === '/');
assert('keeps NOTHING for an address whose page arrived through a redirect',
    !vendored, JSON.stringify(vendored));
assert("OFFLINE, the app's front door shows OUR page — never the redirect's destination",
    /OUR OFFLINE SCREEN/.test(now.offline.text),
    `${now.offline.path} · ${now.offline.text}`);
assert('a page of ours is still cached, under its own address',
    now.stored.some(item => item.key === '/login' && item.servedAs === '/login' && item.redirected === false),
    JSON.stringify(now.stored));
assert("and it still opens offline — the worker's real job is intact",
    now.offlineLogin.path === '/login' && /SIGN IN TO THIS PORTAL/.test(now.offlineLogin.text),
    `${now.offlineLogin.path} · ${now.offlineLogin.text}`);

await browser.close();
server.close();

assert('an app still running the old worker heals itself, with no reinstall',
    !now.cacheNames.includes('spanhaul-v6-cache')
    && now.cacheNames.every(name => name.startsWith('spanhaul-v7')),
    `caches left behind: ${now.cacheNames.join(', ') || '(none)'}`);

console.log(`\n${failures === 0
    ? `PASS — ${checks} checks: the defect is reproduced on v6 and closed on v7.`
    : `${failures} of ${checks} checks failed.`}`);
process.exit(failures === 0 ? 0 : 1);
