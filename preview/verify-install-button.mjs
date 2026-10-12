/* Install offer rules on sign-in pages: generic pages show none; a company page
   shows the app install on Android and desktop, and on iPhone opens the guide.
   Run: node preview/verify-install-button.mjs */
import { JSDOM } from 'jsdom';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { createServer } from 'vite';

const root = path.dirname(fileURLToPath(import.meta.url));
const projectRoot = path.dirname(root);

function makeDom(userAgent, platform = '', touchPoints = 0) {
    const dom = new JSDOM('<!doctype html><html><head></head><body><div id="app"></div></body></html>', { url: 'http://localhost/', pretendToBeVisual: true, userAgent });
    Object.defineProperty(dom.window.navigator, 'userAgent', { value: userAgent, configurable: true });
    Object.defineProperty(dom.window.navigator, 'platform', { value: platform, configurable: true });
    Object.defineProperty(dom.window.navigator, 'maxTouchPoints', { value: touchPoints, configurable: true });
    return dom;
}

const IPHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1';
const ANDROID = 'Mozilla/5.0 (Linux; Android 14; Pixel 7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0 Mobile Safari/537.36';
const DESKTOP = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0 Safari/537.36';

const vite = await createServer({
    root: projectRoot, logLevel: 'error', server: { middlewareMode: true }, appType: 'custom',
    resolve: { alias: [{ find: '@', replacement: path.join(projectRoot, 'resources/js') }] },
    optimizeDeps: { noDiscovery: true },
});
const { createElement, act } = await import('react');
const { createRoot } = await import('react-dom/client');
const { default: InstallAppButton } = await vite.ssrLoadModule('/resources/js/Components/InstallAppButton.jsx');

let failures = 0;
const check = (label, ok) => { console.log(`  ${ok ? '✓' : '✗'} ${label}`); if (!ok) failures += 1; };
const company = { name: 'Goldfields Translog', brand_color: '#C08A22', logo_data: null };

async function render(dom, props, withManifest) {
    Object.assign(globalThis, { window: dom.window, document: dom.window.document, navigator: dom.window.navigator, CustomEvent: dom.window.CustomEvent });
    globalThis.IS_REACT_ACT_ENVIRONMENT = true;
    if (withManifest) {
        const link = dom.window.document.createElement('link');
        link.rel = 'manifest'; link.href = '/manifest.json';
        dom.window.document.head.appendChild(link);
    }
    const container = dom.window.document.getElementById('app');
    const reactRoot = createRoot(container);
    await act(async () => { reactRoot.render(createElement(InstallAppButton, props)); });
    return { container, reactRoot };
}

console.log('Install offer on sign-in pages');

{
    const dom = makeDom(ANDROID, 'Linux armv8l', 5);
    const { container, reactRoot } = await render(dom, { companyOnly: true, className: 'on-light' }, true);
    check('generic page (no company): no install offer', container.querySelector('button') === null);
    await act(async () => reactRoot.unmount());
}
{
    const dom = makeDom(IPHONE, 'iPhone', 5);
    const { container, reactRoot } = await render(dom, { companyOnly: true, company }, false);
    const button = container.querySelector('button.install-app-button');
    check('company page on iPhone: button shown without a manifest', button !== null);
    await act(async () => { button?.click(); });
    const dialog = container.querySelector('[role="dialog"]') || dom.window.document.querySelector('[role="dialog"]');
    check('iPhone tap opens the Add to Home Screen guide', dialog !== null);
    check('guide names the company', (dialog?.textContent || '').includes('Goldfields Translog'));
    check('guide has three steps', dialog?.querySelectorAll('ol li').length === 3);
    await act(async () => reactRoot.unmount());
}
{
    const dom = makeDom(ANDROID, 'Linux armv8l', 5);
    const { container, reactRoot } = await render(dom, { companyOnly: true, company }, true);
    check('company page on Android: button shown (manifest present)', container.querySelector('button.install-app-button') !== null);
    await act(async () => reactRoot.unmount());
}
{
    const dom = makeDom(DESKTOP, 'Linux x86_64', 0);
    const { container, reactRoot } = await render(dom, { companyOnly: true, company }, false);
    check('company page on desktop without a manifest: nothing shown', container.querySelector('button') === null);
    await act(async () => reactRoot.unmount());
}

vite.close();
console.log(failures ? `\n${failures} check(s) failed` : '\nAll install-offer checks passed');
process.exit(failures ? 1 : 0);
