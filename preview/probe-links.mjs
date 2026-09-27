import puppeteer from 'puppeteer';
const b = await puppeteer.launch({ args: ['--no-sandbox','--disable-dev-shm-usage'] });
const p = await b.newPage();
await p.setViewport({ width: 390, height: 844, isMobile: true, hasTouch: true });
for (const url of ['https://track.techengysolutions.com/', 'https://spanhaul.techengysolutions.com/']) {
  await p.goto(url, { waitUntil: 'networkidle2', timeout: 45000 });
  const rows = await p.evaluate(() => [...document.querySelectorAll('a')]
    .map(a => ({ text: (a.textContent||'').trim().slice(0,26), href: a.getAttribute('href') }))
    .filter(r => r.href && !r.href.startsWith('#')));
  console.log(`\n── ${url}`);
  for (const r of rows) {
    const host = (() => { try { return new URL(r.href).host; } catch { return 'relative'; } })();
    console.log(`   ${r.text.padEnd(28)} ${host.padEnd(30)} ${r.href.slice(0, 90)}`);
  }
}
await b.close();
