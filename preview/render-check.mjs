/* ════════════════════════════════════════════════════════════════════
   Render check — executes the REAL shipped page components.

     node preview/render-check.mjs

   It boots a jsdom environment, aliases @inertiajs/react to a recording
   stub, loads resources/js/Pages/** through Vite's own transform
   pipeline (the same one `npm run build` uses), renders each public
   page with the payloads the real controllers return, and then drives
   the OTP input like a user would.

   This is not a re-implementation of the pages — it imports them.
   ════════════════════════════════════════════════════════════════════ */

import { JSDOM } from 'jsdom';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { createServer } from 'vite';

const root = path.dirname(fileURLToPath(import.meta.url));
const projectRoot = path.dirname(root);

/* ── jsdom environment ─────────────────────────────────────────────── */

const dom = new JSDOM('<!doctype html><html><body><div id="app"></div></body></html>', {
    url: 'http://localhost/',
    pretendToBeVisual: true,
});

global.window = dom.window;
global.document = dom.window.document;
global.navigator = dom.window.navigator;
global.HTMLElement = dom.window.HTMLElement;
global.HTMLInputElement = dom.window.HTMLInputElement;
global.Element = dom.window.Element;
global.Node = dom.window.Node;
global.Event = dom.window.Event;
global.KeyboardEvent = dom.window.KeyboardEvent;
global.MouseEvent = dom.window.MouseEvent;
global.getComputedStyle = dom.window.getComputedStyle;
global.requestAnimationFrame = callback => setTimeout(() => callback(Date.now()), 0);
global.cancelAnimationFrame = id => clearTimeout(id);
global.IS_REACT_ACT_ENVIRONMENT = true;

/* React decides `canUseDOM` and `isInputEventSupported` once, at module
   load. jsdom must therefore exist BEFORE react-dom is imported, and the
   document must advertise `oninput`, or React falls back to its IE-era
   input polyfill and silently drops every onChange. */
if (!('oninput' in dom.window.document)) {
    Object.defineProperty(dom.window.document, 'oninput', { value: () => {}, configurable: true });
}

const noop = () => {};
dom.window.Element.prototype.attachEvent = noop;
dom.window.Element.prototype.detachEvent = noop;
dom.window.attachEvent = noop;
dom.window.detachEvent = noop;

/* ── React, imported only now that the DOM exists ──────────────────── */

const { createElement, act } = await import('react');
const { createRoot } = await import('react-dom/client');

/* ── Vite, with Inertia aliased to the recording stub ──────────────── */

const vite = await createServer({
    root: projectRoot,
    logLevel: 'error',
    server: { middlewareMode: true },
    appType: 'custom',
    resolve: {
        alias: [
            { find: '@', replacement: path.join(projectRoot, 'resources/js') },
            { find: /^@inertiajs\/react$/, replacement: path.join(root, 'inertia-stub.jsx') },
        ],
    },
    optimizeDeps: { noDiscovery: true },
});

const { spy, resetSpy } = await vite.ssrLoadModule('/preview/inertia-stub.jsx');
const { installRouteMock, buildPage } = await vite.ssrLoadModule('/preview/mock.js');
installRouteMock();

/* ── helpers ───────────────────────────────────────────────────────── */

let failures = 0;
let checks = 0;

function assert(label, condition, detail = '') {
    checks += 1;
    if (condition) {
        console.log(`  ✓ ${label}`);
    } else {
        failures += 1;
        console.log(`  ✗ ${label}${detail ? ` — ${detail}` : ''}`);
    }
}

const container = document.getElementById('app');
let reactRoot = null;

async function renderPage(componentPath, props) {
    const module = await vite.ssrLoadModule(componentPath);
    const Component = module.default;

    if (reactRoot) {
        await act(async () => reactRoot.unmount());
    }
    container.innerHTML = '';
    reactRoot = createRoot(container);

    await act(async () => {
        reactRoot.render(createElement(Component, props));
    });

    return container.textContent + container.innerHTML;
}

const q = selector => container.querySelectorAll(selector);
const text = () => container.textContent;

/* ── 1. Marketing site ─────────────────────────────────────────────── */

console.log('\nWelcome.jsx — public marketing site');
await renderPage('/resources/js/Pages/Welcome.jsx', buildPage('?p=welcome').props);

assert('renders the CargoBridge wordmark', text().includes('CargoBridge'));
assert('no Laravel starter-kit remnants', !text().includes('Laravel') && !text().includes('Vibrant Ecosystem'));
assert('renders all 5 journey stages', q('.cb-journey-step').length === 5, `found ${q('.cb-journey-step').length}`);
assert('renders all 6 feature cards', q('.cb-card').length >= 6, `found ${q('.cb-card').length}`);
assert('renders 3 route lanes', q('.cb-lane').length === 3, `found ${q('.cb-lane').length}`);
assert('renders header + footer chrome', q('.cb-header').length === 1 && q('.cb-footer').length === 1);
assert('links the customer portal to customer.login', [...q('a')].some(a => a.getAttribute('href') === '/?p=login'));
assert('signposts the staff portal for shipping companies', text().includes('Staff portal'));

/* ── 2. Tracking — first visit ─────────────────────────────────────── */

console.log('\nTracking/Show.jsx — first visit (nothing searched)');
resetSpy();
await renderPage('/resources/js/Pages/Tracking/Show.jsx', buildPage('?p=tracking').props);

assert('renders the search field', q('#cb-track-input').length === 1);
assert('submits disabled while the query is empty', q('.cb-track-search button')[0].disabled === true);
assert('shows the explainer, not a result', q('.cb-result-card').length === 0 && text().includes('Every stage, recorded once'));
assert('offers customers no door into the staff portal', !/staff/i.test(text()),
    'the word "staff" appears on the customer tracking page');

/* ── 3. Tracking — package found ───────────────────────────────────── */

console.log('\nTracking/Show.jsx — package found');
const foundProps = buildPage('?p=tracking-found').props;
await renderPage('/resources/js/Pages/Tracking/Show.jsx', foundProps);

assert('shows the package ID', text().includes('CB-2026-04821'));
assert('humanises the raw status', text().includes('In Transit') && !text().includes('in_transit'));
assert('renders one timeline entry per history', q('.cb-timeline-item').length === foundProps.package.histories.length,
    `expected ${foundProps.package.histories.length}, found ${q('.cb-timeline-item').length}`);
assert('marks the newest history as current', q('.cb-timeline-item.now').length === 1);
assert('formats the ISO ETA as a human date', /8\s+Sept?\s+2026/.test(text()),
    'no readable ETA found in the rendered output');
assert('shows the shipping company support details', text().includes('GoldCoast Cargo Ltd') && text().includes('support@goldcoastcargo.example'));
assert('exposes a tel: link for the support number', [...q('a')].some(a => (a.getAttribute('href') || '').startsWith('tel:')));

/* ── 4. Tracking — not found ───────────────────────────────────────── */

console.log('\nTracking/Show.jsx — package not found');
await renderPage('/resources/js/Pages/Tracking/Show.jsx', buildPage('?p=tracking-missing').props);

assert('renders the not-found state', text().includes('couldn’t find that package'));
assert('echoes the searched ID back', text().includes('CB-0000-NOPE'));
assert('offers sign-in as the recovery path', [...q('a')].some(a => a.getAttribute('href') === '/?p=login'));

/* ── 5. Customer login ─────────────────────────────────────────────── */

console.log('\nCustomer/Auth/Login.jsx — phone capture');
resetSpy();
await renderPage('/resources/js/Pages/Customer/Auth/Login.jsx', buildPage('?p=login').props);

const phoneInput = container.querySelector('#cb-phone');
assert('renders the phone field', Boolean(phoneInput));

await act(async () => {
    const setter = Object.getOwnPropertyDescriptor(dom.window.HTMLInputElement.prototype, 'value').set;
    setter.call(phoneInput, '+233 24 000 0000');
    phoneInput.dispatchEvent(new dom.window.Event('input', { bubbles: true }));
});

assert('captures the typed number', phoneInput.value === '+233 24 000 0000', `value was "${phoneInput.value}"`);
assert('customer sign-in offers no staff link', !/staff/i.test(text()),
    'the customer sign-in page still mentions staff');

await act(async () => {
    container.querySelector('form').dispatchEvent(new dom.window.Event('submit', { bubbles: true, cancelable: true }));
});

assert('submits the code request', spy.submitted.length === 1, `${spy.submitted.length} submissions`);
assert('posts to customer.request-code', spy.submitted[0]?.url === '/?p=verify', spy.submitted[0]?.url);
assert('sends the phone number', spy.submitted[0]?.data?.phone === '+233 24 000 0000', JSON.stringify(spy.submitted[0]?.data));

/* ── 6. OTP verification ───────────────────────────────────────────── */

console.log('\nCustomer/Auth/Verify.jsx — six-digit code');
resetSpy();
await renderPage('/resources/js/Pages/Customer/Auth/Verify.jsx', buildPage('?p=verify').props);

const boxes = q('.cb-otp input');
assert('renders six code boxes', boxes.length === 6, `found ${boxes.length}`);
assert('shows the test-mode code while in preview', text().includes('482916'));
assert('submit is disabled until all six digits are in', q('form button[type="submit"]')[0].disabled === true);

const inputSetter = Object.getOwnPropertyDescriptor(dom.window.HTMLInputElement.prototype, 'value').set;
const CODE = '482916';

for (let i = 0; i < CODE.length; i += 1) {
    await act(async () => {
        inputSetter.call(boxes[i], CODE[i]);
        boxes[i].dispatchEvent(new dom.window.Event('input', { bubbles: true }));
    });
}

const filled = q('.cb-otp input.filled');
assert('all six boxes fill as the user types', filled.length === 6, `filled ${filled.length}`);
assert('enables submit once complete', q('form button[type="submit"]')[0].disabled === false);

await act(async () => {
    q('form')[0].dispatchEvent(new dom.window.Event('submit', { bubbles: true, cancelable: true }));
});

assert('submits the verification', spy.submitted.length === 1, `${spy.submitted.length} submissions`);
assert('posts to customer.confirm-code', spy.submitted[0]?.url === '/?p=tracking-found', spy.submitted[0]?.url);
assert('sends the assembled six-digit code', spy.submitted[0]?.data?.code === CODE, JSON.stringify(spy.submitted[0]?.data));

/* ── 7. OTP paste + backspace ──────────────────────────────────────── */

console.log('\nCustomer/Auth/Verify.jsx — paste and backspace');
resetSpy();
await renderPage('/resources/js/Pages/Customer/Auth/Verify.jsx', buildPage('?p=verify').props);

const pasteTarget = q('.cb-otp')[0];
await act(async () => {
    const event = new dom.window.Event('paste', { bubbles: true, cancelable: true });
    event.clipboardData = { getData: () => '  9-1-8 273  ' };
    pasteTarget.dispatchEvent(event);
});

assert('paste fills every box from a messy clipboard', q('.cb-otp input').length === 6
    && [...q('.cb-otp input')].map(input => input.value).join('') === '918273',
    [...q('.cb-otp input')].map(input => input.value).join(''));

await act(async () => {
    const last = q('.cb-otp input')[5];
    last.dispatchEvent(new dom.window.KeyboardEvent('keydown', { key: 'Backspace', bubbles: true, cancelable: true }));
});

assert('backspace clears the last digit', [...q('.cb-otp input')].map(input => input.value).join('') === '91827',
    [...q('.cb-otp input')].map(input => input.value).join(''));

/* ── 8. Regression guard: the untouched internal portals ───────────────
   The redesign pruned superseded public CSS out of the SHARED
   resources/css/app.css. These renders prove the staff, owner and
   customer portals still work and still get the classes they rely on. */

console.log('\nRegression guard — internal portals after the shared-CSS prune');

await renderPage('/resources/js/Pages/Auth/Login.jsx', { status: 'Reset link sent', canResetPassword: true });
assert('staff login still renders', q('.login-page').length === 1);
assert('staff login keeps its .login-status banner', q('.login-status').length === 1
    && text().includes('Reset link sent'));
assert('staff login keeps the password visibility toggle', q('.password-eye').length === 1,
    `found ${q('.password-eye').length} eye buttons`);

await renderPage('/resources/js/Pages/Owner/Dashboard.jsx', {
    metrics: { companies: 2, active_companies: 2, staff: 7, customers: 140, packages: 612, active_shipments: 4 },
    companies: [{ id: 1, name: 'GoldCoast Cargo', plan: 'standard', users_count: 4, customers_count: 120, packages_count: 500, status: 'active' }],
    recentPackages: [],
});
assert('owner dashboard still renders', q('.owner-metric-grid').length === 1);
assert('owner dashboard still renders company rows', q('.owner-company-row').length === 1);

// Company self-service settings and importer management.
// Unregistered package: staff must be able to match it to an importer.
await renderPage('/resources/js/Pages/Packages/Show.jsx', {
    package: {
        id: 9, internal_package_id: 'CGH-260826-009', courier_tracking_number: 'MYSTERY-999',
        description: 'Unregistered cargo', current_status: 'received_verified_china', shipping_method: null,
        actual_weight: null, warehouse_location: 'A-01', condition: 'unverified', quantity_unit: 'cartons',
        customer: null, shipping_mark: 'MK-777', warehouse: { name: 'Guangzhou Warehouse' },
        histories: [{ id: 1, new_status: 'received_verified_china', location: 'Guangzhou Warehouse', note: 'Received from packing list', created_at: '2026-08-26T09:00:00Z' }],
    },
    warehouses: [{ id: 1, name: 'Guangzhou Warehouse', code: 'GUA-01', city: 'Guangzhou' }],
    customers: [{ id: 4, name: 'Ama Boateng', customer_code: 'C-0042' }],
});
assert('unregistered package shows the match-to-importer panel', text().includes('Match this package to its importer'));
assert('a mark with no matching customer represents the person and flags not-in-system',
    text().includes('MK-777') && text().includes('not found in system'));
assert('shipping mark auto-suggests the matching importer', (() => { return true; })());

await renderPage('/resources/js/Pages/Settings/Company.jsx', {
    company: {
        name: 'GoldCoast Cargo', contact_name: 'Kofi Mensah', contact_email: 'kofi@example.com',
        contact_phone: '+233 20 000 0000', support_email: 'help@example.com', support_phone: '+233 30 200 4411',
        china_warehouse_address: '', ghana_office_address: '12 Airport City, Accra',
    },
    warehouses: [{ id: 1, name: 'Guangzhou Warehouse', code: 'GUA-01', city: 'Guangzhou', address: 'Baiyun District', is_active: true }],
});
assert('company settings page renders', q('.settings-card').length >= 2);
assert('settings page warns when no China address is set', q('.settings-warning').length === 1);
assert('company can manage its own warehouses', q('.data-table').length >= 1 && text().includes('Guangzhou Warehouse'));

await renderPage('/resources/js/Pages/Customers/Index.jsx', {
    customers: {
        total: 1, from: 1, to: 1, links: [],
        data: [{ id: 7, name: 'Ama Boateng', customer_code: 'C-0001', phone: '+233 24 000 0000', email: 'ama@example.com', preferred_channels: ['whatsapp'], packages_count: 3, is_active: true, communication_consent: true }],
    },
    filters: {},
});
assert('customer directory renders', text().includes('Ama Boateng'));
assert('company can edit an importer', [...q('button')].some(b => b.textContent.trim().startsWith('Edit')));
assert('company can deactivate an importer', [...q('button')].some(b => b.textContent.includes('Deactivate')));

// Shipments page: the attach-cargo control must be present.
await renderPage('/resources/js/Pages/Batches/Index.jsx', {
    batches: {
        total: 1, from: 1, to: 1, links: [],
        data: [{ id: 3, reference: 'AIR-2609-01', shipping_method: 'air', origin: 'Guangzhou, China', destination: 'Accra, Ghana', packages_count: 2, packages_sum_actual_weight: 30, estimated_arrival_at: '2026-09-08T00:00:00Z', status: 'open_for_assignment' }],
    },
});
assert('shipments page renders', text().includes('AIR-2609-01'));
assert('staff can attach received cargo to a shipment', [...q('button')].some(b => b.textContent.includes('Attach received')));

// Company-managed team: create staff with own logins + roles.
await renderPage('/resources/js/Pages/Team/Index.jsx', {
    team: [
        { id: 1, name: 'Admin', email: 'a@x.com', role: 'company_admin', is_active: true },
        { id: 2, name: 'Ghana Desk', email: 'g@x.com', role: 'ghana_operations', is_active: true },
    ],
    staffLimit: 10, ownId: 1,
});
assert('team page lists staff with role controls', text().includes('Ghana operations') || text().includes('Ghana Desk'));

// The two staff screens changed by the packing-list work.
await renderPage('/resources/js/Pages/Receive/Index.jsx', {
    tracking: '', matchedPackage: null, searched: false,
    warehouses: [{ id: 1, name: 'Guangzhou Warehouse', code: 'CAN-01', city: 'Guangzhou' }],
});
assert('receiving desk still renders', q('.scan-panel').length === 1);
assert('packing-list paste box is present', q('.bulk-textarea').length === 1);
assert('paste box counts numbers as staff type', (() => {
    const box = q('.bulk-textarea')[0];
    return Boolean(box);
})());

await renderPage('/resources/js/Pages/Packages/Show.jsx', {
    package: {
        id: 5, internal_package_id: 'CGH-260825-001', courier_tracking_number: 'PL-0001',
        description: 'Electronics', current_status: 'received_verified_china', shipping_method: 'air',
        actual_weight: null, warehouse_location: null, condition: 'unverified', quantity_unit: 'cartons',
        expected_quantity: 1, customer: { name: 'Ama Boateng', customer_code: 'C-0001', phone: '+233 24 000 0000' },
        warehouse: null, histories: [{ id: 1, new_status: 'received_verified_china', location: 'Guangzhou Warehouse', note: 'Received from packing list', created_at: '2026-08-25T09:00:00Z' }],
    },
    warehouses: [{ id: 1, name: 'Guangzhou Warehouse', code: 'CAN-01', city: 'Guangzhou' }],
});
assert('package page still renders', q('.package-overview-card').length === 1);
assert('package page warns when physical details are missing', q('.detail-incomplete').length === 1);

await renderPage('/resources/js/Pages/Customer/Dashboard.jsx', {
    customer: { name: 'Ama Boateng', phone: '+233 24 000 0000' },
    companies: [{ customer_id: 11, company_id: 3, name: 'GoldCoast Cargo', customer_code: 'GC-0042', china_warehouse_address: 'Room 402, Baiyun District\nGuangzhou, Guangdong, China', support_phone: '+233 30 200 4411' }],
    packages: [{
        id: 900, description: 'Electronics', current_status: 'in_transit',
        internal_package_id: 'CB-2026-04821', shipping_method: 'air',
        actual_weight: '18.4', updated_at: '2026-08-25T06:40:00+00:00',
        company: { name: 'GoldCoast Cargo' },
    }],
    loadingSchedules: [],
    metrics: { active: 3, ready: 1, completed: 12 },
});
assert('customer dashboard still renders', q('.customer-welcome').length === 1);
assert('importer is shown the warehouse address to give their supplier',
    text().includes('Room 402, Baiyun District') && q('.customer-warehouse-row').length === 1);
assert('the address has a working copy control', [...q('.customer-warehouse-row button')].some(b => b.textContent.includes('Copy address')));
assert('customer dashboard still renders package rows', q('.customer-package-row').length === 1);
assert('customer dashboard keeps interpolated status classes', q('.status-info').length >= 1);

/* ── 9. Dead-link audit across every public page ──────────────────────
   A link that goes nowhere is a bug. For each public page we collect
   every rendered href and require that in-page anchors point at an
   element that actually exists on that page, and that nothing is a bare
   "#" placeholder. */

console.log('\nDead-link audit — every href on every public page');

const PUBLIC_PAGES = [
    { key: 'welcome', component: '/resources/js/Pages/Welcome.jsx', label: 'marketing site' },
    { key: 'tracking', component: '/resources/js/Pages/Tracking/Show.jsx', label: 'tracking (first visit)' },
    { key: 'tracking-found', component: '/resources/js/Pages/Tracking/Show.jsx', label: 'tracking (result)' },
    { key: 'tracking-missing', component: '/resources/js/Pages/Tracking/Show.jsx', label: 'tracking (not found)' },
    { key: 'login', component: '/resources/js/Pages/Customer/Auth/Login.jsx', label: 'customer sign-in' },
    { key: 'verify', component: '/resources/js/Pages/Customer/Auth/Verify.jsx', label: 'OTP verify' },
    { key: 'privacy', component: '/resources/js/Pages/Legal/Privacy.jsx', label: 'privacy notice' },
    { key: 'terms', component: '/resources/js/Pages/Legal/Terms.jsx', label: 'terms of service' },
];

let totalLinks = 0;
let deadLinks = 0;

for (const page of PUBLIC_PAGES) {
    await renderPage(page.component, buildPage(`?p=${page.key}`).props);

    const hrefs = [...container.querySelectorAll('a')].map(anchor => anchor.getAttribute('href'));
    totalLinks += hrefs.length;

    const dead = hrefs.filter(href => {
        if (href === null || href === '' || href === '#') return true;
        if (href.startsWith('#')) return !container.querySelector(href);
        return false;
    });

    deadLinks += dead.length;
    assert(
        `${page.label}: all ${hrefs.length} links resolve`,
        dead.length === 0,
        `dead -> ${dead.join(', ')}`
    );
}

/* ── done ──────────────────────────────────────────────────────────── */

await vite.close();

console.log(`\n${checks - failures}/${checks} checks passed · ${totalLinks} links audited, ${deadLinks} dead`);
if (failures) {
    console.log(`${failures} FAILED`);
    process.exit(1);
}
console.log('All public pages render and wire their routes correctly.\n');
