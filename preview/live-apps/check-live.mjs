// The app each address installs — checked against the live sites.
//
// The owner, 26 September 2026: *"Can the track always remain the tracking
// portal and the spanhaul always remain the public and the freight always
// remain the staff portal and the control always remain the control portal? I
// say that because when you download any of the apps, the domain changes to
// the spanhaul or track domain."*
//
// The host map is held offline by PwaPerPortalTest; this is the same promise
// read from outside, because the thing the owner met was what a browser on his
// phone gets back — a name, an icon and a start_url served by a live host.
//
// Run it after a deploy:  node preview/live-apps/check-live.mjs
//
// It is NOT named check.mjs: preview/check-all.mjs discovers */check.mjs and the
// battery must stay offline (this one talks to the internet).
const APPS = [
    { host: 'track.techengysolutions.com', lane: 'tracking', name: 'Spanhaul Tracking', short: 'Tracking', icon: '/images/pwa-192.png' },
    { host: 'freight.techengysolutions.com', lane: 'staff', name: 'Spanhaul Staff', short: 'Staff', icon: '/images/staff-pwa-192.png' },
    { host: 'control.techengysolutions.com', lane: 'control', name: 'Spanhaul Control', short: 'Control', icon: '/images/control-pwa-192.png' },
];

const PUBLIC = 'spanhaul.techengysolutions.com';

let failures = 0;
const ok = (label, detail = '') => console.log(`  ✓ ${label}${detail ? ' — ' + detail : ''}`);
const bad = (label, detail = '') => { failures++; console.log(`  ✗ ${label}${detail ? ' — ' + detail : ''}`); };

async function get(url) {
    const res = await fetch(url, { redirect: 'manual', headers: { 'User-Agent': 'spanhaul-live-app-check' } });
    return { status: res.status, headers: res.headers, body: await res.text() };
}

const names = new Set();
const icons = new Set();

console.log('The app each address installs\n');

for (const app of APPS) {
    const url = `https://${app.host}/manifest.webmanifest`;
    let res;
    try {
        res = await get(url);
    } catch (error) {
        bad(`${app.host} answered nothing`, error.message);
        continue;
    }

    if (res.status !== 200) { bad(`${app.host}/manifest.webmanifest is ${res.status}`); continue; }

    let manifest;
    try {
        manifest = JSON.parse(res.body);
    } catch {
        bad(`${app.host}/manifest.webmanifest is not JSON`);
        continue;
    }

    names.add(manifest.name);
    icons.add(manifest.icons?.[0]?.src ?? '(none)');

    const checks = [
        [manifest.name === app.name, `name is ${manifest.name}`],
        [manifest.short_name === app.short, `short_name is ${manifest.short_name}`],
        [manifest.start_url === '/', `start_url is ${manifest.start_url} (an app opens on its own address)`],
        [manifest.scope === '/', `scope is ${manifest.scope}`],
        [manifest.icons?.[0]?.src === app.icon, `icon is ${manifest.icons?.[0]?.src}`],
        [/no-cache/.test(res.headers.get('cache-control') ?? ''), 'served no-cache (a browser cannot keep an old identity)'],
    ];

    for (const [pass, detail] of checks) {
        pass ? ok(`${app.host} — ${detail}`) : bad(`${app.host} — ${detail}`);
    }

    // The icon has to be a real picture on that webroot, not a hopeful path.
    for (const size of ['192', '512']) {
        const suffix = `pwa-${size}.png`;
        const path = app.icon.replace('192', size);
        const icon = await get(`https://${app.host}${path}`);
        icon.status === 200
            ? ok(`${app.host}${path} is served (${icon.headers.get('content-type')})`)
            : bad(`${app.host}${path} is ${icon.status}`);
        void suffix;
    }

    // …and the page has to point the browser at that manifest, not another host's.
    const page = await get(`https://${app.host}/login`);
    page.body.includes(`https://${app.host}/manifest.webmanifest`)
        ? ok(`${app.host} pages point at their own manifest`)
        : bad(`${app.host} pages do not point at their own manifest`);
}

console.log('\nThe website is not an app\n');

try {
    const manifest = await get(`https://${PUBLIC}/manifest.webmanifest`);
    manifest.status === 404
        ? ok(`${PUBLIC}/manifest.webmanifest is 404 (nothing to install)`)
        : bad(`${PUBLIC}/manifest.webmanifest is ${manifest.status}, not 404`);

    const home = await get(`https://${PUBLIC}/`);
    !/rel="manifest"/.test(home.body)
        ? ok('the website carries no manifest link')
        : bad('the website carries a manifest link');
} catch (error) {
    bad(`the website did not answer`, error.message);
}

console.log('\nOne browser, four addresses\n');
names.size === APPS.length
    ? ok(`the three portals install three differently named apps — ${[...names].join(' / ')}`)
    : bad(`the portals do not install distinct apps — ${[...names].join(' / ')}`);
icons.size === APPS.length
    ? ok('…with three different icons')
    : bad(`…but only ${icons.size} icon(s): ${[...icons].join(' / ')}`);

// The worker that caches pages must not cache the identity document, or an
// installed app could keep showing the name it had before a deploy.
const sw = await get(`https://${APPS[0].host}/sw.js`);
/url\.pathname === '\/manifest\.webmanifest'/.test(sw.body)
    ? ok('the service worker hands the manifest straight to the network')
    : bad('the service worker may still cache the manifest');
/spanhaul-v4/.test(sw.body)
    ? bad('the worker still carries the cache version that held the old shared app name')
    : ok('the old shared-identity cache version is gone');

console.log(`\n${failures === 0 ? 'ALL GOOD' : failures + ' check(s) failed'} — ${APPS.length} portals + the website\n`);
process.exit(failures === 0 ? 0 : 1);
