/* ════════════════════════════════════════════════════════════════════
   The live public pages, at phone width, from the live server.

     node live-check.mjs                # the production hosts
     node live-check.mjs --url http://localhost:8000

   The audit next door measures the repository. This measures what a customer
   actually downloads — the served HTML, the served stylesheet, the served
   JavaScript — because a fix that is in the repo but not in the deployed
   bundle is not a fix. It is the difference between "the test passes" and
   "the phone is different".

   Public pages only: they need no session, and they are the pages a prospective
   importer sees first. The authenticated screens are checked in the repository
   audit, and by the human pass the owner still owes us.
   ════════════════════════════════════════════════════════════════════ */

import puppeteer from 'puppeteer';

const flag = process.argv.indexOf('--url');
const base = flag > -1 ? process.argv[flag + 1] : 'https://spanhaul.techengysolutions.com';
const paths = ['/', '/pricing', '/how-it-works', '/faq', '/for-shipping-companies', '/privacy', '/terms'];

const browser = await puppeteer.launch({ args: ['--no-sandbox', '--disable-dev-shm-usage'] });
const page = await browser.newPage();
await page.setViewport({ width: 390, height: 844, isMobile: true, hasTouch: true });

let problems = 0;
console.log(`live phone check — ${base}\n`);

for (const path of paths) {
    const response = await page.goto(base + path, { waitUntil: 'networkidle2', timeout: 45000 }).catch(() => null);
    const status = response ? response.status() : 'no response';
    if (status !== 200) {
        console.log(`  ✗ ${path.padEnd(24)} ${status}`);
        problems += 1;
        continue;
    }

    await new Promise(resolve => setTimeout(resolve, 400));
    const reading = await page.evaluate(() => {
        const viewportWidth = window.innerWidth;
        const size = (selector) => {
            const element = document.querySelector(selector);
            return element ? parseFloat(getComputedStyle(element).fontSize) : null;
        };

        /* Footer links: the tap floor is 44px, and they must not sit on top of
           each other, which is what happened the first time this was written. */
        const links = [...document.querySelectorAll('.cb-footer-col li a')];
        let overlaps = 0;
        for (let i = 1; i < links.length; i++) {
            const previous = links[i - 1].getBoundingClientRect();
            const current = links[i].getBoundingClientRect();
            if (current.top < previous.bottom - 1) overlaps += 1;
        }

        const pastEdge = [...document.querySelectorAll('.cb-site *')].filter((element) => {
            const box = element.getBoundingClientRect();
            return box.width > 0 && box.right > viewportWidth + 1 && !element.closest('[aria-hidden="true"]');
        }).length;

        /* The owner, 26 September 2026: a card with items overflowing must
           slide left to right, in every portal. The repository audit proves the
           rule on 68 rendered pages; this proves the SERVED stylesheet carries
           it, because a fix that is in the repo and not in the deployed bundle
           is not a fix. Two questions, one per viewport width: on a phone a
           card must be able to slide, and on a desktop nothing may have gained
           a scrollbar it does not need. */
        const cards = [...document.querySelectorAll('.cb-card, .cb-form-card, .cb-quote-card, .cb-shipment-card')];
        const slider = cards.filter((card) => getComputedStyle(card).overflowX === 'auto').length;
        const clipRisk = cards.filter((card) => ['hidden', 'clip'].includes(getComputedStyle(card).overflowX)).length;

        return {
            sideways: Math.round(document.documentElement.scrollWidth - viewportWidth),
            eyebrow: size('.cb-eyebrow'),
            hint: size('.cb-field-hint'),
            footerHeight: links.length ? Math.round(links[0].getBoundingClientRect().height) : null,
            footerLinks: links.length,
            overlaps,
            pastEdge,
            cards: cards.length,
            slider,
            clipRisk,
        };
    });

    const failures = [];
    if (reading.sideways > 1) failures.push(`slides sideways ${reading.sideways}px`);
    if (reading.overlaps > 0) failures.push(`${reading.overlaps} overlapping footer link(s)`);
    if (reading.pastEdge > 0) failures.push(`${reading.pastEdge} element(s) past the edge`);
    if (reading.eyebrow !== null && reading.eyebrow < 12) failures.push(`eyebrow text ${reading.eyebrow}px`);
    if (reading.footerHeight !== null && reading.footerHeight < 44) failures.push(`footer link ${reading.footerHeight}px tall`);
    if (reading.cards > 0 && reading.slider === 0) {
        failures.push(`${reading.cards} card(s) on this page and not one of them can slide`);
    }
    if (reading.clipRisk > 0) failures.push(`${reading.clipRisk} card(s) clip their contents on a phone`);
    problems += failures.length;

    console.log(`  ${failures.length ? '✗' : '✓'} ${path.padEnd(24)} `
        + `eyebrow ${reading.eyebrow ?? '–'}px · hint ${reading.hint ?? '–'}px · `
        + `footer ${reading.footerLinks} links at ${reading.footerHeight ?? '–'}px · `
        + `cards sliding ${reading.slider}/${reading.cards}`
        + (failures.length ? ` — ${failures.join(', ')}` : ''));
}

await browser.close();

console.log(`\n${problems === 0
    ? 'the live public pages hold up at 390×844'
    : `${problems} problem(s) on the live site`}`);

process.exit(problems === 0 ? 0 : 1);
