import puppeteer from 'puppeteer';
import fs from 'node:fs';
const b = await puppeteer.launch({ args: ['--no-sandbox','--disable-dev-shm-usage'] });
const ctx = b.defaultBrowserContext();
await ctx.overridePermissions('https://freight.techengysolutions.com', []);
const p = await b.newPage();
await p.setViewport({ width: 390, height: 844, isMobile: true, hasTouch: true });
const log = [];
p.on('response', r => { if (r.request().isNavigationRequest()) log.push(`${r.status()} ${r.url()}`); });
await p.goto('https://freight.techengysolutions.com/login', { waitUntil: 'networkidle2', timeout: 45000 });
// register the same worker the app registers, then wait for it to activate
await p.evaluate(async () => {
  const reg = await navigator.serviceWorker.register('/sw.js', { scope: '/' });
  await navigator.serviceWorker.ready;
  return reg.active ? reg.active.scriptURL : 'none';
});
await new Promise(r => setTimeout(r, 2500));
const cacheNames = await p.evaluate(async () => await caches.keys());
const cached = await p.evaluate(async () => {
  const out = {};
  for (const name of await caches.keys()) {
    const c = await caches.open(name);
    for (const req of await c.keys()) {
      const res = await c.match(req);
      const body = res ? (await res.clone().text()) : '';
      out[`${name} :: ${req.url}`] = {
        status: res?.status, redirected: res?.redirected, type: res?.type,
        title: (body.match(/<title>(.*?)<\/title>/s) || [])[1]?.trim().slice(0, 60),
        looksLike: /freight\.techengysolutions\.com\/logo|Staff login/i.test(body) ? 'FREIGHT' : (/spanhaul\.techengysolutions|Every shipment\. One clear record/i.test(body) ? 'SPANHAUL-WEBSITE' : 'other'),
        bytes: body.length,
      };
    }
  }
  return out;
});
console.log('\n── caches after a fresh install of the live staff worker');
console.log(JSON.stringify(cacheNames, null, 2));
console.log(JSON.stringify(cached, null, 2));

// now: offline navigation to the app's start URL — what does the worker serve?
await p.setOfflineMode(true);
const offline = await p.goto('https://freight.techengysolutions.com/', { waitUntil: 'domcontentloaded', timeout: 30000 }).catch(e => ({ status: () => 'ERR:' + e.message.slice(0, 50) }));
const served = await p.evaluate(() => ({
  url: location.href,
  title: document.title,
  host: location.host,
  heading: (document.querySelector('h1,h2')?.textContent || '').trim().slice(0, 60),
  firstText: (document.body.innerText || '').replace(/\s+/g,' ').slice(0, 140),
}));
console.log('\n── OFFLINE navigation to https://freight.techengysolutions.com/');
console.log('   status:', offline.status?.() ?? '(loaded from worker)');
console.log(JSON.stringify(served, null, 2));
await p.setOfflineMode(false);
await b.close();
