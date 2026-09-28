/* Why will Chrome not install this app — and can a person install it from inside?

   Two different questions, and the owner's phone found the gap between them.

   `Page.getInstallabilityErrors` is Chrome's own verdict, in its own words — the
   same list that decides whether the browser menu says "Install app" or offers
   only "Add to Home screen" (which makes a shortcut carrying a small Chrome
   badge, not an app). The other facts below are what the page itself offers: the
   install row, the handler behind it, and whether the browser had a native
   install offer in hand.

   Run against any portal, or with no arguments for all of them:

     node installability.mjs
     node installability.mjs https://freight.techengysolutions.com/login
*/
import puppeteer from 'puppeteer';

const targets = process.argv.slice(2).length
    ? process.argv.slice(2)
    : [
        'https://freight.techengysolutions.com/login',
        'https://control.techengysolutions.com/login',
        'https://track.techengysolutions.com/',
        'https://spanhaul.techengysolutions.com/',
      ];

const browser = await puppeteer.launch({ args: ['--no-sandbox', '--disable-dev-shm-usage'] });

let failures = 0;

for (const url of targets) {
    const page = await browser.newPage();
    await page.setViewport({ width: 390, height: 844, isMobile: true, hasTouch: true });

    // Catch the browser's offer even if the page's own listener runs first.
    await page.evaluateOnNewDocument(() => {
        window.__bip = false;
        window.addEventListener('beforeinstallprompt', () => { window.__bip = true; });
    });

    let navigationError = null;
    try {
        await page.goto(url, { waitUntil: 'networkidle2', timeout: 45000 });
    } catch (error) {
        navigationError = error.message.split('\n')[0];
    }

    if (navigationError) {
        console.log(`\n${url}\n  unreachable: ${navigationError}`);
        failures += 1;
        await page.close();
        continue;
    }

    const client = await page.createCDPSession();
    const manifest = await client.send('Page.getAppManifest').catch(() => ({ errors: ['manifest unreadable'] }));
    const installability = await client.send('Page.getInstallabilityErrors').catch(() => ({ installabilityErrors: ['check failed'] }));

    const facts = await page.evaluate(async () => {
        const link = document.querySelector('link[rel="manifest"]');
        const registrations = await navigator.serviceWorker.getRegistrations();
        const swText = await fetch('/sw.js').then(r => r.text()).catch(() => '');
        // Three shells offer the tap under their own class: the staff and owner
        // sidebars, the customer layout's footer, and the public site's footer.
        const row = document.querySelector('.install-app-button, .customer-get-app, .cb-footer-get-app');
        return {
            manifestLinked: link ? link.href : null,
            serviceWorkers: registrations.map(r => ({ scope: r.scope, active: Boolean(r.active) })),
            serviceWorkerHandlesFetch: /addEventListener\(\s*['"]fetch['"]/.test(swText),
            displayMode: matchMedia('(display-mode: standalone)').matches ? 'standalone' : 'browser',
            installOfferFromBrowser: Boolean(window.__bip),
            installHandler: typeof window.spanhaulInstall,
            installReadyNow: typeof window.spanhaulInstallReady === 'function' ? window.spanhaulInstallReady() : null,
            installRow: row ? (row.textContent || '').trim() : null,
            installRowVisible: row ? Boolean(row.getClientRects().length) : false,
        };
    });

    const manifestErrors = manifest.errors || [];
    const installErrors = installability.installabilityErrors || [];

    console.log(`\n${url}`);
    console.log('  manifest errors        :', manifestErrors.length ? JSON.stringify(manifestErrors) : 'none');
    console.log('  installability errors  :', installErrors.length ? JSON.stringify(installErrors) : 'none — Chrome offers the install');
    console.log('  manifest <link>        :', facts.manifestLinked || 'not served on this page (correct for the website)');
    console.log('  service worker         :', facts.serviceWorkers.length
        ? `${facts.serviceWorkers.map(r => `${r.scope}${r.active ? ' active' : ' inactive'}`).join(', ')}, fetch handler: ${facts.serviceWorkerHandlesFetch}`
        : 'none registered');
    console.log('  display mode           :', facts.displayMode);
    console.log('  browser offered install:', facts.installOfferFromBrowser);
    console.log('  window.spanhaulInstall :', facts.installHandler);
    console.log('  install row on screen  :', facts.installRow
        ? `"${facts.installRow}"${facts.installRowVisible ? ' (visible)' : ' (present, hidden)'}`
        : 'none');

    // A portal is right when Chrome would install it and the page offers the tap.
    const isWebsite = url.includes('spanhaul.techengysolutions.com') && !url.includes('/login');
    const installable = manifestErrors.length === 0 && installErrors.length === 0;
    const offersThePath = facts.installHandler === 'function' && (isWebsite || Boolean(facts.installRow));

    if (!isWebsite && (!installable || !offersThePath)) {
        failures += 1;
        console.log('  ✗', !installable ? 'Chrome would not install this one' : 'no install row on the page');
    } else if (!isWebsite) {
        console.log('  ✓ installable, and the app offers the tap that installs it');
    } else {
        console.log('  · website: no manifest by design, nothing to install');
    }

    await page.close();
}

await browser.close();
console.log(failures === 0 ? '\nall portals answer for installation.\n' : `\n${failures} portal(s) need attention.\n`);
process.exit(failures === 0 ? 0 : 1);
