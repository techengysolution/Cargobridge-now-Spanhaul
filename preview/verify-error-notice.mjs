/* Checks the general error notice: validation errors, server errors and network
   failures all become a visible alert. Run: node preview/verify-error-notice.mjs */
import { JSDOM } from 'jsdom';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { createServer } from 'vite';

const root = path.dirname(fileURLToPath(import.meta.url));
const projectRoot = path.dirname(root);
const dom = new JSDOM('<!doctype html><html><body><div id="app"></div></body></html>', { url: 'http://localhost/', pretendToBeVisual: true });
Object.assign(globalThis, { window: dom.window, document: dom.window.document, navigator: dom.window.navigator, CustomEvent: dom.window.CustomEvent, HTMLElement: dom.window.HTMLElement });
globalThis.IS_REACT_ACT_ENVIRONMENT = true;

const { createElement, act } = await import('react');
const { createRoot } = await import('react-dom/client');

const vite = await createServer({
    root: projectRoot, logLevel: 'error', server: { middlewareMode: true }, appType: 'custom',
    resolve: { alias: [
        { find: '@', replacement: path.join(projectRoot, 'resources/js') },
        { find: /^@inertiajs\/react$/, replacement: path.join(root, 'inertia-events-stub.jsx') },
    ] },
    optimizeDeps: { noDiscovery: true },
});
const stub = await vite.ssrLoadModule('/preview/inertia-events-stub.jsx');
const { installErrorNotices } = await vite.ssrLoadModule('/resources/js/lib/errorNotice.js');
const { default: ErrorNotice } = await vite.ssrLoadModule('/resources/js/Components/ErrorNotice.jsx');

let failures = 0;
const check = (label, ok) => { console.log(`  ${ok ? '✓' : '✗'} ${label}`); if (!ok) failures += 1; };

const container = document.getElementById('app');
const reactRoot = createRoot(container);
await act(async () => { reactRoot.render(createElement(ErrorNotice)); });
const alertText = () => container.querySelector('[role="alert"]')?.textContent || '';

installErrorNotices({ requestFailedMessage: 'The request failed. Check your connection and try again.' });
check('listeners installed for success, invalid, exception', stub.listenerCount('success') === 1 && stub.listenerCount('invalid') === 1 && stub.listenerCount('exception') === 1);

// 1. Laravel 302-with-validation-errors: the case that was silent.
await act(async () => { stub.fire('success', { detail: { page: { props: { errors: { collected_by_name: 'Enter the name of the person collecting.' } } } } }); });
check('validation error on a successful visit shows an alert', alertText().includes('Enter the name of the person collecting.'));

// 2. Dismiss
await act(async () => { container.querySelector('button[aria-label]')?.click(); });
check('alert can be dismissed', container.querySelector('[role="alert"]') === null);

// 3. Clean success, no errors: no alert.
await act(async () => { stub.fire('success', { detail: { page: { props: { errors: {} } } } }); });
check('a clean success shows no alert', container.querySelector('[role="alert"]') === null);

// 4. Server error (non-Inertia 500)
await act(async () => { stub.fire('invalid', { detail: { response: { status: 500 } }, preventDefault() { this.prevented = true; } }); });
check('server error shows an alert with the status', alertText().includes('(500)'));

// 5. Network failure
await act(async () => { container.querySelector('button[aria-label]')?.click(); });
await act(async () => { stub.fire('exception', { detail: { error: new Error('offline') } }); });
check('network failure shows an alert', alertText().includes('The request failed'));

await act(async () => { reactRoot.unmount(); });
vite.close();
console.log(failures ? `\n${failures} check(s) failed` : '\nAll error-notice checks passed');
process.exit(failures ? 1 : 0);
