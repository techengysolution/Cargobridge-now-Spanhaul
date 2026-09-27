import puppeteer from 'puppeteer';
const targets = [
  ['track /',        'https://track.techengysolutions.com/'],
  ['spanhaul /',     'https://spanhaul.techengysolutions.com/'],
  ['freight /',      'https://freight.techengysolutions.com/'],
];
const b = await puppeteer.launch({ args: ['--no-sandbox','--disable-dev-shm-usage'] });
const p = await b.newPage();
await p.setViewport({ width: 390, height: 844, isMobile: true, hasTouch: true });
for (const [label, url] of targets) {
  const chain = [];
  p.on('response', r => { if (r.request().isNavigationRequest()) chain.push(`${r.status()} ${r.url()}`); });
  const res = await p.goto(url, { waitUntil: 'networkidle2', timeout: 45000 }).catch(e => ({ status: () => 'ERR ' + e.message.slice(0,40) }));
  const info = await p.evaluate(() => {
    const heading = (document.querySelector('h1,h2')?.textContent || '').trim().slice(0, 80);
    const links = [...document.querySelectorAll('a')].map(a => (a.textContent || '').trim()).filter(Boolean).slice(0, 12);
    return {
      title: document.title,
      lang: document.documentElement.lang,
      heading,
      links,
      manifest: document.querySelector('link[rel=manifest]')?.href || null,
      displayMode: window.matchMedia('(display-mode: standalone)').matches,
      bodyStart: (document.body.innerText || '').replace(/\s+/g,' ').slice(0, 160),
    };
  });
  console.log(`\n── ${label}  ${res.status?.() ?? ''}`);
  console.log('   url now :', p.url());
  console.log('   nav chain:', chain.join('  →  '));
  console.log('   title   :', JSON.stringify(info.title), '| lang', info.lang);
  console.log('   heading :', JSON.stringify(info.heading));
  console.log('   text    :', JSON.stringify(info.bodyStart));
  console.log('   links   :', info.links.join(' | ').slice(0, 240));
  console.log('   manifest:', info.manifest);
  chain.length = 0;
}
await b.close();
