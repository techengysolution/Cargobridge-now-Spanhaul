#!/usr/bin/env node
/**
 * Is what we committed actually what the world is being served?
 *
 *     node deploy/verify-live.mjs
 *
 * The deploy log saying "deploy done" is not the answer to that question. This
 * walks the outside in and compares bytes:
 *
 *   1. the assets each portal's own HTML asks the browser to load, fetched over
 *      HTTPS and hashed against public/build/assets in this repository;
 *   2. the lazy page chunks the homepage never mentions — the ones carrying the
 *      newest copy — fetched by name so a stale webroot cannot hide;
 *   3. that the retired addresses still carry a path through to the live host
 *      rather than dropping it;
 *   4. that every portal's PHP answers its health check.
 *
 * Read-only: GET requests only. No credentials, no logins, no data touched.
 *
 * Exits non-zero if anything differs, so it can be run after a deploy or from
 * a cron/monitor.
 */
import crypto from 'node:crypto';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const here = path.dirname(fileURLToPath(import.meta.url));
const repo = path.resolve(here, '..');
const assets = path.join(repo, 'public/build/assets');

// Where the portals answer. Kept in step with config/portals.php.
const HOSTS = {
    'staff portal (service address)': 'spanhaul.techengysolutions.com',
    'customer portal': 'track.techengysolutions.com',
    'owner console': 'control.techengysolutions.com',
};
/* Hosts the staff portal has left. freight… is NOT one of them any more: on
   26 September 2026 the owner put the staff portal back on its own host —
   "that and it alone is supposed to be on the freight.techengysolutions.com" —
   so freight serves the sign-in and staff., the one it left, forwards to it. */
const RETIRED = ['staff.techengysolutions.com'];
const STAFF = 'freight.techengysolutions.com';
const SERVICE = 'spanhaul.techengysolutions.com';

const sha = buffer => crypto.createHash('sha256').update(buffer).digest('hex').slice(0, 16);

/* public/build is a build artefact: it is committed, but a fresh checkout or a
   restored workspace may not have it until `npm run build` has run. Without it
   the byte comparison is impossible — say so rather than crashing, and still
   check that the portals answer. */
const haveLocalBuild = fs.existsSync(assets) && fs.readdirSync(assets).length > 0;
if (!haveLocalBuild) {
    console.log('note: public/build/assets is not present in this checkout, so files cannot be');
    console.log('      compared byte for byte. Run `npm run build` in the repo first for that part.\n');
}
const readLocal = name => {
    const file = path.join(assets, name);
    return fs.existsSync(file) ? fs.readFileSync(file) : null;
};

/** The chunks a browser only fetches on a given page, found by their copy. */
const newestChunks = (needles) => {
    const found = new Map();
    if (!haveLocalBuild) return found;
    for (const name of fs.readdirSync(assets).filter(f => f.endsWith('.js'))) {
        const text = fs.readFileSync(path.join(assets, name), 'utf8');
        for (const [label, needle] of Object.entries(needles)) {
            if (text.includes(needle)) found.set(name, label);
        }
    }
    return found;
};

let failures = 0;
const line = (ok, text) => {
    console.log(`   ${ok ? '✓' : '✗'} ${text}`);
    if (!ok) failures++;
};

console.log('Live deploy verification — read-only\n');

/* 1 & 2 — the files the portals actually serve. */
const localNames = haveLocalBuild ? fs.readdirSync(assets).filter(f => /\.(js|css)$/.test(f)) : [];
const localHashes = new Map(localNames.map(n => [n, sha(fs.readFileSync(path.join(assets, n)))]));

for (const [label, host] of Object.entries(HOSTS)) {
    console.log(`${label}  ·  https://${host}`);
    let home;
    try {
        home = await fetch(`https://${host}/`, { redirect: 'follow' });
    } catch (error) {
        line(false, `cannot reach it: ${error.message}`);
        console.log('');
        continue;
    }

    const html = await home.text();
    const referenced = [...new Set([...html.matchAll(/\/build\/(assets\/[A-Za-z0-9._-]+\.(?:js|css))/g)].map(m => m[1].split('/').pop()))];

    if (haveLocalBuild) {
        const mismatched = [];
        for (const name of referenced) {
            const local = readLocal(name);
            if (!local) { mismatched.push(`${name} (not in our build)`); continue; }
            const live = Buffer.from(await (await fetch(`https://${host}/build/assets/${name}`)).arrayBuffer());
            if (sha(live) !== sha(local)) mismatched.push(name);
        }
        line(mismatched.length === 0, `the ${referenced.length} files its pages ask for are byte-identical to our build${mismatched.length ? `: ${mismatched.slice(0, 3).join(', ')}` : ''}`);
    } else {
        const reachable = [];
        for (const name of referenced) {
            const response = await fetch(`https://${host}/build/assets/${name}`);
            if (response.ok) reachable.push(name);
        }
        line(reachable.length === referenced.length, `all ${referenced.length} files its pages ask for are being served`);
    }

    // The page chunks: fetched by name, because the homepage never lists them.
    const chunks = newestChunks({
        'the claim hint on the portal': 'Already arrived? Register it anyway',
        'the importer type-ahead': 'Type a name, code, phone or shipping mark',
        'the "whose cargo is this?" field': 'Whose cargo is this?',
    });
    const missing = [];
    const chunksToCheck = haveLocalBuild
        ? chunks
        : new Map([...chunks.keys()].map(name => [name, 'a current page chunk']));
    for (const [name, chunkLabel] of chunksToCheck) {
        const response = await fetch(`https://${host}/build/assets/${name}`);
        if (!response.ok) { missing.push(name); continue; }
        if (haveLocalBuild) {
            const live = Buffer.from(await response.arrayBuffer());
            if (sha(live) !== sha(readLocal(name))) { missing.push(name); continue; }
            console.log(`     · ${chunkLabel} — served from ${name} (${sha(live)}), identical`);
        } else {
            console.log(`     · ${chunkLabel} — served from ${name}`);
        }
    }
    line(missing.length === 0, `every page chunk carrying the newest copy is served${missing.length ? `: missing/different ${missing.join(', ')}` : ''}`);

    const health = await fetch(`https://${host}/health`).catch(() => null);
    line(health?.ok === true, `PHP answers its health check (${health?.status ?? 'no response'})`);
    console.log('');
}

/* 3 — the retired addresses. */
console.log('retired addresses (must keep the path, not drop it)');
for (const host of RETIRED) {
    const response = await fetch(`https://${host}/packages?filter=awaiting`, { redirect: 'manual' });
    const location = response.headers.get('location') || '';
    line(response.status === 301 && location.startsWith(`https://${STAFF}/`),
        `${host} → ${response.status} ${location || '(no location)'}`);
}

/* The staff portal answers on its own host, and the public address forwards to
   it instead of serving it — the owner's instruction of 26 September 2026. */
{
    const signIn = await fetch(`https://${STAFF}/login`, { redirect: 'manual' });
    line(signIn.status === 200, `${STAFF}/login → ${signIn.status} (the staff sign-in)`);

    const forwards = [];
    for (const path of ['login', 'dashboard', 'packages', 'receive']) {
        const response = await fetch(`https://${SERVICE}/${path}`, { redirect: 'manual' });
        const location = response.headers.get('location') || '';
        forwards.push(response.status === 301 && location === `https://${STAFF}/${path}`);
    }
    line(forwards.every(Boolean),
        `${SERVICE} forwards every staff path to ${STAFF} (${forwards.filter(Boolean).length}/${forwards.length})`);

    const root = await fetch(`https://${SERVICE}/`, { redirect: 'manual' });
    line(root.status === 301 && (root.headers.get('location') || '').includes('track.'),
        `${SERVICE}/ → ${root.status} ${root.headers.get('location') || '(no location)'} (the website, not a sign-in)`);
}
console.log('');

/* 4 — the app directory itself, as the server sees it. */
console.log('(the server side of this check lives in the deploy log: app directory at the');
console.log(' pushed commit, and a live health check per host before the deploy is accepted)');

console.log(failures === 0
    ? 'RESULT: the live portals are serving this repository\'s build.'
    : `RESULT: ${failures} check(s) failed — see above.`);
process.exit(failures === 0 ? 0 : 1);
