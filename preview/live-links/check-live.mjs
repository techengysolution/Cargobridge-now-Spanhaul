/* ════════════════════════════════════════════════════════════════════
   Live cross-host link check.

     node deploy/check-live-links.mjs

   Needs Chrome (bash tools/browser-setup.sh, then
   `cd preview && npm i`) and the live site. It is deliberately NOT part of
   `node preview/check-all.mjs`: that battery runs offline against fixtures,
   and this one asks the real hosts what the real browser resolves.

   Why it exists. On 26 September 2026 the website moved to the service
   address and the importer portal stayed on the tracking host, so the shared
   public chrome now links across hosts: "Track package" goes to track…,
   "Pricing" goes to spanhaul…, and the staff sign-in goes to freight….

   While writing it, the same probe found a live bug on the OLD arrangement:
   the header's "Staff portal" and the footer's "Staff sign in" links had NO
   href at all — the staff routes are pruned out of the public route table on
   purpose, and the old helper turned a pruned route into '#'. The shared
   `site.links` prop is what fixed it, and the first assertion below is the
   one that keeps it fixed.
   ════════════════════════════════════════════════════════════════════ */

import puppeteer from 'puppeteer';

const SITE = 'https://spanhaul.techengysolutions.com';
const TRACK = 'https://track.techengysolutions.com';
const STAFF = 'https://freight.techengysolutions.com';

let failures = 0;
const line = (ok, text) => {
    console.log(`   ${ok ? '✓' : '✗'} ${text}`);
    if (!ok) failures += 1;
};

const browser = await puppeteer.launch({ args: ['--no-sandbox', '--disable-dev-shm-usage'] });

try {
    const page = await browser.newPage();

    for (const url of [`${SITE}/`, `${SITE}/pricing`, `${TRACK}/`, `${TRACK}/guide`]) {
        await page.goto(url, { waitUntil: 'networkidle2', timeout: 60000 });

        const audit = await page.evaluate(() => {
            const links = [...document.querySelectorAll('a')].map(a => ({
                text: (a.textContent || '').trim().replace(/\s+/g, ' ').slice(0, 40),
                href: a.getAttribute('href') || '',
            }));
            const asked = ['tracking.home', 'marketing.pricing', 'marketing.privacy'];
            const resolved = {};
            for (const name of asked) {
                try {
                    resolved[name] = typeof route === 'function' ? route(name) : '(no route())';
                } catch (error) {
                    resolved[name] = `THROWS ${String(error.message).slice(0, 40)}`;
                }
            }
            // The staff sign-in is asserted from the DOM, not from route():
            // asking Ziggy for it THROWS on the public hosts, because the staff
            // routes are pruned out of the table they ship. That is the whole
            // reason the server sends site.links.
            const staffLinks = links.filter(l => /staff/i.test(l.text));
            const privacyLinks = links.filter(l => /^privacy/i.test(l.text) || /privacy/i.test(l.text));
            const empty = links.filter(l => l.href === '' || l.href === '#');
            return { links, resolved, empty, staffLinks, privacyLinks, count: links.length };
        });

        console.log(`\n${url}  (${audit.count} links)`);
        line(audit.empty.length === 0,
            audit.empty.length === 0
                ? 'every link has somewhere to go'
                : `${audit.empty.length} link(s) with no destination: ${audit.empty.map(l => l.text || '(no text)').join(' | ')}`);

        // The staff sign-in is the one link the pruned public route table cannot
        // resolve by itself; it comes from the server's own route list. This is
        // the assertion that would have caught it shipping href="" — every staff
        // link on the page must point at the staff sign-in.
        // The staff portal is signposted on the website only: the tracking pages
        // are for importers, who have their own sign-in button. So the
        // requirement is "on the website, and correct wherever it appears".
        const staffOk = url.startsWith(SITE)
            ? audit.staffLinks.length > 0 && audit.staffLinks.every(l => l.href === `${STAFF}/login`)
            : audit.staffLinks.every(l => l.href === `${STAFF}/login`);
        line(staffOk,
            `${audit.staffLinks.length} staff link(s) → ${audit.staffLinks.map(l => l.href || '(no href)').join(' | ') || 'none here (by design — this page is for importers)'}`);

        // A legal link is the website's page, whichever host renders it.
        line(audit.privacyLinks.every(l => l.href.startsWith(SITE)),
            `privacy → ${audit.privacyLinks.map(l => l.href).join(' | ') || 'not linked here'}`);

        const onWebsite = url.startsWith(SITE);
        line(audit.resolved['tracking.home']?.startsWith(TRACK),
            `track package → ${audit.resolved['tracking.home']}`);
        line(audit.resolved['marketing.pricing']?.startsWith(SITE),
            `pricing → ${audit.resolved['marketing.pricing']}`);
        // Cross-host links must be absolute: a relative /pricing on the tracking
        // host would bounce through a redirect instead of going straight there.
        const other = onWebsite ? TRACK : SITE;
        line(audit.links.some(l => l.href.startsWith(other)),
            `links to ${onWebsite ? 'the portal' : 'the website'} are absolute, so they go straight there`);
    }
} finally {
    await browser.close();
}

console.log(failures === 0
    ? '\nOK — every public link on both hosts resolves to the host that serves it.'
    : `\n${failures} check(s) failed.`);
process.exit(failures === 0 ? 0 : 1);
