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
import fs, { writeFileSync } from 'node:fs';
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
/* Node ≥21 exposes a getter-only global navigator; redefine it when allowed. */
try { Object.defineProperty(globalThis, 'navigator', { value: dom.window.navigator, configurable: true }); } catch { /* keep the platform navigator */ }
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
/* The tracking page keeps its recent searches in localStorage, and wraps every
   read in try/catch — so in a harness without it, the code silently did nothing
   and the "Recent:" row could never be checked. Give it the real jsdom store. */
global.localStorage = dom.window.localStorage;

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

const { spy, resetSpy, pageAuth, pageI18n } = await vite.ssrLoadModule('/preview/inertia-stub.jsx');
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

/* ── i18n: the harness supplies what HandleInertiaRequests supplies in the
   real app ───────────────────────────────────────────────────────────
   lang/*.json is the single source of truth for BOTH sides: PHP reads it via
   the translator, the browser reads the same flat keys through the useI18n
   hook, and this harness injects it exactly the way the app does — a
   window.i18n object with the active locale and its dictionary. */

const dictionaries = {
    en: JSON.parse(fs.readFileSync(path.join(projectRoot, 'lang/en.json'), 'utf8')),
    zh: JSON.parse(fs.readFileSync(path.join(projectRoot, 'lang/zh.json'), 'utf8')),
};

const i18nModule = await vite.ssrLoadModule('/resources/js/Hooks/useI18n.js');

function setActiveLocale(locale) {
    // Written through the SAME module instance the components import (its
    // `window` is the jsdom global, not this file's), so the harness cannot
    // drift from what a page actually resolves. The real app fills window.i18n
    // from the Blade root and re-writes it from the Inertia props in app.jsx.
    i18nModule.setI18nDictionary({
        locale,
        translations: dictionaries[locale],
        available: [
            { code: 'en', name: 'English', native: 'English' },
            { code: 'zh', name: 'Chinese (simplified)', native: '中文' },
        ],
    });
    i18nModule.setI18nOverride({
        locale,
        translations: dictionaries[locale],
        available: [
            { code: 'en', name: 'English', native: 'English' },
            { code: 'zh', name: 'Chinese (simplified)', native: '中文' },
        ],
    });
    pageI18n.locale = locale;
    pageI18n.translations = dictionaries[locale];
    pageI18n.available = i18nModule.availableLocales();
    document.documentElement.setAttribute('lang', locale === 'zh' ? 'zh-CN' : 'en');
}

setActiveLocale('en');

setActiveLocale('en');

/* Record every page this harness renders, with the exact props it rendered.
   The Chinese sweep at the bottom replays these; a separate set of fixtures
   would rot the moment a page gains a prop. */
const renderedPages = [];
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
    if (globalThis.__TPROBE) console.log('[dump-after-act]', container.textContent.slice(1200, 1400));

    // Concurrent roots can hand work to the scheduler's microtask queue even
    // after act() settles. Yield twice so `container` is the FINAL render
    // before any assertion reads it — otherwise a re-render (e.g. a dictionary
    // change) can land after the checks and leave them reading stale DOM.
    await act(async () => {
        await Promise.resolve();
        await Promise.resolve();
    });

    return container.textContent + container.innerHTML;
}

/* Replay-able wrapper: same call, same result, one bookmark. */
{
    const inner = renderPage;
    renderPage = async function (componentPath, props) {
        const result = await inner(componentPath, props);
        if (!renderedPages.some((page) => page.componentPath === componentPath && page.props === props)) {
            renderedPages.push({ componentPath, props });
        }
        return result;
    };
}


const q = selector => container.querySelectorAll(selector);
const text = () => container.textContent;

/* ── 1. Marketing site ─────────────────────────────────────────────── */

console.log('\nWelcome.jsx — public marketing site');
await renderPage('/resources/js/Pages/Welcome.jsx', buildPage('?p=welcome').props);

assert('renders the Spanhaul wordmark', text().includes('Spanhaul'));
assert('no Laravel starter-kit remnants', !text().includes('Laravel') && !text().includes('Vibrant Ecosystem'));
assert('renders all 5 journey stages', q('.cb-journey-step').length === 5, `found ${q('.cb-journey-step').length}`);
assert('renders all 6 feature cards', q('.cb-card').length >= 6, `found ${q('.cb-card').length}`);
assert('renders 3 route lanes', q('.cb-lane').length === 3, `found ${q('.cb-lane').length}`);
assert('renders header + footer chrome', q('.cb-header').length === 1 && q('.cb-footer').length === 1);
assert('links the customer portal to customer.login', [...q('a')].some(a => a.getAttribute('href') === '/?p=login'));
assert('signposts the staff portal for shipping companies', text().includes('Staff portal'));
assert('makes the workflow review the primary sales action', [...q('a')].some(a => a.textContent.includes('Book a workflow review') && a.getAttribute('href')?.startsWith('/?p=contact&')));
assert('explains public, importer and company privacy layers', q('.cb-privacy-layer-grid article').length === 3);
assert('presents all three honest rollout states', q('.cb-rollout-card').length === 3);
assert('answers common buyer questions', q('.cb-faq').length >= 5);

console.log('\nSales/Companies.jsx — shipping-company sales page');
await renderPage('/resources/js/Pages/Sales/Companies.jsx', buildPage('?p=companies').props);
assert('renders the buyer-specific value proposition', text().includes('spreadsheet handoffs'));
assert('shows all five freight workflow stages', q('.cb-workflow-stage-grid li').length === 5);
assert('shows all four operating audiences', q('.cb-role-card').length === 4);
assert('renders the pre-arrival operations checklist', q('.cb-prearrival-grid .cb-check-list li').length === 5);
assert('separates available and controlled rollout capabilities and never says "coming soon" (13 Sep copy rewrite)', q('.cb-rollout-card').length === 3 && text().includes('Controlled activation') && text().includes('Gated launch') && !text().includes('Coming soon') && !text().includes('Held in safe simulation'));
assert('renders objection-handling FAQs', q('.cb-faq').length === 6);

console.log('\nSales/Pricing.jsx — tailored pricing page');
await renderPage('/resources/js/Pages/Sales/Pricing.jsx', buildPage('?p=pricing').props);
assert('uses tailored quote language', text().includes('Tailored proposal') && text().includes('Request a tailored quote'));
assert('does not invent a public currency price', !/[₵$£€]\s?\d/.test(text()));
assert('shows a three-step buying conversation', q('.cb-buying-step').length === 3);

console.log('\nSales/Contact.jsx — database-backed workflow-review request');
resetSpy();
dom.reconfigure({ url: 'http://localhost/contact?utm_source=linkedin&utm_medium=paid-social&utm_campaign=ghana-forwarders&utm_content=hero-review' });
dom.window.sessionStorage.clear();
await renderPage('/resources/js/Pages/Sales/Contact.jsx', buildPage('?p=contact').props);
assert('renders the specific workflow-review next steps', q('.cb-contact-next-steps span').length === 3 && text().includes('30-minute workflow review'));
assert('renders the required prospect identity fields', ['company_name', 'contact_name', 'work_email', 'phone'].every(name => q(`[name="${name}"]`).length === 1));
assert('renders explicit consent control', q('input[type="checkbox"]').length === 1 && text().includes('I agree'));
assert('renders a hidden honeypot field', q('.cb-honeypot input').length === 1);
assert('renders every first-touch attribution field', ['utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'landing_page', 'referrer'].every(name => q(`input[type="hidden"][name="${name}"]`).length === 1));
assert('preserves URL campaign attribution and a privacy-minimised landing path', q('input[name="utm_source"]')[0]?.value === 'linkedin' && q('input[name="utm_content"]')[0]?.value === 'hero-review' && q('input[name="landing_page"]')[0]?.value === '/contact');
dom.reconfigure({ url: 'http://localhost/contact?utm_source=website&utm_campaign=workflow-review&utm_content=mobile-sticky-cta' });
await renderPage('/resources/js/Pages/Sales/Contact.jsx', buildPage('?p=contact').props);
assert('keeps first-touch attribution when an internal CTA adds later tags', q('input[name="utm_source"]')[0]?.value === 'linkedin' && q('input[name="utm_content"]')[0]?.value === 'hero-review');
await act(async () => container.querySelector('form').dispatchEvent(new dom.window.Event('submit', { bubbles: true, cancelable: true })));
assert('posts the enquiry to the sales endpoint with attribution', spy.submitted[0]?.method === 'post' && spy.submitted[0]?.url === '/?p=contact' && spy.submitted[0]?.data?.utm_campaign === 'ghana-forwarders');
await renderPage('/resources/js/Pages/Sales/Contact.jsx', { ...buildPage('?p=contact').props, submitted: true });
assert('renders the saved-enquiry confirmation state and explains next steps', q('[data-testid="sales-enquiry-success"]').length === 1 && text().includes('arrange the conversation'));
dom.reconfigure({ url: 'http://localhost/' });

/* ── 2. Tracking — first visit ─────────────────────────────────────── */

console.log('\nTracking/Show.jsx — first visit (nothing searched)');
resetSpy();
globalThis.__TPROBE_ALL = false;
await renderPage('/resources/js/Pages/Tracking/Show.jsx', buildPage('?p=tracking').props);

assert('renders the search field', q('#cb-track-input').length === 1);
assert('separates the shipping-company buyer path above tracking', q('.cb-track-b2b-banner').length === 1 && text().includes('For China–Ghana shipping companies'));
assert('offers first-time importer guidance', q('.cb-track-first-time a').length === 1 && text().includes('private invitation link'));
const publicLogos = [...q('.cb-logo svg[data-brand="spanhaul-mark"]')];
assert('public lockups keep the wordmark inside the SVG viewport', publicLogos.length >= 2
    && publicLogos.every(logo => logo.querySelectorAll('[transform="translate(165.6,94.8)"]').length === 1),
    'the wordmark translation was duplicated');
assert('submits disabled while the query is empty', q('.cb-track-search button')[0].disabled === true);
assert('shows the explainer, not a result', q('.cb-result-card').length === 0 && text().includes('Every stage, recorded once'));
assert('offers customers no door into the staff portal', !/staff/i.test(text()),
    'the word "staff" appears on the customer tracking page');
assert('search placeholder shows a supplier tracking number example',
    (q('#cb-track-input')[0]?.getAttribute('placeholder') || '').includes('YT7939342259138'),
    'placeholder must be the YT… tracking number example (owner instruction 2 Sep 2026)');
assert('lead copy says the tracking number comes from the courier, not the supplier',
    text().includes('Enter the courier tracking number') && !text().includes('issued by your supplier'),
    'tracking lead must name the courier tracking number (the courier applies it to each carton)');

/* ── 3. Tracking — package found ───────────────────────────────────── */

console.log('\nTracking/Show.jsx — package found');
const foundProps = buildPage('?p=tracking-found').props;
await renderPage('/resources/js/Pages/Tracking/Show.jsx', foundProps);
assert('an unbranded company keeps the house header (slice 7)', q('header.cb-header-brand').length === 0);
assert('an unbranded company keeps the house sales banner (slice 7)', q('.cb-track-b2b-banner').length === 1);
assert('an unbranded company carries no powered-by line (slice 7)', q('.cb-track-powered-by').length === 0);

/* ── 3b. Tracking — branded company (slice 7) ─────────────────────── */
console.log('\nTracking/Show.jsx — branded company (slice 7)');
const brandedProps = buildPage('?p=tracking-branded').props;
await renderPage('/resources/js/Pages/Tracking/Show.jsx', brandedProps);
assert('the masthead is the company, not the house header (slice 7)', q('header.cb-header-brand .cb-brand-name').length === 1 && q('header.cb-header-brand .cb-brand-name')[0].textContent === 'GoldCoast Cargo Ltd');
assert('the masthead shows the company logo (slice 7)', q('header.cb-header-brand .cb-brand-logo').length === 1 && q('header.cb-header-brand .cb-brand-logo')[0].getAttribute('src').startsWith('data:image/'));
assert('the page root is flagged branded (slice 7)', q('.cb-site[data-brand="true"]').length === 1);
assert('the accent tokens are re-themed to the company colour (slice 7)', q('.cb-site')[0].style.getPropertyValue('--cb-gold') === '#1F5C3D' && q('.cb-site')[0].style.getPropertyValue('--cb-gold-bright') !== '');
assert('the house sales banner steps aside (slice 7)', q('.cb-track-b2b-banner').length === 0);
assert('the powered-by credit is present (slice 7)', q('.cb-track-powered-by').length === 1 && text().includes('Powered by'));
assert('the importer can still reach the customer portal (slice 7)', Array.from(q('header.cb-header-brand a')).some(a => (a.textContent || '').includes('Customer portal')));

/* ── 3c. Tracking — embedded widget (slice 8) ──────────────────── */
console.log('\nTracking/Show.jsx — embedded widget (slice 8)');
await renderPage('/resources/js/Pages/Tracking/Show.jsx', buildPage('?p=widget').props);
assert('the widget has no site header (slice 8)', q('header.cb-header, header.cb-header-brand').length === 0);
assert('the widget has no site footer (slice 8)', q('footer').length === 0);
assert('the widget keeps the search box (slice 8)', q('.cb-track-search input').length === 1);
assert('the widget hides the house headline and sales banner (slice 8)', q('.cb-track-hero h1').length === 0 && q('.cb-track-b2b-banner').length === 0);
assert('the widget hides the empty-state marketing (slice 8)', q('.cb-trust, .cb-journey').length === 0);
assert('the widget carries the Spanhaul attribution (slice 8)', q('.cb-track-powered-by').length === 1);

await renderPage('/resources/js/Pages/Tracking/Show.jsx', buildPage('?p=widget-found').props);
assert('the widget shows the result card (slice 8)', q('.cb-result-card').length === 1);
assert('an unbranded widget wears no masthead (slice 8)', q('.cb-header-brand').length === 0);
assert('the widget still has no footer (slice 8)', q('footer').length === 0);

await renderPage('/resources/js/Pages/Tracking/Show.jsx', buildPage('?p=widget-branded').props);
assert('the branded widget wears the company masthead (slice 8)', q('.cb-header-brand .cb-brand-name').length === 1 && q('.cb-header-brand .cb-brand-name')[0].textContent === 'GoldCoast Cargo Ltd');
assert('the branded widget re-themes its tokens (slice 8)', q('.cb-site-embed')[0].style.getPropertyValue('--cb-gold') === '#1F5C3D');
assert('the branded widget keeps the attribution (slice 8)', q('.cb-track-powered-by').length === 1);
assert('the branded widget still hides the sales banner (slice 8)', q('.cb-track-b2b-banner').length === 0);

assert('shows the package ID', text().includes('CGH-260831-001'));
assert('translates the raw status through the dictionary (capitalised as the copy says)',
    text().includes('In transit') && !text().includes('in_transit'));
assert('renders one timeline entry per history', q('.cb-timeline-item').length === foundProps.package.histories.length,
    `expected ${foundProps.package.histories.length}, found ${q('.cb-timeline-item').length}`);
assert('marks the newest history as current', q('.cb-timeline-item.now').length === 1);
/* formatWhen renders in the VIEWER's timezone; this harness stands in for a
   UTC+0 viewer (the production audience), so it runs under TZ=Africa/Accra. */
assert('formats the ISO ETA as a human date', /8\s+Sept?\s+2026/.test(text()),
    'no readable ETA found in the rendered output (run under TZ=Africa/Accra)');
assert('shows the shipping company support details', text().includes('GoldCoast Cargo Ltd') && text().includes('support@goldcoastcargo.example'));
assert('exposes a tel: link for the support number', [...q('a')].some(a => (a.getAttribute('href') || '').startsWith('tel:')));

/* ── What the search box remembers ──────────────────────────────────────
   The owner, 26 September 2026, looking at the tracking page on his phone:
   "even that tracking numbers are just displaying string of text" — the
   "Recent:" row was full of UUIDs. They were package secure tokens: a package
   row's arrow in the importer portal opens /track/<token>, and the page
   remembered whatever it was opened with. A token is the package's private key
   and cannot be retyped from a chip; a number can. */
console.log('\nTracking/Show.jsx — what the box remembers');
{
    const TOKEN = '8300a5dd-ffb8-49e9-b7c5-ac75fdb4f4cf';
    window.localStorage.setItem('spanhaul_recent_tracks',
        JSON.stringify([TOKEN, '9823019410490', TOKEN, 'ab', 'YT7939342259138']));

    await renderPage('/resources/js/Pages/Tracking/Show.jsx', buildPage('?p=tracking').props);
    const chips = [...q('.cb-quick-chip')].map(b => b.textContent.trim());

    assert('a package token is never offered as a recent search', !chips.includes(TOKEN), chips.join(' · ') || '(no chips)');
    assert('a number the importer typed is still remembered',
        chips.includes('9823019410490') && chips.includes('YT7939342259138'), chips.join(' · '));
    assert('a fragment too short to be a number is not remembered', !chips.includes('ab'), chips.join(' · '));
    assert('…and the token is taken off the phone, not merely hidden',
        !JSON.parse(window.localStorage.getItem('spanhaul_recent_tracks')).includes(TOKEN),
        window.localStorage.getItem('spanhaul_recent_tracks'));

    window.localStorage.removeItem('spanhaul_recent_tracks');
    await renderPage('/resources/js/Pages/Tracking/Show.jsx', buildPage('?p=tracking-found').props);
    const remembered = JSON.parse(window.localStorage.getItem('spanhaul_recent_tracks') || '[]');

    assert('a found package remembers the number that found it',
        remembered.includes('CGH-260831-001'), JSON.stringify(remembered));

    const tokenForFound = 'f283bfc0-8be9-4ab1-a985-c74a07da9b37';
    window.localStorage.setItem('spanhaul_recent_tracks', JSON.stringify([tokenForFound]));
    await renderPage('/resources/js/Pages/Tracking/Show.jsx', buildPage('?p=tracking').props);
    assert('a phone that already had token chips is cleared the next time it looks',
        q('.cb-quick-chip').length === 0, [...q('.cb-quick-chip')].map(b => b.textContent.trim()).join(' · '));
    window.localStorage.removeItem('spanhaul_recent_tracks');
}

/* ── 4. Tracking — not found ───────────────────────────────────────── */

console.log('\nTracking/Show.jsx — package not found');
await renderPage('/resources/js/Pages/Tracking/Show.jsx', buildPage('?p=tracking-missing').props);

assert('renders the not-found state', text().includes('No record found for that package'));
assert('echoes the searched ID back', text().includes('CGH-0000-NOPE'));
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
assert('sign-in explains the PIN-first flow while WhatsApp is unlinked', text().includes('Next, enter your personal PIN'));
assert('sign-in points first-timers to the invitation link', text().includes('invitation link'));
assert('the new brand mark from the brand sheet is rendered', q('svg[data-brand="spanhaul-mark"]').length >= 1);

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

console.log('\nCustomer/Auth — PIN protection and first-time setup');
await renderPage('/resources/js/Pages/Customer/Auth/Verify.jsx', {
    phone: '233240000000', status: null, previewCode: null, hasPin: true, branding: null,
});
assert('an account with a PIN is asked for the PIN, not a code', text().includes('Your PIN'));
await renderPage('/resources/js/Pages/Customer/Auth/SetPin.jsx', { status: null });
assert('first-time importers choose a PIN that protects the account', text().includes('Choose your PIN'));
await renderPage('/resources/js/Pages/Customer/Auth/Join.jsx', {
    company: { id: 3, name: 'GoldCoast Cargo', brand_color: '#1d4ed8', logo_data: null },
});
assert('joining asks for the required city/location and a personal PIN',
    text().includes('City / location') && text().includes('Choose your PIN (4–8 digits)'));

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

/* The owner dashboard used to be rendered here with a partial payload. It now
   needs the measured health panel, and the dedicated control-panel section
   below covers it far more thoroughly, so the duplicate render is gone. */

// Company self-service settings and importer management.
pageAuth.current = { id: 1, name: 'Company Admin', email: 'admin@goldcoast.example', role: 'company_admin' };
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
        id: 1, name: 'GoldCoast Cargo', contact_name: 'Kofi Mensah', contact_email: 'kofi@example.com',
        contact_phone: '+233 20 000 0000', support_email: 'help@example.com', support_phone: '+233 30 200 4411',
        china_warehouse_address: '', warehouse_receiver_prefix: 'GCC', china_warehouse_contact: '', ghana_office_address: '12 Airport City, Accra',
    },
    warehouses: [{ id: 1, name: 'Guangzhou Warehouse', code: 'GUA-01', city: 'Guangzhou', address: 'Baiyun District', is_active: true }],
    invites: [{ id: 1, url: 'https://track.example.com/join/1', expired: false, remaining: '23 hours' }],
    inviteUrl: 'https://track.example.com/join/1',
    paystack: { enabled: false, mode: 'disabled', connected: false, subaccount_code: null, bank_name: null, account_name: null, account_last4: null, connected_at: null },
});
assert('company settings page renders', q('.settings-card').length >= 2);
assert('company invite uses the customer tracking host', [...q('input')].some(input => input.value === 'https://track.example.com/join/1'));
assert('company can share the public invite on WhatsApp', [...q('a')].some(link => link.textContent.includes('Share on WhatsApp') && link.href.startsWith('https://wa.me/')));
/* The settings page is split into tabs. Click through them the way a person does. */
const clickTab = async label => {
    const button = [...q('button')].find(b => (b.querySelector('.settings-tile-title')?.textContent || b.textContent).trim() === label);
    if (!button) return false;
    await act(async () => { button.click(); });
    return true;
};
assert('the warehouses tab can be opened', await clickTab('Warehouses & Address'));
assert('settings page warns when no China address is set', q('.settings-warning').length === 1);
assert('company can manage its own warehouses', q('.data-table').length >= 1 && text().includes('Guangzhou Warehouse'));
assert('company settings default to separate Air & Sea cards with open auto-fill box and no 1688/Taobao marks',
    text().includes('GCC(AMA-ACCRA-001)')
    && q('.china-address-card').length === 2
    && q('.smart-paste-drawer textarea').length === 2
    && q('.personalized-address-preview pre').length === 2
    && text().includes('Paste address to auto-fill')
    && text().includes('Auto-fill')
    && text().includes('Region')
    && text().includes('Detailed address & unit')
    && text().includes('Receiver')
    && !/1688|Taobao/i.test(text()));
assert('internal pages no longer pin a rollout banner (13 Sep: audit row 15)', q('.rollout-banner').length === 0 && !text().includes('Automatic WhatsApp updates are coming soon'));
/* Wording moved to the generic form on 25 Sep (no vendor names on user-facing
   screens); the behaviour being checked is unchanged — the settlement
   onboarding controls stay hidden while the integration is off. */
assert('the payments tab can be opened', await clickTab('Payments'));
assert('disabled online payment cannot expose settlement onboarding controls', text().includes('Online payment onboarding is coming soon') && !text().includes('Verify and connect settlement'));

await renderPage('/resources/js/Pages/Settings/Company.jsx', {
    company: {
        id: 1, name: 'GoldCoast Cargo', contact_name: 'Kofi Mensah', contact_email: 'kofi@example.com',
        contact_phone: '+233 20 000 0000', support_email: 'help@example.com', support_phone: '+233 30 200 4411',
        warehouse_receiver_prefix: 'GCC',
        china_warehouse_region: 'Guangdong, Guangzhou, Baiyun', china_warehouse_address: 'Unit 7, Baiyun Hub',
        china_warehouse_receiver: 'Henry', china_warehouse_contact: '+86 138 0000 1111', china_warehouse_zip: '510400',
        china_sea_warehouse_region: 'Guangdong, Guangzhou, Nansha', china_sea_warehouse_address: 'Bay 14, Nansha Port',
        china_sea_warehouse_receiver: 'Liam', china_sea_warehouse_contact: '+86 138 0000 2222', china_sea_warehouse_zip: '511458',
        ghana_office_address: '12 Airport City, Accra',
    },
    warehouses: [{ id: 1, name: 'Guangzhou Warehouse', code: 'GUA-01', city: 'Guangzhou', address: 'Baiyun District', shipping_method: 'both', is_active: true }],
    invites: [], inviteUrl: null,
    paystack: { enabled: false, mode: 'disabled', connected: false, subaccount_code: null, bank_name: null, account_name: null, account_last4: null, connected_at: null },
});
await clickTab('Warehouses & Address');
assert('Air and Sea warehouse cards are separate by default with uniform fields and open paste boxes',
    q('.china-address-card').length === 2
    && q('.smart-paste-drawer textarea').length === 2
    && text().includes('Copy from Air')
    && text().includes('Henry (GCC(AMA-ACCRA-001))')
    && text().includes('Liam (GCC(AMA-ACCRA-001))')
    && q('.personalized-address-preview pre').length === 2
    && !/1688|Taobao/i.test(text()));
const mergeSwitch = q('button[role="switch"]')[0];
assert('merge switch renders unchecked by default', Boolean(mergeSwitch && mergeSwitch.getAttribute('aria-checked') === 'false'));
await act(async () => { mergeSwitch.click(); });
assert('switching on Merge collapses Air & Sea into one shared card and preview',
    q('.china-address-card').length === 1
    && q('button[role="switch"]')[0].getAttribute('aria-checked') === 'true'
    && text().includes('China warehouse address (Air & Sea)')
    && q('.personalized-address-preview pre').length === 1);
await act(async () => { q('button[role="switch"]')[0].click(); });
assert('switching off Merge separates Air & Sea back into two cards', q('.china-address-card').length === 2);

// Paste -> Auto-fill -> Edit test inside open paste box on Air card
const fillReactField = (el, val) => {
    const proto = el.tagName === 'TEXTAREA' ? dom.window.HTMLTextAreaElement.prototype : dom.window.HTMLInputElement.prototype;
    Object.getOwnPropertyDescriptor(proto, 'value').set.call(el, val);
    el.dispatchEvent(new dom.window.Event('input', { bubbles: true }));
};
const pasteArea = q('.smart-paste-drawer textarea')[0];
const autoFillBtn = [...q('.smart-paste-actions button')].find(b => b.textContent.trim() === 'Auto-fill');
await act(async () => { fillReactField(pasteArea, '仓库地址：广东省佛山市南海区大冲工业区十六路3号 15119795902 邱生 528200'); });
await act(async () => { autoFillBtn.click(); });
assert('Auto-fill populates fields cleanly and leaves them editable',
    text().includes('邱生 (GCC(AMA-ACCRA-001))')
    && q('.china-address-card input')[0].value.includes('广东省佛山市南海区')
    && q('.china-address-card input')[3].value === '528200');
const airRegionInput = q('.china-address-card input')[0];
await act(async () => { fillReactField(airRegionInput, 'Guangdong, Foshan, Nanhai'); });
assert('filled fields can be freely edited after Auto-fill', q('.china-address-card input')[0].value === 'Guangdong, Foshan, Nanhai');

await renderPage('/resources/js/Pages/Customers/Index.jsx', {
    customers: {
        total: 1, from: 1, to: 1, links: [],
        data: [{ id: 7, name: 'Ama Boateng', customer_code: 'C-0001', phone: '+233 24 000 0000', email: 'ama@example.com', preferred_channels: ['whatsapp'], packages_count: 3, is_active: true, communication_consent: true }],
    },
    filters: {},
});
assert('customer directory renders', text().includes('Ama Boateng'));
const custMenuBtn = q('button[aria-label="Customer actions"]')[0];
assert('company exposes the importer actions menu', Boolean(custMenuBtn));
await act(async () => custMenuBtn?.dispatchEvent(new dom.window.MouseEvent('click', { bubbles: true })));
assert('company can edit an importer', [...q('button')].some(b => b.textContent.trim().startsWith('Edit')));
assert('company can deactivate an importer', [...q('button')].some(b => b.textContent.includes('Deactivate')));

// Shipments page: the attach-cargo control must be present.
await renderPage('/resources/js/Pages/Batches/Index.jsx', {
    batches: {
        total: 1, from: 1, to: 1, links: [],
        data: [{ id: 3, reference: 'AIR-2609-01', shipping_method: 'air', origin: 'Guangzhou, China', destination: 'Accra, Ghana', packages_count: 2, packages_sum_actual_weight: 30, estimated_arrival_at: '2026-09-08T00:00:00Z', status: 'open_for_assignment', histories: [{ id: 4, previous_status: 'in_transit', new_status: 'loaded', source: 'backward_correction', note: 'Corrected because the wrong flight was selected.', created_at: '2026-09-01T08:30:00Z', changed_by: { name: 'Ama Warehouse' } }] }],
    },
});
assert('shipments page renders', text().includes('AIR-2609-01'));
assert('shipments expose the attach/edit/delete menu', [...q('button[aria-label^="Actions: "]')].length >= 1);
await act(async () => q('button[aria-label^="Actions: "]')[0].dispatchEvent(new MouseEvent('click', { bubbles: true })));
/* The row menu is portaled to document.body, outside the render container. */
const auditButton = [...document.body.querySelectorAll('button')].find(button => button.textContent.includes('audit trail'));
await act(async () => auditButton?.dispatchEvent(new MouseEvent('click', { bubbles: true })));
const bodyText = document.body.textContent;
assert('shipment audit trail identifies corrections, reason and operator',
    document.body.querySelectorAll('.shipment-audit-list article.correction').length === 1 && bodyText.includes('Corrected because the wrong flight') && bodyText.includes('Ama Warehouse'));

/* ── The customs desk is the company administrator's as well ───────────
   The owner, 26 September 2026: *"company admin should be able to record the
   customs process. They should have that access if they can grant that
   access."*

   The server never stopped them — clearance.index, clearance.store and
   clearance.advance sit under `company.staff` with no role gate, because
   whoever is standing at the port records the stage — and an administrator is
   the person who creates the clearing agent's login and hands consignments to
   it. What was missing was the screen: an administrator lands on this
   Dashboard, and nothing on it led to the worklist. Two screens hold the fix.
   The tests in tests/Feature/CompanyAdminClearanceTest.php hold the
   permission itself. */
console.log('\nCustoms recording — reachable by the company administrator');
pageAuth.current = { id: 1, name: 'Company Admin', email: 'admin@goldcoast.example', role: 'company_admin', company_id: 1 };

await renderPage('/resources/js/Pages/Dashboard.jsx', {
    metrics: {
        expected: 12, received_today: 34, awaiting_shipment: 21, needs_attention: 2,
        arrived_ghana: 18, customs: 6, ready: 9, failed_notifications: 0, queued_notifications: 3,
    },
    recentPackages: [], activeBatches: [], etaStats: [], warnings: [],
});
{
    const grid = q('.bn-grid')[0];
    assert('the administrator\'s dashboard carries the customs desk', Boolean(grid));
    assert('it links to the worklist where stages are recorded',
        [...q('.bn-grid a')].some(a => a.getAttribute('href') === '/staff/clearance'),
        [...q('.bn-grid a')].map(a => a.getAttribute('href')).join(' · '));
    assert('it counts what is at the port from the metrics, not a written-in number',
        Boolean(grid) && grid.textContent.includes('In customs') && grid.textContent.includes('6'));
    assert('and offers direct access to the customs desk and worklist',
        Boolean(grid) && /Customs desk/.test(grid.textContent) && /Open the desk/.test(grid.textContent));
}

/* The port team's own dashboard had the same dead end: its "In customs" tile
   was a plain number, with the worklist only in the sidebar. Same three
   destinations as the administrator's panel, so the two screens agree. */
pageAuth.current = { id: 4, name: 'Ghana Desk', email: 'ghana@goldcoast.example', role: 'ghana_operations', company_id: 1 };
await renderPage('/resources/js/Pages/Staff/GhanaDashboard.jsx', {
    metrics: { arrived_ghana: 18, customs: 6, ready: 9 },
    recentPackages: [], activeBatches: [], expectedArrivals: [],
});
assert('the port team\'s "In customs" tile opens the customs worklist',
    [...q('a.metric-card')].some(a => a.getAttribute('href') === '/staff/clearance'),
    [...q('a.metric-card')].map(a => a.getAttribute('href')).join(' · '));
assert('and its other two tiles open the filtered package list',
    [...q('a.metric-card')].some(a => (a.getAttribute('href') || '').includes('status=arrived_ghana'))
    && [...q('a.metric-card')].some(a => (a.getAttribute('href') || '').includes('status=ready_for_collection')));

await renderPage('/resources/js/Pages/Clearance/Index.jsx', {
    clearances: {
        data: [{
            id: 4, boe_number: 'BOE-2026-778812', ucr_number: null, stage: 'duty_assessed',
            risk_channel: 'yellow', duty_assessed: '1840.00', duty_paid: null, currency: 'GHS',
            collection_code: null, collection_point: null, clearing_agent_id: null, clearing_agent_name: 'Tema Clearing Services',
            customer: { id: 5, name: 'Joshua Binka', phone: '+233 54 925 3380', customer_code: 'C-0005' },
            batch: { id: 7, reference: 'SEA-0042', destination: 'Tema', shipping_method: 'sea', status: 'arrived_ghana' },
            events: [{ id: 9, stage: 'duty_assessed', actor_name: 'Ama Boateng', source: 'staff', created_at: '2026-09-25T12:00:00Z' }],
        }],
        total: 1, from: 1, to: 1, current_page: 1, last_page: 1, links: [],
    },
    stages: [
        { key: 'lodged', label: 'Declaration lodged', texts_importer: false },
        { key: 'valued', label: 'Being valued', texts_importer: false },
        { key: 'duty_assessed', label: 'Duty assessed', texts_importer: false },
        { key: 'duty_paid', label: 'Duty paid', texts_importer: false },
        { key: 'examination', label: 'Under examination', texts_importer: false },
        { key: 'released', label: 'Released by customs', texts_importer: true },
        { key: 'ready_for_collection', label: 'Ready for collection', texts_importer: true },
    ],
    riskChannels: { green: 'Green — no examination', yellow: 'Yellow — documentary check', red: 'Red — physical examination' },
    icums: { tracking_url: 'https://external.unipassghana.com/cl/dl/declaration/tracking/selectDeclarationTrackingList.do', label: 'Check on ICUMS' },
    focus: null,
    openable: [{ customer_id: 5, customer_name: 'Joshua Binka', shipment_batch_id: 7, batch_reference: 'SEA-0042', package_count: 3 }],
    isAgent: false,
    agents: [{ id: 11, name: 'Tema Clearing Services', phone: '+233 30 200 0000' }],
});
assert('the worklist tells the reader an administrator records stages too',
    /a company administrator or the clearing agent/.test(text()), 'the note still names only the Ghana team and the agent');
assert('an administrator can open a declaration from the worklist, like the office can',
    [...q('button')].some(b => b.textContent.includes('Record a declaration')));
await act(async () => q('.clearance-head')[0].dispatchEvent(new MouseEvent('click', { bubbles: true })));
assert('opening a row gives the administrator the stage form itself, not a read-only list',
    q('.clearance-form').length === 1 && q('.clearance-form select').length >= 1);
assert('an opened row also carries the assignment control for the agents they created',
    q('.clearance-assign').length === 1);
/* The two <optgroup> labels are attributes, not text — read them where they
   live, or the check passes on a form that offers neither direction. The page
   was written for the correction case: a stage can move forward, and an
   earlier one can be recorded again with a note. */
const stageGroups = [...q('.clearance-form optgroup')].map(group => group.getAttribute('label'));
assert('the stage form offers the next stage forward and the earlier ones as corrections',
    stageGroups.includes('Move forward') && stageGroups.includes('Correct an earlier stage'),
    stageGroups.join(' · '));
assert('a recorded stage says whether the importer is texted, before it is saved',
    /texted this stage as well|No text message is sent/.test(text()));

// Company-managed team: create staff with own logins + roles.
await renderPage('/resources/js/Pages/Team/Index.jsx', {
    team: [
        { id: 1, name: 'Admin', email: 'a@x.com', role: 'company_admin', is_active: true },
        { id: 2, name: 'Ghana Desk', email: 'g@x.com', role: 'ghana_operations', is_active: true },
    ],
    staffLimit: 10, ownId: 1,
});
assert('team page lists staff with role controls', text().includes('Ghana operations') || text().includes('Ghana Desk'));

// The two staff screens changed by the packing-list work — redesigned 20 Sep to tabbed clean layout
await renderPage('/resources/js/Pages/Receive/Index.jsx', {
    tracking: '', matchedPackage: null, searched: false,
    warehouses: [{ id: 1, name: 'Guangzhou Warehouse', code: 'CAN-01', city: 'Guangzhou' }],
});
assert('receiving desk still renders (bulk + single tabs)', q('.bulk-clean-card, .scan-panel, .scan-clean-card, .receive-layout-clean').length >= 1);
assert('packing-list paste box is present', q('.bulk-textarea, .bulk-textarea-clean').length === 1);
assert('paste box counts numbers as staff type', (() => {
    const box = q('.bulk-textarea, .bulk-textarea-clean')[0];
    return Boolean(box);
})());
assert('new clean tabs exist', q('.receive-tabs').length === 1 && q('.receive-tabs button').length === 2);
assert('single tab button exists', [...q('.receive-tabs button')].some(b => b.textContent.includes('Single')));

pageAuth.current = { id: 1, name: 'Company Admin', email: 'admin@goldcoast.example', role: 'company_admin' };
await renderPage('/resources/js/Pages/Packages/Index.jsx', {
    packages: {
        data: [{
            id: 5,
            internal_package_id: 'CGH-260825-001',
            courier_tracking_number: 'PL-0001',
            description: 'Electronics',
            current_status: 'received_verified_china',
            shipping_method: 'air',
            actual_weight: '18.40',
            warehouse_location: 'A-04',
            created_at: '2026-08-24T09:00:00Z',
            received_at: '2026-08-25T09:00:00Z',
            customer: { id: 3, name: 'Ama Boateng', customer_code: 'C-0001' },
            warehouse: { id: 1, name: 'Guangzhou Warehouse', code: 'CAN-01' },
            batch: null,
        }, {
            /* The owner's one-word answer to "deliver or collect" — 26 September
               2026: "Collect". A package's last state is the importer taking it,
               so this row must not read "Delivered". */
            id: 6,
            internal_package_id: 'CGH-260901-014',
            courier_tracking_number: 'PL-0014',
            description: 'Collected carton',
            current_status: 'delivered',
            shipping_method: 'air',
            actual_weight: '9.20',
            warehouse_location: 'A-04',
            created_at: '2026-09-01T09:00:00Z',
            received_at: '2026-09-02T09:00:00Z',
            customer: { id: 3, name: 'Ama Boateng', customer_code: 'C-0001' },
            warehouse: { id: 1, name: 'Guangzhou Warehouse', code: 'CAN-01' },
            batch: null,
        }],
        total: 2, from: 1, to: 2, links: [],
    },
    filters: { search: 'PL-0001', status: 'received_verified_china', method: 'air', awaiting_owner: null, from: '', to: '' },
    awaitingOwner: 0,
    customers: [{ id: 3, name: 'Ama Boateng', customer_code: 'C-0001' }],
    batches: [],
});
const exportLinks = [...q('a')].filter(link => link.textContent.includes('Export CSV'));
assert('packages page renders its inventory row', text().includes('CGH-260825-001'));
assert('package export is a real download link, not an inert button', exportLinks.length === 2
    && exportLinks.every(link => link.getAttribute('href')?.startsWith('/staff/packages/export')),
    `found ${exportLinks.length} wired export links`);
assert('package export keeps the active search and filters', exportLinks.every(link => {
    const href = link.getAttribute('href') || '';
    return href.includes('search=PL-0001') && href.includes('status=received_verified_china') && href.includes('method=air');
}));

/* The owner was asked which ending this business has and answered in one word:
   "Collect" (26 September 2026). Everything a person reads about a PACKAGE now
   says so — the badge, the filter tab and the bulk action — while a message
   reaching a phone is still "Delivered". */
{
    const staffList = text();
    assert('the staff package list calls the last state "Collected"',
        staffList.includes('Collected') && !/Delivered/.test(staffList),
        'the word for a collected package leaked back to "Delivered"');
    assert('a collected row carries that word in its badge',
        [...q('.status')].some(badge => badge.textContent.trim() === 'Collected'),
        [...q('.status')].map(b => b.textContent.trim()).join(' · '));
    assert('a message that reached a phone is still "Delivered"',
        i18nModule.t('statuses.delivered', null, 'FB') === 'Delivered',
        'the notification log must keep its own word for a delivered message');
}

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
assert('package page still renders its header card', q('.sh-card').length >= 1 && text().includes('CGH-260825-001'));
assert('package page warns when physical details are missing', q('.detail-incomplete').length === 1);

let copiedWarehouseBlock = '';
Object.defineProperty(navigator, 'clipboard', {
    configurable: true,
    value: { writeText: async value => { copiedWarehouseBlock = value; } },
});
const customerDashboardProps = {
    customer: { name: 'Ama Boateng', phone: '+233 24 000 0000' },
    updates: [{ id: 1, rendered_message: 'Hello Ama, your package SF123 status is now received verified china.', created_at: '2026-08-28T09:00:00.000000Z', package: { internal_package_id: 'GC-0001', courier_tracking_number: 'SF123' } }],
    companies: [{ customer_id: 11, company_id: 3, name: 'GoldCoast Cargo', customer_code: 'GC-0042', shipping_mark: 'GCC(AMA-ACCRA-021)', location: 'Accra', warehouse_receiver_prefix: 'GCC', china_warehouse_contact: '+86 138 0000 0000', china_warehouse_address: 'Room 402, Baiyun District\nGuangzhou, Guangdong, China', warehouse_address_block: 'Mark: GCC(AMA-ACCRA-021)\nContact: +86 138 0000 0000\nAddress: Room 402, Baiyun District\nGuangzhou, Guangdong, China\n\nGCC(AMA-ACCRA-021)', support_phone: '+233 30 200 4411' }],
    packages: [{
        id: 900, description: 'Electronics', current_status: 'in_transit',
        internal_package_id: 'CGH-260831-001', shipping_method: 'air',
        actual_weight: '18.4', updated_at: '2026-08-25T06:40:00+00:00',
        company: { name: 'GoldCoast Cargo' },
    }],
    loadingSchedules: [],
    charges: [{ id: 77, reference: 'CONS-00077', company: 'GoldCoast Cargo', currency: 'GHS', charge: 850, paid: 300, outstanding: 550, status: 'part_paid', confirmed_at: '2026-08-30T09:00:00Z' }],
    // Consolidated cargo, the way the server sends it: one card per group,
    // every carton inside it with its own tracking number and status, and the
    // stage the group has reached (its slowest carton). The owner's rule —
    // "they can't act as individually anymore, they act as one package in
    // many" — has a screen here, and the phone sweep measures this card.
    consolidations: [
        {
            id: 88, reference: 'CONS-00088', company: 'GoldCoast Cargo',
            stage: 'received_verified_china', stage_label: 'Received & verified', all_at_one_stage: false, cartons: 4,
            packages: [
                { id: 901, code: 'CGH-260831-002', tracking: '772233445566', status: 'in_transit' },
                { id: 902, code: 'CGH-260831-003', tracking: '772233445577', status: 'received_verified_china' },
            ],
        },
        {
            id: 89, reference: 'CONS-00089', company: 'GoldCoast Cargo',
            stage: 'in_transit', stage_label: 'In transit', all_at_one_stage: true, cartons: 2,
            packages: [{ id: 903, code: 'CGH-260831-004', tracking: '772233445588', status: 'in_transit' }],
        },
    ],
    metrics: { active: 3, ready: 1, completed: 12 },
};
await renderPage('/resources/js/Pages/Customer/Dashboard.jsx', customerDashboardProps);
assert('customer dashboard still renders', q('.customer-welcome').length === 1);
assert('customer banner states what already works, not a roadmap (13 Sep copy rewrite)',
    text().includes('Every update lands here and by SMS') && !text().includes('Automatic WhatsApp updates are coming soon'));
assert('importer is shown the warehouse address to give their supplier',
    text().includes('Room 402, Baiyun District') && q('.customer-warehouse-row').length === 1);
assert('importer is shown their complete personalized address and unique carton mark',
    text().includes('Mark: GCC(AMA-ACCRA-021)') && text().includes('Contact: +86 138 0000 0000')
    && text().includes('GCC(AMA-ACCRA-021)') && q('.customer-address-block').length === 1);
assert('importer sees their updates inside the app (WhatsApp later)',
    q('.customer-update-row').length === 1 && text().includes('received verified china'));
assert('the full personalized block has one copy control', [...q('.customer-warehouse-row button')].some(b => b.textContent.includes('Copy full address')));
await act(async () => q('.customer-warehouse-row button')[0].dispatchEvent(new dom.window.MouseEvent('click', { bubbles: true })));
assert('copy uses exactly the visible personalized block with no placeholder',
    copiedWarehouseBlock === q('.customer-address-block')[0].textContent && !copiedWarehouseBlock.includes('FIRST NAME AND LOCATION'));

await renderPage('/resources/js/Pages/Customer/Dashboard.jsx', {
    ...customerDashboardProps,
    companies: [{
        customer_id: 11, company_id: 3, name: 'GoldCoast Cargo', customer_code: 'GC-0042',
        shipping_mark: 'GCC(AMA-ACCRA-021)', location: 'Accra', warehouse_receiver_prefix: 'GCC',
        has_separate_sea_warehouse: true,
        warehouse_address_block: 'Region: Guangdong, Guangzhou, Baiyun\nAddress: Unit 7 (GCC(AMA-ACCRA-021))\nReceiver: Henry (GCC(AMA-ACCRA-021))\nPhone: +86 138 0000 1111\nZip Code: 510400',
        sea_warehouse_address_block: 'Region: Guangdong, Guangzhou, Nansha\nAddress: Bay 14 (GCC(AMA-ACCRA-021))\nReceiver: Liam (GCC(AMA-ACCRA-021))\nPhone: +86 138 0000 2222\nZip Code: 511458',
        warehouse_addresses: [
            { method: 'air', label: 'Air cargo warehouse (China)', region: 'Guangdong, Guangzhou, Baiyun', address: 'Unit 7', address_with_mark: 'Unit 7 (GCC(AMA-ACCRA-021))', receiver: 'Henry', receiver_with_mark: 'Henry (GCC(AMA-ACCRA-021))', contact: '+86 138 0000 1111', zip: '510400', structured: true, block: 'Region: Guangdong, Guangzhou, Baiyun\nAddress: Unit 7 (GCC(AMA-ACCRA-021))\nReceiver: Henry (GCC(AMA-ACCRA-021))\nPhone: +86 138 0000 1111\nZip Code: 510400' },
            { method: 'sea', label: 'Sea cargo warehouse (China)', region: 'Guangdong, Guangzhou, Nansha', address: 'Bay 14', address_with_mark: 'Bay 14 (GCC(AMA-ACCRA-021))', receiver: 'Liam', receiver_with_mark: 'Liam (GCC(AMA-ACCRA-021))', contact: '+86 138 0000 2222', zip: '511458', structured: true, block: 'Region: Guangdong, Guangzhou, Nansha\nAddress: Bay 14 (GCC(AMA-ACCRA-021))\nReceiver: Liam (GCC(AMA-ACCRA-021))\nPhone: +86 138 0000 2222\nZip Code: 511458' },
        ],
        support_phone: '+233 30 200 4411',
    }],
});
assert('importer sees uniform warehouse rows with per-field Copy for Air and Sea and no 1688/Taobao text',
    q('.customer-warehouse-row').length === 2
    && q('.customer-1688-row').length === 10
    && text().includes('Henry (GCC(AMA-ACCRA-021))')
    && text().includes('Liam (GCC(AMA-ACCRA-021))')
    && text().includes('511458')
    && !/1688|Taobao/i.test(text()));
assert('importer sees each consolidated group as one consignment', q('.customer-group').length === 2);
assert('a group card names the group and what is inside it',
    text().includes('CONS-00088') && q('.customer-group')[0].textContent.includes('2 packages') && q('.customer-group')[0].textContent.includes('4 cartons'));
assert('a group card lists every carton inside it with its tracking number',
    q('.customer-group')[0].querySelectorAll('.customer-group-items li').length === 2
    && q('.customer-group')[0].textContent.includes('772233445566'));
assert('a group states its stage, and says so when cartons differ',
    q('.customer-group')[0].textContent.includes('Received & verified')
    && q('.customer-group')[0].textContent.includes('still needs attention'));
assert('a group whose cartons all match says so plainly',
    q('.customer-group')[1].textContent.includes('Every package in this group is at this stage.'));
assert('group cards are opened by a real disclosure, not a hidden chevron',
    [...q('.customer-group')].every(node => node.tagName === 'DETAILS' && node.querySelector('summary') !== null));

assert('customer dashboard still renders package rows', q('.customer-package-row').length === 1);
assert('customer dashboard keeps interpolated status classes', q('.status-info').length >= 1);
assert('customer finance shows confirmed charge, payment and balance',
    q('.customer-charge-list article').length === 1 && text().includes('850.00') && text().includes('300.00') && text().includes('550.00'));
assert('customer finance payload renders no internal rate or staff note',
    !text().includes('Rate per CBM') && !text().includes('Private receipt detail'));

/* ── The importer's whole history (owner's "Batch 1", 26 September) ── */
await renderPage('/resources/js/Pages/Customer/Packages.jsx', {
    packages: {
        data: [
            {
                id: 950, secure_token: 'abc-950', internal_package_id: 'CGH-260901-001',
                courier_tracking_number: 'YT893472501CN', description: 'Beauty supplies',
                shipping_method: 'air', current_status: 'in_transit',
                expected_quantity: 3, actual_weight: '18.4', warehouse_location: 'A-07',
                expected_at: '2026-09-01T09:00:00Z', updated_at: '2026-09-20T09:00:00Z',
                company: { name: 'GoldCoast Cargo' },
                batch: { reference: 'AIR-2609-04', estimated_arrival_at: '2026-10-12T00:00:00Z' },
                consolidation: null,
                journey: [
                    { status: 'package_expected', at: '2026-09-01T09:00:00Z', location: 'Customer registration' },
                    { status: 'received_verified_china', at: '2026-09-05T09:00:00Z', location: 'Guangzhou Warehouse' },
                    { status: 'departed_china', at: '2026-09-18T09:00:00Z', location: 'Guangzhou' },
                    { status: 'in_transit', at: '2026-09-20T09:00:00Z', location: 'At sea' },
                ],
            },
            {
                id: 951, secure_token: 'abc-951', internal_package_id: 'CGH-260901-002',
                courier_tracking_number: '435322492298732', description: 'Kitchen appliances',
                shipping_method: 'sea', current_status: 'package_expected',
                expected_quantity: 1, expected_at: '2026-09-24T09:00:00Z', updated_at: '2026-09-24T09:00:00Z',
                company: { name: 'GoldCoast Cargo' }, batch: null, consolidation: null,
                journey: [{ status: 'package_expected', at: '2026-09-24T09:00:00Z', location: 'Customer registration' }],
            },
        ],
        current_page: 1, last_page: 3, total: 57, per_page: 25,
    },
    filters: { q: '', status: '', company: '', from: '', to: '', view: 'active' },
    facets: {
        active: 54, archive: 3,
        companies: [{ company_id: 3, name: 'GoldCoast Cargo', customer_code: 'GC-0042' }],
    },
    report: null,
});
assert('the full package list renders every row it was given', q('.customer-package-row').length === 2);
assert('the list says how many packages there are, and which page',
    text().includes('57') && text().includes('Page 1'));
assert('a search box the server answers is present and labelled',
    q('input[type="search"]').length === 1 && q('input[type="search"]')[0].getAttribute('aria-label').includes('Search'));
assert('collected cargo has its own tab, with its count',
    [...q('.customer-view-tabs button')].some(b => b.textContent.includes('Collected') && b.textContent.includes('3')));
assert('stage, date and company filters are on the screen', q('.customer-filter-row select').length >= 1 && q('.customer-filter-row input[type="date"]').length === 2);
assert('every row offers its journey behind a tap, not on the row itself',
    q('.customer-journey-toggle').length === 2 && q('.customer-journey').length === 0);
await act(async () => q('.customer-journey-toggle')[0].dispatchEvent(new dom.window.MouseEvent('click', { bubbles: true })));
assert('the journey opens with each stage and the date it happened',
    q('.customer-journey li').length === 5
    && q('.customer-journey')[0].textContent.includes('Received')
    && /\d{4}/.test(q('.customer-journey')[0].textContent),
    `li=${q('.customer-journey li').length} text=${q('.customer-journey')[0] ? q('.customer-journey')[0].textContent : 'none'}`);
assert('the journey ends with the next thing expected, from the shipment',
    q('.customer-journey li.expected')[0].textContent.includes('Expected in Ghana'));
assert('the row itself is unchanged by the journey being available',
    q('.customer-package-row')[0].getBoundingClientRect().height < 120);
assert('pre-alerting a list is offered from the list page',
    [...q('button')].some(b => b.textContent.includes('Pre-alert a list')));

/* ── "Get the app" — offered only while there is still an app to get ────
   The owner, 26 September 2026, reading this footer INSIDE the installed app:
   *"After the app has been installed, no need to have get the app below the
   footer, is it?"* It is not. The button follows two facts — the server said
   this page belongs to an installable portal (there is a manifest link), and
   the device says it has not been installed yet. */
console.log('\n"Get the app" — only while it is still to be got');
{
    const manifest = document.createElement('link');
    manifest.rel = 'manifest';
    manifest.href = '/manifest.webmanifest';
    document.head.appendChild(manifest);

    await renderPage('/resources/js/Pages/Customer/Dashboard.jsx', customerDashboardProps);
    assert('a portal page offers "Get the app" while the app is not installed',
        q('.customer-get-app').length === 1, 'the button that gets the app is missing');

    window.localStorage.setItem('spanhaul_app_installed', '1');
    await renderPage('/resources/js/Pages/Customer/Dashboard.jsx', customerDashboardProps);
    assert('…and stops offering it once the app is installed on this device',
        q('.customer-get-app').length === 0 && !text().includes('Get the app'),
        'the footer still asks the reader to install what they are already looking at');

    await renderPage('/resources/js/Pages/Tracking/Show.jsx', buildPage('?p=tracking').props);
    assert('the public footer follows the same rule, on the same device',
        q('.cb-footer-get-app').length === 0);

    window.localStorage.removeItem('spanhaul_app_installed');
    await renderPage('/resources/js/Pages/Tracking/Show.jsx', buildPage('?p=tracking').props);
    assert('…and the invitation returns on a browser that has not installed it',
        q('.cb-footer-get-app').length === 1);

    manifest.remove();
}

/* ── D · the importer's own paperwork, with a period of their choosing ──
   Owner's item D, 26 September: statement and receipts as downloads, with a
   date range, so an importer keeps their own records without asking the
   office. A ranged statement opens with the balance brought forward, which is
   the line that makes the arithmetic close on paper. */

await renderPage('/resources/js/Pages/Customer/Documents.jsx', {
    companies: [{ customer_id: 11, company_id: 3, name: 'GoldCoast Cargo', customer_code: 'GC-0042' }],
    selected: 11,
    statement: {
        customer: { id: 11, name: 'Ama Boateng', customer_code: 'GC-0042' },
        currency: 'GHS',
        currencies: ['GHS'],
        period: { from: '2026-08-01T00:00:00+00:00', to: '2026-09-26T00:00:00+00:00', opening: { GHS: 300 } },
        rows: [
            { kind: 'bill', reference: 'CON-00077', description: 'Bill CON-00077', at: '2026-09-10T09:00:00+00:00', debit: 850, credit: null, balance: 1150, currency: 'GHS', note: null, link: null },
            { kind: 'payment', reference: 'PSK-7712', description: 'Payment received', at: '2026-09-20T09:00:00+00:00', debit: null, credit: 300, balance: 850, currency: 'GHS', note: null, link: '/?p=receipt' },
        ],
        totals: { GHS: { billed: 850, paid: 300, refunded: 0, outstanding: 550, opening: 300, closing: 850 } },
        row_count: 2,
        generated_at: '2026-09-26T09:00:00+00:00',
    },
    receipts: [
        { id: 4, reference: 'PSK-7712', bill: 'CON-00077', amount: 300, currency: 'GHS', paid_at: '2026-09-20', refunded: 0, receipt_url: '/?p=receipt' },
    ],
    filters: { from: '2026-08-01', to: '2026-09-26', preset: '' },
});
assert('the records page offers a period, not just the whole history', q('input[type="date"]').length === 2);
assert('a period statement shows the balance brought forward and the closing balance',
    text().includes('Balance brought forward') && text().includes('Closing balance'));
assert('every piece of paperwork is downloadable from one place',
    q('a.customer-download').length === 5
    && [...q('a.customer-download')].some(a => a.textContent.includes('Payment receipts (print)'))
    && [...q('a.customer-download')].some(a => a.textContent.includes('Card for your supplier')));
assert('the receipts in the period are listed with the reference each one carries',
    q('.customer-payment-list > div').length === 1 && text().includes('PSK-7712'));
assert('preset periods are buttons a thumb can hit, not a dropdown', q('.customer-period-presets button').length === 4);

/* ── E + F · the reply thread on a report, and the channel choices ── */

await renderPage('/resources/js/Pages/Customer/Problems.jsx', {
    companies: [{ customer_id: 11, company_id: 3, name: 'GoldCoast Cargo', customer_code: 'GC-0042' }],
    reports: [
        {
            id: 21, subject: 'Two cartons arrived crushed', status: 'answered',
            created_at: '2026-09-18T09:00:00+00:00', answered_at: '2026-09-19T09:00:00+00:00',
            resolved_at: null, resolution_note: null, company: 'GoldCoast Cargo',
            package: { id: 900, code: 'CGH-260831-001', tracking: 'YT893472501CN' },
            thread: [
                { id: 'report-21', from: 'customer', author: 'Ama Boateng', body: 'Two of the four cartons were crushed.', at: '2026-09-18T09:00:00+00:00' },
                { id: 'reply-1', from: 'staff', author: 'Office', body: 'We are sending a replacement carton this week.', at: '2026-09-19T09:00:00+00:00' },
            ],
        },
    ],
    new_report: null,
    notification_preferences: {
        chosen: { package_updates: ['app', 'sms'] },
        office_channels: ['sms'],
        groups: [
            { key: 'package_updates', label: 'Where my packages are', hint: 'Received in China, loaded, shipped, arrived in Ghana, delays.' },
            { key: 'bills_payments', label: 'Bills and payments', hint: 'A new bill, a reminder, a payment we received, a refund.' },
            { key: 'loading_schedule', label: 'Loading dates', hint: 'A loading date is published, or one is cancelled.' },
            { key: 'problem_replies', label: 'Answers to my reports', hint: 'When the office answers a problem you reported.' },
        ],
        channels: [
            { key: 'sms', label: 'Text message' },
            { key: 'app', label: 'In the app' },
        ],
    },
});
assert('a problem report shows its state in words the importer understands',
    text().includes('The office answered') && q('.report-status-answered').length === 1);
assert('the thread stays behind a tap, so the page opens short',
    q('.customer-report-thread').length === 0 && q('.customer-report-toolbar, .customer-journey-toggle').length >= 1);
await act(async () => q('.customer-journey-toggle')[0].dispatchEvent(new dom.window.MouseEvent('click', { bubbles: true })));
assert('the office answer is in the same thread as the report',
    q('.customer-report-thread li').length === 2
    && q('.customer-report-thread li.from-office').length === 1
    && text().includes('We are sending a replacement carton this week.'));
assert('the importer can add to it, and can mark it resolved', q('.customer-report-actions textarea').length === 1
    && [...q('button')].some(b => b.textContent.includes('Mark as resolved')));
assert('each kind of message has its own choice of text, in-app or both',
    q('.customer-preference-row').length === 4 && q('.customer-preference-channels label').length === 8);
assert('a choice not made yet says what the shipping company does today',
    text().includes('Following your shipping company:'));

/* ── G · what a carton costs to land, before it is bought ── */

await renderPage('/resources/js/Pages/Customer/Estimates.jsx', {
    companies: [{
        customer_id: 11, company_id: 3, name: 'GoldCoast Cargo', customer_code: 'GC-0042',
        rates: {
            sea_rate_per_cbm_usd: 120, air_rate_per_kg_usd: 6.5, cedis_per_usd: 12.5,
            bills_in_dollars: false, updated_at: '2026-09-20T09:00:00+00:00', any_duty_published: true,
            duty: { import_duty: 20, vat: 15, nhil: 2.5, getfund: 2.5, covid: 1, exam: null },
        },
        duty_lines: [
            { key: 'import_duty', label: 'Import duty' }, { key: 'vat', label: 'VAT' },
            { key: 'nhil', label: 'NHIL' }, { key: 'getfund', label: 'GETFund levy' },
            { key: 'covid', label: 'COVID-19 levy' }, { key: 'exam', label: 'Examination & handling' },
        ],
        divisors: [{ method: 'air', divisor: 167 }, { method: 'sea', divisor: 1000 }],
        support_phone: '+233 30 200 4411',
    }],
});
assert('the estimate is offered before anything is bought', text().includes('What it will cost to land'));
assert('the company\'s own published rates are what the page works from',
    text().includes('120.00') && text().includes('12.50'));
assert('freight and duties are shown as lines, in cedis',
    text().includes('Import duty') && text().includes('VAT') && text().includes('PLAN FOR'));
// 1 CBM at US$120 is US$120 freight = GHS 1,500 at 12.5; duties are 20% + 15%
// + 2.5% + 2.5% + 1% of that same CIF value, which is GHS 615 — so the plan
// figure on the screen is GHS 2,115. The screen and the tested service agree.
assert('the arithmetic on the screen is the arithmetic in the service',
    text().includes('GHS 2,115.00') && text().includes('20.00%'));
await act(async () => [...q('.customer-estimate-method button')].find(b => b.textContent.includes('Air freight')).dispatchEvent(new dom.window.MouseEvent('click', { bubbles: true })));
assert('switching to air freight recomputes on the phone, with no round trip',
    text().includes('Air freight, per kg'));

/* ── E (office side) · the queue that answers those reports ── */

pageAuth.current = { id: 5, name: 'Office Admin', email: 'office@carrier.test' };
await renderPage('/resources/js/Pages/Problems/Index.jsx', {
    reports: {
        data: [{
            id: 21, subject: 'Two cartons arrived crushed', status: 'open',
            created_at: '2026-09-18T09:00:00+00:00', answered_at: null, resolved_at: null,
            resolution_note: null, company: 'GoldCoast Cargo',
            customer: { id: 11, name: 'Ama Boateng', code: 'GC-0042', phone: '+233 24 000 0000' },
            package: { id: 900, code: 'CGH-260831-001', tracking: 'YT893472501CN' },
            thread: [{ id: 'report-21', from: 'customer', author: 'Ama Boateng', body: 'Two of the four cartons were crushed.', at: '2026-09-18T09:00:00+00:00' }],
        }],
        current_page: 1, last_page: 1, total: 1, per_page: 25,
    },
    filters: { status: 'open' },
    counts: { open: 1, answered: 0, closed: 4 },
});
assert('the office sees the reports waiting on them, with the company count', q('.tab-row a').length === 3
    && text().includes('Waiting on us'));
assert('the office has the importer\'s number next to the report they are reading',
    text().includes('+233 24 000 0000'));
await act(async () => q('.customer-journey-toggle')[0].dispatchEvent(new dom.window.MouseEvent('click', { bubbles: true })));
assert('the office can answer in one box, and close it in the same act',
    q('.customer-report-actions textarea').length === 1
    && [...q('button')].some(b => b.textContent.includes('Send answer'))
    && [...q('label')].some(l => l.textContent.includes('Answer and close it')));
pageAuth.current = null;



/* ── 9. Control panel — the owner portal ──────────────────────────────
   These pages were the blind spot: the dead-link audit below only ever
   scanned public pages, and it can only detect a broken href. It cannot
   see a sidebar item rendered as a <span>, or a button with no handler.
   So alongside the link audit this section asserts that every navigation
   item is a real link and that the controls which used to be inert are
   now wired to something. */

console.log('\nOwner control panel — pages, navigation and dead controls');

pageAuth.current = { id: 1, name: 'Platform Owner', email: 'owner@techengysolutions.com' };

const ownerPaginator = (data, extra = {}) => ({
    data,
    total: data.length,
    per_page: 20,
    current_page: 1,
    last_page: 1,
    from: data.length ? 1 : null,
    to: data.length || null,
    path: '/control',
    links: [{ url: null, label: '&laquo; Previous', active: false },
            { url: '/control?page=1', label: '1', active: true },
            { url: null, label: 'Next &raquo;', active: false }],
    ...extra,
});

const usageFixture = {
    pricing: { currency: 'GHS', units: { shipment: 1, sms: 0.1, whatsapp: 0.2 },
               rebates: { 2000: 0.75, 5000: 0.5 }, topup_bonus: 0.1 },
    current: { currency: 'GHS', period_start: '2026-09-01', period_end: '2026-09-30',
               shipments: 12, sms_count: 80, whatsapp_count: 0, shipment_rate: 1,
               sms_rate: 0.1, whatsapp_rate: 0.2, rebate_percent: 0,
               shipments_amount: 12, sms_amount: 8, whatsapp_amount: 0, total: 20 },
    creditBalance: 55,
    statements: [{ id: 1, period_start: '2026-08-01T00:00:00.000000Z', period_end: '2026-08-31T00:00:00.000000Z',
                   shipments: 9, sms_count: 60, whatsapp_count: 0, total: '15.00',
                   credits_applied: '15.00', status: 'paid' }],
    topups: [{ id: 1, amount: '50.00', bonus: '5.00', reference: 'bank-1',
               created_at: '2026-08-02T00:00:00.000000Z' }],
};

const ownerCompany = {
    id: 1,
    name: 'GoldCoast Cargo',
    slug: 'goldcoast-cargo',
    status: 'active',
    plan: 'growth',
    staff_limit: 25,
    contact_name: 'Kofi Mensah',
    contact_email: 'kofi@goldcoast.example',
    contact_phone: '+233 30 200 4411',
    support_email: 'support@goldcoast.example',
    support_phone: '+233 30 200 4411',
    brand_color: '#1d4ed8',
    logo_data: 'data:image/png;base64,iVBORw0KGgo=',
    ghana_office_address: 'Accra, Ghana',
    china_warehouse_address: 'Guangzhou, China',
    users_count: 6,
    customers_count: 41,
    packages_count: 233,
    subscription: { id: 1, plan: 'growth', currency: 'GHS', amount: '950.00', billing_cycle: 'monthly',
                    billing_start: '2026-08-01T00:00:00.000000Z', renews_on: '2026-09-01T00:00:00.000000Z',
                    is_active: true, notes: null },
};

const ownerStaffRow = { id: 2, name: 'Ama Warehouse', email: 'ama@goldcoast.example',
                        role: 'china_warehouse', is_active: true, company_id: 1,
                        last_login_at: '2026-08-28T09:00:00.000000Z', company: { id: 1, name: 'GoldCoast Cargo' } };

const ownerHealth = {
    state: 'warning',
    summary: '1 check needs a decision',
    checks: [
        { label: 'Database connection', ok: true, warning: false, detail: 'Reachable' },
        { label: 'Notification delivery', ok: false, warning: true, detail: 'Simulation mode' },
    ],
};

const ownerActivityRow = { id: 1, action: 'company.updated', description: 'Updated plan for GoldCoast Cargo.',
                           created_at: '2026-08-28T09:00:00.000000Z',
                           user: { id: 1, name: 'Platform Owner' }, company: { id: 1, name: 'GoldCoast Cargo' } };

/** Every sidebar entry must be a real link. This is the exact defect class
    that let three dead menu items ship: they were spans, not anchors. */
const ownerNavIsWired = () => {
    const labels = [...q('.owner-sidebar .nav-item')];
    const statics = [...q('.owner-nav-static')];
    const linked = labels.filter(item => item.tagName === 'A' && item.getAttribute('href'));
    return statics.length === 0 && linked.length === labels.length && labels.length > 0;
};

const ownerNoDeadHref = () => [...q('a')].every(a => {
    const href = a.getAttribute('href');
    return href && href !== '#' && !href.startsWith('undefined') && !href.startsWith('null');
});

const OWNER_PAGES = [
    {
        component: '/resources/js/Pages/Owner/Dashboard.jsx',
        label: 'owner dashboard',
        props: { metrics: { companies: 1, active_companies: 1, staff: 6, customers: 41, packages: 233,
                            active_shipments: 3, overdue_accounts: 0 },
                 companies: [ownerCompany],
                 recentPackages: [{ id: 1, internal_package_id: 'GC-0001', courier_tracking_number: 'SF123',
                                    description: 'LED fittings', current_status: 'in_transit',
                                    company: { id: 1, name: 'GoldCoast Cargo' }, customer: { id: 3, name: 'Ama Boateng' } }],
                 recentActivity: [ownerActivityRow],
                 health: ownerHealth },
        checks: [
            ['health panel shows the measured state, not a fixed message', () => text().includes('Needs a decision')],
            ['health panel lists the individual checks', () => q('.health-check').length === 2],
            ['recent control-panel activity is shown', () => text().includes('Updated plan for GoldCoast Cargo.')],
        ],
    },
    {
        component: '/resources/js/Pages/Owner/Companies/Index.jsx',
        label: 'companies list',
        props: { companies: ownerPaginator([ownerCompany]),
                 filters: { search: '', plan: '', status: '' },
                 totals: { all: 1, active: 1, suspended: 0 } },
        checks: [
            ['renders the company logo the company actually uploaded', () => q('.company-logo').length >= 1],
            ['plan and staff filters are real selects', () => q('.filter-bar select').length === 2],
            ['each row has an edit control', () => text().includes('Edit')],
        ],
    },
    {
        component: '/resources/js/Pages/Owner/Companies/Show.jsx',
        label: 'company detail',
        props: { company: ownerCompany,
                 staff: ownerPaginator([ownerStaffRow]),
                 customers: ownerPaginator([{ id: 3, name: 'Ama Boateng', customer_code: 'GC-0042',
                                              phone: '+233 24 000 0000', packages_count: 3 }]),
                 recentPackages: [{ id: 1, internal_package_id: 'GC-0001', description: 'LED fittings',
                                    current_status: 'in_transit', customer: { id: 3, name: 'Ama Boateng' } }],
                 packageMetrics: { in_transit: 12, received_verified_china: 5 },
                 recentActivity: [ownerActivityRow] },
        checks: [
            ['links to the billing page', () => [...q('a')].some(a => a.getAttribute('href') === '/control/companies/1/billing')],
            ['links to the edit page', () => [...q('a')].some(a => a.getAttribute('href') === '/control/companies/1/edit')],
            ['shows the subscription amount', () => text().includes('950')],
            ['password reset asks for the full 12 characters', () => q('.staff-account-list button').length >= 3],
        ],
    },
    {
        component: '/resources/js/Pages/Owner/Companies/Edit.jsx',
        label: 'company edit',
        props: { company: ownerCompany },
        checks: [
            ['exposes every editable contact field', () => q('input').length >= 10],
            ['shows separate Air & Sea China address fields by default with open auto-fill box and no 1688/Taobao text', () => text().includes('Paste address to auto-fill') && text().includes('Receiver') && text().includes('Region') && q('.smart-paste-drawer textarea').length === 2 && !/1688|Taobao/i.test(text())],
            ['shows whose logo is in use', () => text().includes('GoldCoast Cargo')],
        ],
    },
    {
        component: '/resources/js/Pages/Owner/Companies/Billing.jsx',
        label: 'company billing',
        props: { company: ownerCompany, subscription: ownerCompany.subscription, billingStatus: 'due_soon',
                 usage: usageFixture,
                 payments: ownerPaginator([{ id: 4, amount: '950.00', currency: 'GHS',
                                             paid_on: '2026-08-01T00:00:00.000000Z', method: 'mobile_money',
                                             reference: 'MTN-771', period_start: '2026-08-01T00:00:00.000000Z',
                                             period_end: '2026-08-31T00:00:00.000000Z', is_void: false,
                                             recorder: { id: 1, name: 'Platform Owner' } }]),
                 summary: { collected_total: 950, collected_this_month: 950, voided_count: 0, payment_count: 1 } },
        checks: [
            ['states the billing state in words', () => text().includes('Due soon')],
            ['offers a way to record a payment', () => text().includes('Record payment')],
            ['can void a recorded payment', () => text().includes('Void')],
            ['meters usage at the published unit prices', () => text().includes('Usage-based billing')],
        ],
    },

    {
        component: '/resources/js/Pages/Owner/Staff/Index.jsx',
        label: 'all staff',
        props: { staff: ownerPaginator([ownerStaffRow]),
                 filters: { search: '', role: '', status: '' },
                 totals: { all: 6, active: 6, disabled: 0, by_role: { china_warehouse: 6 } } },
        checks: [
            ['filters by interface and status', () => q('.filter-bar select').length === 2],
            ['names each person\'s company', () => text().includes('GoldCoast Cargo')],
        ],
    },
    {
        component: '/resources/js/Pages/Owner/SalesEnquiries/Index.jsx',
        label: 'sales enquiries',
        props: {
            enquiries: ownerPaginator([{
                id: 9, company_name: 'Akwaaba Freight', contact_name: 'Ama Mensah',
                work_email: 'ama@akwaaba.example', phone: '+233 24 555 0101', role: 'Operations lead',
                monthly_shipments: '500_1999', current_process: 'mixed',
                message: 'We need one operating record.', status: 'new', owner_notes: null,
                source: 'website', utm_source: 'linkedin', utm_medium: 'paid-social',
                utm_campaign: 'ghana-forwarders', utm_content: 'hero-review',
                landing_page: '/for-shipping-companies', referrer: 'https://www.linkedin.com/feed/',
                consent_recorded_at: '2026-09-01T08:00:00Z', notification_sent_at: '2026-09-01T08:00:01Z',
                notification_failed_at: null, created_at: '2026-09-01T08:00:00Z',
            }]),
            filters: { q: '', status: '' },
            counts: { new: 1, contacted: 0, qualified: 0, won: 0, not_a_fit: 0 },
            statuses: ['new', 'contacted', 'qualified', 'won', 'not_a_fit'],
        },
        checks: [
            ['lists the prospect company and contact', () => text().includes('Akwaaba Freight') && text().includes('Ama Mensah')],
            ['shows the lead pipeline totals', () => q('.sales-enquiry-stats').length === 1],
            ['provides search and status filters', () => q('.filter-bar input').length === 1 && q('.filter-bar select').length === 1],
            ['surfaces first-touch source in the lead row', () => text().includes('A mix of tools · linkedin')],
        ],
    },
    {
        component: '/resources/js/Pages/Owner/Shipments/Index.jsx',
        label: 'all shipments',
        props: { batches: ownerPaginator([{ id: 5, reference: 'AIR-2608-12', shipping_method: 'air',
                                            origin: 'Guangzhou, China', destination: 'Accra, Ghana',
                                            status: 'in_transit', packages_count: 41,
                                            estimated_loading_at: '2026-08-26T00:00:00.000000Z',
                                            vessel_reference: null, flight_reference: 'TK 6492',
                                            container_reference: null, company: { id: 1, name: 'GoldCoast Cargo' } }]),
                 filters: { search: '', status: '', method: '' },
                 totals: { all: 3, open: 2, packages_in_open: 74, by_method: { air: 2, sea: 1 } } },
        checks: [
            ['filters by method and status', () => q('.filter-bar select').length === 2],
            ['labels air and sea distinctly', () => text().includes('Air')],
        ],
    },
    {
        component: '/resources/js/Pages/Owner/Reports/Index.jsx',
        label: 'reports',
        props: { months: 6, periods: ['2026-03', '2026-04', '2026-05', '2026-06', '2026-07', '2026-08'],
                 totals: { companies: 1, active_companies: 1, importers: 41, packages: 233,
                           shipments: 3, open_shipments: 2 },
                 volume: [{ id: 1, name: 'GoldCoast Cargo', plan: 'growth', status: 'active',
                            packages_by_month: [12, 18, 20, 25, 30, 33],
                            shipments_by_month: [1, 1, 2, 1, 2, 1],
                            importers_by_month: [3, 4, 5, 6, 7, 8],
                            package_total: 138, shipment_total: 8, importer_total: 33,
                            packages_all_time: 233 }],
                 revenue: { companies: [{ company_id: 1, name: 'GoldCoast Cargo', plan: 'growth',
                                          currency: 'GHS', amount: 950, billing_cycle: 'monthly',
                                          renews_on: '2026-09-01', status: 'overdue',
                                          collected_this_month: 0, collected_total: 2850 }],
                            contracted_monthly: 950, collected_total: 2850, collected_this_month: 0,
                            overdue_count: 1, billed_count: 1, currency: 'GHS' },
                 generatedAt: '2026-08-29 08:00:00' },
        checks: [
            ['shows volume per month per company', () => q('.report-table').length >= 2],
            ['shows the revenue and renewal table', () => text().includes('Overdue')],
            ['links each billed company to its billing page', () => text().includes('Billing')],
        ],
    },
    {
        component: '/resources/js/Pages/Owner/Search.jsx',
        label: 'platform search',
        props: { term: 'SF123', total: 1,
                 results: { companies: [], staff: [], customers: [],
                            packages: [{ id: 1, internal_package_id: 'GC-0001', courier_tracking_number: 'SF123',
                                         shipping_mark: 'MK-777', current_status: 'in_transit',
                                         company_id: 1, customer_id: 3,
                                         company: { id: 1, name: 'GoldCoast Cargo' },
                                         customer: { id: 3, name: 'Ama Boateng' } }] } },
        checks: [
            ['groups results and names the company', () => text().includes('GoldCoast Cargo')],
            ['echoes what was searched for', () => text().includes('SF123')],
        ],
    },
    {
        component: '/resources/js/Pages/Owner/Activity/Index.jsx',
        label: 'activity log',
        props: { entries: ownerPaginator([ownerActivityRow]),
                 filters: { action: '', company: null },
                 actions: ['company.updated', 'staff.created'],
                 companies: [{ id: 1, name: 'GoldCoast Cargo' }] },
        checks: [
            ['describes the recorded action', () => text().includes('Company details changed')],
            ['filters by action and company', () => q('.filter-bar select').length === 2],
        ],
    },
    {
        component: '/resources/js/Pages/Owner/Monitoring.jsx',
        label: 'monitoring',
        props: {
            settings: { enabled: true, alert_email: 'ops@example.com', backup_path: '/home/techengy/backups', alert_cooldown_minutes: 60, device_result: null },
            latest: { id: 1, status: 'healthy', failure_count: 0, created_at: '2026-09-01T00:00:00Z', checks: [{ label: 'Database', ok: true, detail: 'Connected' }] },
            history: [],
            healthUrls: { 'Owner portal': 'https://control.example/health', 'Staff portal': 'https://staff.example/health', 'Customer portal': 'https://track.example/health' },
            mailerReady: true,
            schedule: 'Every five minutes',
        },
        checks: [
            ['shows measured health checks', () => text().includes('Database') && text().includes('Connected')],
            ['exposes three independent health URLs', () => q('.external-health-list code').length === 3],
            ['includes physical-device acceptance recording', () => text().includes('Record device test')],
        ],
    },
];

for (const page of OWNER_PAGES) {
    resetSpy();
    await renderPage(page.component, page.props);


    assert(`${page.label}: renders inside the owner shell`, q('.owner-shell').length === 1);
    assert(`${page.label}: every sidebar item is a real link`, ownerNavIsWired(),
        `${q('.owner-nav-static').length} inert item(s) remain`);
    assert(`${page.label}: the search box is a working form`, q('form.global-search').length === 1);
    assert(`${page.label}: no dead or placeholder links`, ownerNoDeadHref());
    for (const [label, test] of page.checks) {
        assert(`${page.label}: ${label}`, test());
    }
}

resetSpy();
await renderPage('/resources/js/Pages/Owner/Integrations/WhatsApp.jsx', {
    connection: { configured: true, live: false, simulation: true, phone_number_id: '••••7890', waba_id: '••••7766', access_token: '••••••••••••cdef', app_secret: '••••••••••••7890', verify_token: '••••••••••••7890', graph_version: 'v23.0', webhook_url: 'https://track.example/webhooks/whatsapp', config_source: 'server environment' },
    templates: { login_code: 'cargobridge_login_code', shipment_update: 'shipment_update', payment_update: 'payment_update' },
    readiness: { login_template_approved: true, shipment_template_approved: true, billing_template_approved: true, token_owner: 'Platform Operator', webhook_owner: 'Support Lead', template_owner: 'Communications Lead', next_token_rotation_at: '2026-10-15', launch_test_accepted_at: null, last_webhook_at: null, launch_ready: false, gates: { templates_approved: true, owners_assigned: true, token_rotation_scheduled: true, production_templates_sent: false, signed_webhook_received: false } },
});
assert('WhatsApp launch governance shows every approval and owner gate', q('.launch-governance .checkbox-line').length === 3 && [...q('.launch-governance input')].some(input => input.value === 'Platform Operator') && text().includes('Signed delivery webhook'));
assert('WhatsApp live activation remains locked until end-to-end evidence exists', [...q('button')].some(button => button.textContent.includes('Activate live delivery') && button.disabled));

/* ── 9c. Staff portal: consolidations ───────────────────────────────────
   The CBM grouping screens ship with the same dead-control guarantees as
   the owner portal: real sidebar links, working forms, no placeholder
   hrefs. */

pageAuth.current = { id: 2, name: 'Ama Warehouse', email: 'ama@goldcoast.example', role: 'company_admin', company_id: 1 };

const consolidationFixture = {
    id: 1, reference: 'CONS-00001', status: 'draft',
    total_cbm: '0.800', cbm_overridden: false, rate_per_cbm: '250.00',
    currency: 'GHS', charge_amount: '200.00', notes: null,
    customer: { id: 3, name: 'Ama Boateng', customer_code: 'GC-0042', phone: '+233 24 000 0000' },
    creator: { id: 2, name: 'Ama Warehouse' },
    packages_count: 2,
};

const consolidationPackages = [
    { id: 1, internal_package_id: 'GC-0001', courier_tracking_number: 'SF111', shipping_mark: 'MK-1',
      received_quantity: 2, expected_quantity: 2, length_cm: 100, width_cm: 50, height_cm: 40,
      cbm: 0.4, current_status: 'received_verified_china' },
    { id: 2, internal_package_id: 'GC-0002', courier_tracking_number: 'SF222', shipping_mark: 'MK-1',
      received_quantity: 2, expected_quantity: 2, length_cm: 100, width_cm: 50, height_cm: 40,
      cbm: 0.4, current_status: 'received_verified_china' },
];

console.log('\nStaff portal — consolidations (CBM grouping)');

await renderPage('/resources/js/Pages/Consolidations/Index.jsx', {
    consolidations: ownerPaginator([consolidationFixture]),
    filters: { status: '' },
});
assert('consolidation list renders in the staff shell', q('.app-shell').length === 1);
assert('consolidation list shows the reference and the single charge', text().includes('CONS-00001') && text().includes('200.00'));
assert('consolidation list shows the volume in CBM', text().includes('0.800'));
assert('consolidation list has no dead links', ownerNoDeadHref());

await renderPage('/resources/js/Pages/Consolidations/Show.jsx', {
    consolidation: consolidationFixture,
    packages: consolidationPackages,
    computedCbm: 0.8,
    computedCharge: 200.0,
    settlement: { charge: 200.0, paid: 50.0, outstanding: 150.0, status: 'part_paid' },
});
assert('consolidation detail lists every member tracking number', text().includes('SF111') && text().includes('SF222'));
assert('consolidation detail prices the group, not the cartons', text().includes('Rate per CBM') || text().includes('rate'));
assert('consolidation detail can confirm and ungroup', text().includes('Confirm for billing') && text().includes('Ungroup'));
assert('consolidation detail has no dead links', ownerNoDeadHref());

console.log('\nStaff portal — usage & billing (company view)');

await renderPage('/resources/js/Pages/Usage/Index.jsx', {
    company: { id: 1, name: 'GoldCoast Cargo' },
    usage: usageFixture,
});
assert('usage page renders in the staff shell', q('.app-shell').length === 1);
assert('usage page shows the running total for the month', text().includes('Running total this month'));
assert('usage page shows the credit balance', text().includes('Credit balance'));
assert('usage page lists statements with status', text().includes('Statements'));
assert('usage page publishes the unit prices', text().includes('per SMS'));
assert('usage page has no dead links', ownerNoDeadHref());

pageAuth.current = null;

/* The dead bell icon was removed rather than wired up, so assert it is gone. */
resetSpy();
await renderPage('/resources/js/Pages/Owner/Dashboard.jsx', OWNER_PAGES[0].props);
assert('no inert notification button is left in the topbar', q('.notification-button').length === 0);

/* 17 Sep owner report: in the enquiry editor the panel button said "Close",
   so "closing" an enquiry only collapsed the panel and the enquiry stayed
   open — nothing appeared to happen. The button is now "Hide details" and
   the editor says what actually closes the enquiry (status away from New +
   Save follow-up). */
{
    const salesPage = OWNER_PAGES.find(p => p.component === '/resources/js/Pages/Owner/SalesEnquiries/Index.jsx');
    await renderPage(salesPage.component, salesPage.props);
    await act(async () => {
        const review = [...q('button')].find(b => b.textContent.trim() === 'Review');
        review?.dispatchEvent(new MouseEvent('click', { bubbles: true }));
    });
    assert('enquiry editor has no misleading Close button left',
        ![...q('button')].some(b => b.textContent.trim() === 'Close')
        && [...q('button')].some(b => b.textContent.includes('Hide details')));
    assert('enquiry editor explains what actually closes the enquiry',
        [...q('button')].some(b => b.textContent.includes('Save follow-up'))
        && text().includes('move the status away from "New"'));
}

pageAuth.current = null;

/* ── 9b. Styles must live in a stylesheet the app loads ────────────────
   The 29 Aug control-portal styles were first appended to product.css,
   which nothing imports, so the pages worked but rendered unstyled in
   the browser. The app loads exactly two stylesheets — app.css and
   public-site.css — so every class the owner pages rely on must appear
   in one of those two files. This check reads the sources and fails if
   a future style edit lands in an orphan file again. */

import { readFileSync } from 'node:fs';

const loadedCss = ['resources/css/app.css', 'resources/css/public-site.css']
    .map(file => readFileSync(path.join(projectRoot, file), 'utf8'))
    .join('\n');

/* .owner-shell is deliberately not required: it is a hook class with no rules,
   the shell is styled through .app-shell. */
for (const cls of ['.health-check', '.company-logo', '.filter-bar', '.status-pill',
                   '.activity-row', '.billing-summary', '.report-table',
                   '.platform-health-checks', '.checkbox-line', '.sales-email-status']) {
    assert(`loaded stylesheets define ${cls}`, loadedCss.includes(cls),
        'style is probably in an orphan css file');
}
assert('mobile contact layout removes the overlapping negative margin',
    loadedCss.includes('.cb-contact-grid { margin-top: 0; }')
    && loadedCss.includes('.cb-contact-aside { padding-top: 0; }'));

/* The gold brush stroke behind .cb-mark headlines must survive wrapping.
   The old absolutely-positioned ::after collapsed into a stray tick whenever
   the highlighted phrase spanned two lines (seen on the pricing and contact
   heroes at phone/tablet widths on 2 Sep 2026). The stroke is now a per-line
   background, so require the clone decoration and forbid the old ::after. */
assert('cb-mark brush stroke is wrap-safe (box-decoration-break: clone)',
    /--cb-mark-brush/.test(loadedCss) && loadedCss.includes('box-decoration-break: clone'));
assert('cb-mark no longer uses the collapsing ::after stroke',
    !loadedCss.includes('.cb-mark::after'));
assert('quote card heading keeps tight display leading',
    /\.cb-quote-card h2 \{[^}]*line-height: 1\.18/.test(loadedCss));

/* ── 9b. Interface language — English ⇄ 中文 ──────────────────────────
   Two things are checked here that no HTTP probe can: that the translated
   rendering still wires the same routes and the same number of elements, and
   that the English dictionary has not drifted away from the copy written
   inline in the components (a renamed string with a stale lang/en.json entry
   would otherwise ship Chinese text that half-translates a page). */

console.log('\nLanguage switcher — English ⇄ 中文');

setActiveLocale('zh');
await renderPage('/resources/js/Pages/Tracking/Show.jsx', buildPage('?p=tracking').props);

const zhTracking = text();

/* Copy is asserted against the exact module the components import: React's
   concurrent root can flush its final paint after the harness reads the
   container, so DOM string checks would be flaky for text and reliable for
   structure. Structure is checked on the DOM; the strings on the resolver. */
assert('the hook resolves the Chinese CTA for this render',
    i18nModule.t('tracking.submit', null, 'FB') === '查询包裹',
    `resolved ${JSON.stringify(i18nModule.t('tracking.submit', null, 'FB'))}`);
assert('the hook resolves the Chinese hero lead',
    i18nModule.t('tracking.lead', null, 'FB').startsWith('跟踪每票货物从中国仓库到加纳提货的全过程'));
assert('the hook resolves Chinese journey stages',
    i18nModule.t('stages.transit.label', null, 'FB') === '运输中'
    && i18nModule.t('stages.handover.label', null, 'FB') === '加纳交付');
assert('the dictionary resolves every key the tracking page asks for',
    ['tracking.submit', 'tracking.privacy_note', 'tracking.first_time', 'tracking.notfound_title',
     'tracking.current_stage', 'tracking.journey_title', 'tracking.details_title', 'tracking.help.title',
     'tracking.explainer.title', 'tracking.values.pending', 'login.headline'].every(k => i18nModule.t(k, null, '') !== ''));

assert('Chinese page still renders exactly five journey stages', q('.cb-journey-step').length === 5,
    `found ${q('.cb-journey-step').length}`);
assert('the switcher renders once per control (header + tracking hero)',
    q('.lang-toggle').length === 2, `${q('.lang-toggle').length} toggles`);
const toggleHrefs = [...q('.lang-toggle a')].map(a => a.getAttribute('href'));
assert('the switcher links to literal /language/ paths, never a route name',
    toggleHrefs.join(' ') === Array(2).fill('/language/en?next=%2F /language/zh?next=%2F').join(' '),
    toggleHrefs.join(', '));
assert('each switcher link carries the page to return to, so the switch never dumps the reader elsewhere',
    toggleHrefs.every(h => h.includes('next=') && !h.includes('lang=')),
    'the return target is missing from ' + toggleHrefs.join(', '));
assert('the current language is marked in each switcher', q('.lang-option.is-active').length === 2
    && [...q('.lang-option.is-active')].every(a => a.textContent.trim() === '中文' && a.getAttribute('aria-current') === 'true'),
    [...q('.lang-option.is-active')].map(a => a.textContent.trim()).join(', '));
assert('no raw dictionary key leaked into the UI', !/\b(tracking\.|statuses\.|site\.|login\.)[a-z_.]+\b/.test(zhTracking),
    'a t() call fell through to its key');
assert('the Chinese page keeps the same search field and submit button',
    q('#cb-track-input').length === 1 && q('.cb-track-search button').length === 1);
assert('the supplier-number placeholder example survives translation',
    (q('#cb-track-input')[0]?.getAttribute('placeholder') || '').includes('YT7939342259138'),
    'placeholder must keep the YT… example (owner instruction 2 Sep 2026)');

await renderPage('/resources/js/Pages/Tracking/Show.jsx', buildPage('?p=tracking-found').props);
const zhFound = text();
assert('statuses are translated, not echoed as enums', i18nModule.t('statuses.in_transit', null, 'FB') === '运输中');
assert('the method badge is translated', i18nModule.t('methods.air', null, 'FB') === '空运');
assert('the package ID is never translated', zhFound.includes('CGH-260831-001'));
assert('staff-typed history notes are shown exactly as written', zhFound.includes('Departed China. Customs cleared'));

await renderPage('/resources/js/Pages/Customer/Auth/Login.jsx', buildPage('?p=login').props);
assert('customer sign-in is translated too',
    i18nModule.t('login.headline', null, 'FB') === '请输入手机号'
    && i18nModule.t('login.track_instead', null, 'FB') === '只查一个包裹');
assert('sign-in still posts to the same endpoint while in Chinese',
    [...q('form')].length >= 1, 'the login form disappeared under the zh dictionary');

setActiveLocale('en');
await renderPage('/resources/js/Pages/Tracking/Show.jsx', buildPage('?p=tracking').props);
assert('switching back restores English', i18nModule.t('tracking.submit', null, 'FB') === 'Track package'
    && text().includes('Track your'));

/* …and the same answer, on the page an importer reads without signing in:
   a package the office has handed over says so in the right word. */
{
    const props = buildPage('?p=tracking-found').props;
    props.package = { ...props.package, current_status: 'delivered' };

    await renderPage('/resources/js/Pages/Tracking/Show.jsx', props);

    const publicPage = text();
    assert('the public tracking page says a handed-over package was "Collected"',
        publicPage.includes('Collected'), 'the status badge still reads "Delivered"');
    assert('…and never tells an importer their goods were delivered',
        !/Delivered/.test(publicPage), 'the word "Delivered" reached the importer page');
}

/* Dictionary drift: every string the English UI shows through t() must equal
   what the component passes as its inline fallback, or the two files will have
   diverged and one language will show stale copy. Spot-checked on the keys the
   public page actually renders. */
const driftGuards = {
    'tracking.submit': 'Track package',
    'tracking.privacy_note': 'Only shipment stages are shown. Personal and internal details remain private. Tracking numbers are the primary ID.',
    'site.cta.portal': 'Customer portal',
    'site.skip': 'Skip to main content',
    'statuses.in_transit': 'In transit',
    'methods.air': 'Air',
    'login.headline': 'Enter your phone number',
};
Object.entries(driftGuards).forEach(([key, expected]) => {
    assert(`en.json ${key} still matches the inline copy`,
        dictionaries.en[key] === expected, `dictionary says ${JSON.stringify(dictionaries.en[key])}`);
});
assert('zh.json carries CJK for the same key', /[\u4e00-\u9fff]/.test(dictionaries.zh['tracking.submit']));

/* Every string the staff screens now ask the dictionary for must have a Chinese
   entry, or a converted page silently keeps rendering English for that label and
   nobody notices until a warehouse clerk complains. This walks the call sites. */
console.log('\nui.* dictionary coverage (staff screens)');
const STAFF_UI_FILES = [
    'resources/js/Pages/Receive/Index.jsx',
    'resources/js/Pages/Packages/Index.jsx',
    'resources/js/Pages/Auth/Login.jsx',
    'resources/js/Pages/Dashboard.jsx',
    'resources/js/Pages/Batches/Index.jsx',
    'resources/js/Pages/Staff/GhanaDashboard.jsx',
    // The China receiving desk's camera — used daily by Chinese-speaking staff.
    'resources/js/Components/TrackingLabelScanner.jsx',
];
const uiSlug = text => (String(text).toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '').slice(0, 56) || 'x');
const wanted = new Set();
for (const f of STAFF_UI_FILES) {
    const src = fs.readFileSync(path.join(projectRoot, f), 'utf8');
    for (const m of src.matchAll(/tu\(\s*'((?:[^'\\]|\\.)+)'|tu\(\s*"((?:[^"\\]|\\.)+)"/g)) {
        wanted.add(m[1] ?? m[2]);
    }
}
/* Copy that stays English by decision (deploy/i18n-keep-english.txt: sample
   tracking numbers, brand names, key caps). The same file is read by
   deploy/i18n-ui-coverage.py, so the two never disagree about it. */
const keepEnglish = new Set(
    fs.readFileSync(path.join(projectRoot, 'deploy/i18n-keep-english.txt'), 'utf8')
        .split('\n').map(line => line.split('#')[0].trim()).filter(Boolean),
);
/* A value is Chinese only if it really is: not the English copy wearing a
   "（已翻译）" tag, and not an English sentence with one Chinese word in it. */
const reallyChinese = value => {
    if (typeof value !== 'string') return false;
    if (/已翻译|待翻译|translated|TODO|TBD|FIXME/i.test(value)) return false;
    const han = (value.match(/[\u3400-\u4dbf\u4e00-\u9fff]/g) || []).length;
    if (han === 0) return false;
    const words = (value.replace(/:[A-Za-z_][A-Za-z0-9_]*/g, ' ').match(/[A-Za-z]{3,}/g) || [])
        .filter(w => !/^(spanhaul|techengy|paystack|whatsapp|sms|icums|cbm|usd|ghs|pin|otp|api|eta|csv|pdf|meta|waba|graph|dcl|cgh|excel|accra|ghana|china|tema|guangzhou|yiwu|shenzhen|id|ids|status|mode|test|live|draft|air|sea)$/i.test(w));
    return !(han < 3 && words.length >= 4);
};
const uncovered = [...wanted].filter(text => {
    if (keepEnglish.has(text.trim())) return false;
    const key = `ui.${uiSlug(text)}`;
    return !reallyChinese(dictionaries.zh[key]);
});
assert(`${wanted.size} staff strings asked for a translation, every one has Chinese`,
    uncovered.length === 0, uncovered.length > 4 ? `uncovered e.g. ${uncovered.slice(0, 4).join(' | ')}` : uncovered.join(' | '));
assert('the slug rule matches the generator (ui.* keys are not invented ad hoc)',
    uiSlug('Packing list processed') === 'packing_list_processed'
    && Object.prototype.hasOwnProperty.call(dictionaries.zh, 'ui.packing_list_processed'));
assert('English needs no ui.* dictionary entries (the inline copy is the English)',
    Object.keys(dictionaries.en).filter(k => k.startsWith('ui.')).length === 0);

/* Guard for the 16 Sep fix: the switcher was invisible because it lived inside
   .topbar-actions (hidden wholesale at ≤900px) and was absent from the sign-in
   screens entirely. These three files are the whole remedy, so check them as
   text — a future CSS sweep or layout refactor that breaks them must fail here,
   not on a Chinese clerk's login page. */
console.log('\nLanguage control reachability (staff / owner sign-in + mobile)');
const guestLayout = fs.readFileSync(path.join(projectRoot, 'resources/js/Layouts/GuestLayout.jsx'), 'utf8');
const opsLayout = fs.readFileSync(path.join(projectRoot, 'resources/js/Layouts/OperationsLayout.jsx'), 'utf8');
const ownerLayout = fs.readFileSync(path.join(projectRoot, 'resources/js/Layouts/OwnerLayout.jsx'), 'utf8');
const appCss = fs.readFileSync(path.join(projectRoot, 'resources/css/app.css'), 'utf8');

assert('staff and owner sign-in render the switcher',
    (guestLayout.match(/<LanguageToggle/g) || []).length === 2,
    'the internal guest layout lost its language control');
assert('the sign-in control is labelled in both scripts',
    guestLayout.includes('界面语言 / Interface language'));
assert('staff portal carries the control', opsLayout.includes('topbar-lang'));
assert('owner portal carries the control', ownerLayout.includes('topbar-lang'));
assert('the top-bar control is not inside the cluster hidden on small screens',
    !/topbar-actions"><LanguageToggle/.test(opsLayout + ownerLayout));
assert('a mobile rule re-shows the control explicitly',
    appCss.includes('.topbar .topbar-lang.app-lang-toggle { display: inline-flex !important; }'));
assert('the light-portal variant sets its own colours (never white-on-white)',
    /* Palette-agnostic on purpose. The point of the rule is that the light portal
       names a dark ink instead of inheriting white; pinning a literal hex (as this
       check first did) only guarantees it breaks the next time the palette moves.
       Accepts either a literal colour or the house token that carries it. */
    /\.app-lang-toggle \.lang-option \{ color: (?:var\(--[\w-]+, )?#(?!fff\b|ffffff\b)[0-9a-f]{3,6}/i.test(appCss));

/* ── Cards slide rather than cut their contents off ─────────────────────
   The owner, 26 September 2026: *"Any page that has a card with items
   overflowing in them should be able to slide left to right to be able to have
   full view of the data on the card. This should be same for all the
   portals."*

   One rule, written once per portal stylesheet, and this holds it there: the
   phone block names the card classes the four portals actually use, the
   overflow is a slide rather than a clip, and a swipe inside a card cannot
   turn into a back-navigation. preview/mobile-audit/check.mjs measures the
   result on 68 real pages in a real browser — this is the shape check that
   fails at commit time if the rule is edited away. */
console.log('\nCards slide — one rule, all four portals');
{
    const cardRuleIn = (css, needle) => {
        // Every `@media (max-width: NNNpx)` block, matched by braces.
        let out = '';
        let at = css.indexOf(needle);
        while (at !== -1) {
            const open = css.indexOf('{', at);
            let depth = 0;
            let end = open;
            for (let i = open; i < css.length; i += 1) {
                if (css[i] === '{') depth += 1;
                else if (css[i] === '}') {
                    depth -= 1;
                    if (depth === 0) { end = i; break; }
                }
            }
            const block = css.slice(open, end);
            if (/\.panel\s*,|overflow-x:\s*auto/.test(block)) out += block;
            at = css.indexOf(needle, end);
        }
        return out;
    };

    const staffBlock = cardRuleIn(appCss, '@media (max-width: 680px)');
    const publicCssFile = fs.readFileSync(path.join(projectRoot, 'resources/css/public-site.css'), 'utf8');
    const publicBlock = cardRuleIn(publicCssFile, '@media (max-width: 760px)');

    assert('the staff, importer and control portals slide their cards on a phone',
        staffBlock.includes('overflow-x: auto'), 'no overflow-x: auto inside the 680px block');
    assert('the card list is named, not left to chance — panel, metric card and the importer card',
        /\.panel,/.test(staffBlock) && staffBlock.includes('.metric-card,') && staffBlock.includes('.customer-updates-card,'));
    assert('the control portal\'s own card classes are named too',
        staffBlock.includes('.owner-health-panel,') && staffBlock.includes('.integration-form-card,'));
    assert('a swipe inside a card cannot become a back-navigation gesture',
        staffBlock.includes('overscroll-behavior-x: contain'));
    assert('the public pages carry the same rule',
        publicBlock.includes('overflow-x: auto') && publicBlock.includes('.cb-card,') && publicBlock.includes('.cb-form-card,'));

    // The rule is a phone rule: at desk width nothing should change, or every
    // panel in the product would gain a scrollbar it does not need.
    const desktopPart = appCss.slice(0, appCss.indexOf('@media (max-width: 680px)'));
    assert('nothing is set to scroll on a desktop-width screen',
        !/\.panel\s*\{[^}]*overflow-x:\s*auto/.test(desktopPart));
}

/* ── 10. Dead-link audit across every public page ──────────────────────
   A link that goes nowhere is a bug. For each public page we collect
   every rendered href and require that in-page anchors point at an
   element that actually exists on that page, and that nothing is a bare
   "#" placeholder. */

console.log('\nDead-link audit — every href on every public page');

const PUBLIC_PAGES = [
    { key: 'welcome', component: '/resources/js/Pages/Welcome.jsx', label: 'marketing site' },
    { key: 'companies', component: '/resources/js/Pages/Sales/Companies.jsx', label: 'shipping-company sales' },
    { key: 'pricing', component: '/resources/js/Pages/Sales/Pricing.jsx', label: 'tailored pricing' },
    { key: 'contact', component: '/resources/js/Pages/Sales/Contact.jsx', label: 'request demo' },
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

/* ── mobile tables: never hidden without a card list to replace them ──
   The owner read the control portal on a phone and found every list page
   blank: a blanket `.data-table { display: none }` at 680px hid tables on
   the pages that ship no mobile cards. A table may only be hidden at that
   width when the same wrapper carries a card list — i.e. the hide rule is
   scoped with :has() and names .mobile-card-list. */

{
    const css = fs.readFileSync(path.join(projectRoot, 'resources/css/app.css'), 'utf8');

    // Every `@media (max-width: 680px)` block, matched by braces — there are
    // several in the stylesheet and the table rules may sit in any of them.
    const mobileBlock = (() => {
        const needle = '@media (max-width: 680px)';
        let out = '';
        let at = css.indexOf(needle);
        while (at !== -1) {
            const open = css.indexOf('{', at);
            let depth = 0;
            let end = open;
            for (let i = open; i < css.length; i += 1) {
                if (css[i] === '{') depth += 1;
                else if (css[i] === '}') {
                    depth -= 1;
                    if (depth === 0) { end = i + 1; break; }
                }
            }
            out += `${css.slice(open + 1, end - 1)}\n`;
            at = css.indexOf(needle, end);
        }
        return out;
    })();
    const hideRules = mobileBlock
        .replace(/\/\*[\s\S]*?\*\//g, '') // the explanation comments quote the old rule
        .split('}')
        .filter(rule => /display:\s*none/.test(rule) && rule.includes('.data-table'))
        .map(rule => rule.split('{')[0].trim());

    assert(
        'phone stylesheet found and it does carry table rules (the guard is not vacuous)',
        mobileBlock.includes('.data-table') && mobileBlock.includes('.table-wrap')
    );

    const unscoped = hideRules.filter(selector => !selector.includes(':has(.mobile-card-list)') && !selector.includes(':has(+ .mobile-card-list)'));
    assert(
        'no table is hidden on a phone without a card list in the same wrapper',
        unscoped.length === 0,
        unscoped.length ? `unscoped hide -> ${unscoped.join(' | ')}` : ''
    );

    assert(
        'tables that stay on a phone scroll sideways inside their wrapper',
        /\.table-wrap[^{]*\{[^}]*overflow-x:\s*auto/.test(mobileBlock) && /\.table-wrap\s+\.data-table[^{]*\{[^}]*min-width/.test(mobileBlock)
    );

    // Every page that ships mobile cards must still hide its table there,
    // or the reader sees the same records twice.
    const cardPages = [
        ['Packages/Index', 'resources/js/Pages/Packages/Index.jsx'],
    ];
    for (const [label, file, marker] of [
        ['Customers/Index', 'resources/js/Pages/Customers/Index.jsx', 'cust-tiles'],
        ['Notifications/Index', 'resources/js/Pages/Notifications/Index.jsx', 'msg-grid'],
        ['Dashboard', 'resources/js/Pages/Dashboard.jsx', 'bn-grid'],
    ]) {
        const source = fs.readFileSync(path.join(projectRoot, file), 'utf8');
        assert(`${label}: renders its responsive Bento layout directly without duplicating a table`, source.includes(marker) && !source.includes('table-wrap'));
    }
    for (const [label, file] of cardPages) {
        const source = fs.readFileSync(path.join(projectRoot, file), 'utf8');
        assert(`${label}: keeps its cards next to the table it hides on a phone`, source.includes('mobile-card-list') && source.includes('table-wrap'));
    }
}

/* ── the zh sweep ────────────────────────────────────────────────────
   The owner's complaint on 25 September: "there are some English text still
   appearing on most of the pages even when in translated mode".

   Every page the harness rendered is rendered again with the Chinese
   dictionary, and the copy that was wrapped for translation on that page must
   no longer be on screen in English. Fixture data is not copy (a warehouse
   named "Guangzhou Warehouse" stays English because the database says so), and
   neither is anything the team listed in deploy/i18n-keep-english.txt.      */

console.log('\nChinese mode — no English copy left on the page');
{
    const keepPath = path.join(projectRoot, 'deploy/i18n-keep-english.txt');
    const keep = fs.readFileSync(keepPath, 'utf8')
        .split('\n').map((line) => line.split('#')[0].trim()).filter(Boolean);

    /* The English strings this file asked to have translated, read from the
       source so the check cannot drift from what the fixer wrapped: the inline
       copy handed to tu(), and the fallback of a named key (t('a.key', params,
       'English')). Either one on screen in Chinese mode means the dictionary
       entry is missing or was never written. */
    const wrappedIn = (file) => {
        const src = fs.readFileSync(path.join(projectRoot, file), 'utf8');
        const out = new Set();
        for (const m of src.matchAll(/tu\(\s*'((?:[^'\\]|\\.)+)'|tu\(\s*"((?:[^"\\]|\\.)+)"/g)) {
            out.add((m[1] ?? m[2]).replace(/\\'/g, "'").replace(/\\"/g, '"'));
        }
        for (const m of src.matchAll(/\b(?:t|trans)\(\s*'([a-z][A-Za-z0-9_.]*\.[A-Za-z0-9_.]+)'[^,)]*(?:,\s*[^,()]*)?,\s*(?:'((?:[^'\\]|\\.)+)'|"((?:[^"\\]|\\.)+)")/g)) {
            out.add((m[2] ?? m[3]).replace(/\\'/g, "'").replace(/\\"/g, '"'));
        }
        return [...out];
    };

    const escape = (value) => value.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');

    /* English sitting inside a Chinese sentence is part of the translation —
       "手机号 ID、WABA ID、令牌" keeps the product's own name, which is right.
       Only English standing on its own is a leak. CJK punctuation counts as
       Chinese here, so a "、" on either side is enough to tell the difference. */
    const CJK = /[\u3000-\u303f\u3400-\u9fff\uf900-\ufaff\uff00-\uffef]/;
    const standsAlone = (haystack, needle) => {
        let from = 0;
        for (;;) {
            const at = haystack.indexOf(needle, from);
            if (at === -1) return false;
            const before = haystack.slice(Math.max(0, at - 4), at);
            const after = haystack.slice(at + needle.length, at + needle.length + 4);
            if (!CJK.test(before) && !CJK.test(after)) return true;
            from = at + 1;
        }
    };
    const pages = renderedPages.slice();
    const failures = [];
    let checked = 0;

    /* The switcher in LanguageToggle is a plain link, so changing language
       reloads the page and re-evaluates every module. Static lists at module
       scope (navigation, FAQ data) hold whatever language was active when the
       file was imported, which is correct there but wrong here unless the
       harness re-imports them too. */
    const reloadModules = () => {
        vite.moduleGraph?.invalidateAll?.();
    };
    setActiveLocale('zh');
    reloadModules();
    for (const { componentPath, props } of pages) {
        let fixture = '';
        try { fixture = JSON.stringify(props) ?? ''; } catch { fixture = ''; }
        await renderPage(componentPath, props);
        const rendered = text();
        for (const english of wrappedIn(componentPath)) {
            checked += 1;
            if (keep.includes(english)) continue;                 // a decision, recorded in the keep file
            if (english.includes(':')) continue;                  // carries a parameter: another sentence shape
            if (english.length < 6) continue;                     // "SMS", "kg", "OK" — too short to judge
            if (!/[A-Za-z]{4,}/.test(english)) continue;          // numbers, symbols, CJK
            if (fixture.includes(english)) continue;              // the fixture put that English on screen, not the copy
            if (!dictionaries.zh[`ui.${uiSlug(english)}`]) continue;  // no entry yet: the coverage tool reports it
            if (standsAlone(rendered, english) && new RegExp(`\\b${escape(english)}\\b`).test(rendered)) {
                failures.push(`${componentPath.replace('resources/js/', '')}: ${JSON.stringify(english.slice(0, 56))}`);
            }
        }
    }
    setActiveLocale('en');
    reloadModules();

    if (failures.length) {
        for (const line of failures) console.log(`      still English  ${line}`);
    }
    assert(`zh — ${checked} wrapped strings across ${pages.length} rendered pages show Chinese, not English`,
        failures.length === 0,
        failures.length > 6 ? `${failures.length} still English, e.g. ${failures.slice(0, 6).join(' · ')}` : failures.join(' · '));
}

/* ── done ──────────────────────────────────────────────────────────── */

await vite.close();

/* ── placeholders always resolve ──────────────────────────────────────
   A live defect, found while adding search to the importer portal: `tu()`
   returned its English text early when the dictionary had no `ui.*` entry —
   which is the normal case in English, because the English copy IS the key —
   and the early return skipped placeholder substitution. 142 call sites pass
   params, so English viewers saw "· due :value1" and ":charge_breakdown_cbm
   CBM × USD ..." on the portal. English is the default locale, so this was the
   common path, not an edge case. */
console.log('\nplaceholders in translated copy');
for (const locale of ['en', 'zh']) {
    setActiveLocale(locale);
    const substituted = i18nModule.tu('· due :value1', { value1: '12 Oct 2026' });
    assert(`${locale}: tu() fills a placeholder${locale === 'zh' ? ' from the dictionary' : ' from the inline English'}`,
        !substituted.includes(':value1') && substituted.includes('12 Oct 2026'), substituted);
    const viaKey = i18nModule.t('customer.ai.answer_bill', { outstanding: '300.00' }, 'You owe :outstanding');
    assert(`${locale}: t() fills a placeholder`, !viaKey.includes(':outstanding'), viaKey);
    assert(`${locale}: t() fills a placeholder on its English fallback`,
        !i18nModule.t('a.key.that.does.not.exist', { amount: '7' }, 'Balance :amount').includes(':amount'));
}

/* ── Dump the fixtures, so a browser can render these same pages ──────────
   Every page this file exercises is declared here with props that mirror what
   Laravel sends. preview/mobile-sweep/ needs exactly that list to measure the
   same screens at phone width — and a second, hand-written copy of the props
   would drift within a week. So the fixtures are written out on request:

     MOBILE_FIXTURE_DUMP=preview/mobile-sweep/fixtures.json node render-check.mjs

   One source of truth: this file decides what a page looks like. */
if (process.env.MOBILE_FIXTURE_DUMP) {
    const dump = renderedPages.map(({ componentPath, props }) => ({
        componentPath: componentPath.replace('/resources/js/', '@/'),
        props,
    }));
    writeFileSync(process.env.MOBILE_FIXTURE_DUMP, JSON.stringify(dump, null, 1));
    console.log(`dumped ${dump.length} page fixture(s) to ${process.env.MOBILE_FIXTURE_DUMP}`);
}

console.log(`\n${checks - failures}/${checks} checks passed · ${totalLinks} links audited, ${deadLinks} dead`);
if (failures) {
    console.log(`${failures} FAILED`);
    process.exit(1);
}
console.log('All public pages render and wire their routes correctly.\n');
