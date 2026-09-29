/* ════════════════════════════════════════════════════════════════════
   Menu check — the organisation of the three portals.

     node preview/nav/check.mjs

   The owner asked for the system to be "more organized and simple to
   relate, use and navigate" and approved the full reorganisation: five
   groups in the same order everywhere, named after the job, with an
   empty group folded away rather than shown as a heading over nothing.

   A reorganisation is exactly the kind of change that quietly loses
   something — a link that used to be there and now is not, or a desk a
   role can no longer reach. So this harness renders the REAL layouts for
   every role and asserts the promises made to him:

     1. THE FIVE GROUPS, in the same order, in all three portals.
     2. NOTHING LOST — every route reachable in a role's menu before the
        change is still on that role's menu, and every one of those route
        names still exists in routes/web.php.
     3. NO EMPTY GROUP — a group with nothing in it for a role is folded
        away, never rendered as a bare heading.
     4. NO WALL OF ITEMS — no group holds more than six.
     5. The rename that the whole thing exists for: "Alerts" and
        "Notifications" are no longer two names for nearly the same word,
        in English or in Chinese.
     6. Mobile first: the same groups are what a phone reads.

   It renders the layouts directly rather than a page, because the menu
   belongs to the layout: a page's own fixtures can rot, and this check
   should never pass or fail because a package list stopped paginating.
   ════════════════════════════════════════════════════════════════════ */

import { JSDOM } from 'jsdom';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { createServer } from 'vite';

const root = path.dirname(fileURLToPath(import.meta.url));
const projectRoot = path.resolve(root, '..', '..');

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
global.localStorage = dom.window.localStorage;

if (!('oninput' in dom.window.document)) {
    Object.defineProperty(dom.window.document, 'oninput', { value: () => {}, configurable: true });
}

const noop = () => {};
dom.window.Element.prototype.attachEvent = noop;
dom.window.Element.prototype.detachEvent = noop;
dom.window.attachEvent = noop;
dom.window.detachEvent = noop;

const { createElement, act } = await import('react');
const { createRoot } = await import('react-dom/client');

const vite = await createServer({
    root: projectRoot,
    logLevel: 'error',
    server: { middlewareMode: true },
    appType: 'custom',
    resolve: {
        alias: [
            { find: '@', replacement: path.join(projectRoot, 'resources/js') },
            { find: /^@inertiajs\/react$/, replacement: path.join(projectRoot, 'preview/inertia-stub.jsx') },
        ],
    },
    optimizeDeps: { noDiscovery: true },
});

const { pageAuth, pageCompany } = await vite.ssrLoadModule('/preview/inertia-stub.jsx');
const { installRouteMock } = await vite.ssrLoadModule('/preview/mock.js');
installRouteMock();

/* ── the paths the menus link to ─────────────────────────────────────
   Ziggy is not loaded in Node, so the nav's route names are resolved
   through this table. The values are the real paths from routes/web.php,
   and assertion 2 below re-reads that file so the table cannot drift into
   fiction: a name here that the application no longer routes is a
   failure, not a footnote. */
const PATHS = {
    'dashboard': '/dashboard',
    'packages.index': '/packages',
    'packages.details': '/cargo-details',
    'receive.index': '/receive',
    'schedules.index': '/loading-schedules',
    'batches.index': '/shipments',
    'clearance.index': '/clearance',
    'consolidations.index': '/consolidations',
    'usage.index': '/usage-billing',
    'reports.index': '/reports',
    'customers.index': '/customers',
    'team.index': '/team',
    'notifications.index': '/notifications',
    'company.settings.edit': '/company-settings',
    'staff.guide': '/guide',
    'staff.alerts.index': '/alerts',
    'staff.problems.index': '/problems',
    'owner.dashboard': '/control',
    'owner.companies.index': '/control/companies',
    'owner.sales-enquiries.index': '/control/sales-enquiries',
    'owner.staff.index': '/control/staff',
    'owner.shipments.index': '/control/shipments',
    'owner.notifications.index': '/control/notifications',
    'owner.reports.index': '/control/reports',
    'owner.activity.index': '/control/activity',
    'owner.monitoring.index': '/control/monitoring',
    'owner.integrations.whatsapp': '/control/integrations/whatsapp',
    'customer.dashboard': '/portal',
    'customer.packages.index': '/portal/packages',
    'customer.documents.index': '/portal/documents',
    'customer.problems.index': '/portal/problems',
    'customer.estimates.index': '/portal/estimates',
};

/* The real route() is global, installed by installRouteMock(); wrap it so the
   menu's own names resolve to the paths above and everything else keeps the
   harness default. */
const ziggy = globalThis.route;
const route = (name, params) => (name in PATHS ? PATHS[name] : ziggy(name, params));
Object.assign(route, ziggy);
globalThis.route = route;
if (typeof window !== 'undefined') window.route = route;

/* ── locale, the same way the app supplies it ──────────────────────── */
const dictionaries = {
    en: JSON.parse(fs.readFileSync(path.join(projectRoot, 'lang/en.json'), 'utf8')),
    zh: JSON.parse(fs.readFileSync(path.join(projectRoot, 'lang/zh.json'), 'utf8')),
};
const i18nModule = await vite.ssrLoadModule('/resources/js/Hooks/useI18n.js');

function setActiveLocale(locale) {
    const available = [{ code: 'en', name: 'English', native: 'English' }];
    i18nModule.setI18nDictionary({ locale, translations: dictionaries[locale], available });
    i18nModule.setI18nOverride({ locale, translations: dictionaries[locale], available });
}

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

async function render(componentPath, auth, company = null) {
    pageAuth.current = auth;
    pageCompany.current = company;
    const module = await vite.ssrLoadModule(componentPath);
    const Layout = module.default;
    const reactRoot = createRoot(container);
    await act(async () => {
        reactRoot.render(createElement(Layout, {}, createElement('div', {}, 'page')));
    });
    await act(async () => { await Promise.resolve(); await Promise.resolve(); });
    const html = container.innerHTML;
    await act(async () => reactRoot.unmount());
    container.innerHTML = '';
    pageAuth.current = null;
    pageCompany.current = null;
    return html;
}

/* ── reading a rendered menu ───────────────────────────────────────────
   Every portal draws groups as .nav-group > .nav-label + .nav-item (the
   customer's header uses the same two class names so one reader covers
   all three). Anything that is not inside a group is reported, because
   an ungrouped item is exactly what the reorganisation was meant to end. */
function readMenu(html) {
    const doc = new JSDOM(`<body>${html}</body>`).window.document;
    const groups = [];
    let loose = 0;

    const nav = doc.querySelector('nav');
    const walk = (node, current) => {
        for (const child of node.children) {
            if (child.classList.contains('nav-group')) {
                const label = child.querySelector('.nav-label')?.textContent?.trim() || '';
                const items = [...child.querySelectorAll('.nav-item, a, button')]
                    .filter(element => element.closest('.nav-group') === child)
                    .map(element => ({
                        text: element.textContent.trim(),
                        href: element.getAttribute('href'),
                    }));
                groups.push({ label, items });
                continue;
            }
            if (child.tagName === 'A' || child.tagName === 'BUTTON') {
                loose += 1;
                continue;
            }
            walk(child, current);
        }
    };
    walk(nav || doc.body, null);

    return { groups, loose };
}

/* ── 0. the five groups, in this order, in every portal ──────────── */
const FIVE = ['TODAY', 'CARGO', 'SHIPMENTS', 'MONEY', 'COMPANY'];
const OWNER_FIVE = ['PLATFORM', 'COMPANIES', 'CARGO', 'RECORDS', 'SETUP'];
const CUSTOMER_THREE = ['MY CARGO', 'PAPERWORK', 'HELP'];

const STAFF = '/resources/js/Layouts/OperationsLayout.jsx';
const OWNER = '/resources/js/Layouts/OwnerLayout.jsx';
const CUSTOMER = '/resources/js/Layouts/CustomerLayout.jsx';

const company = { id: 1, name: 'GoldCoast Cargo Ltd', cargo_detail_stage: 'ghana' };

const staffRoles = {
    company_admin: { id: 1, name: 'Company Admin', role: 'company_admin', company_id: 1 },
    china_warehouse: { id: 2, name: 'China Warehouse', role: 'china_warehouse', company_id: 1 },
    ghana_operations: { id: 3, name: 'Ghana Desk', role: 'ghana_operations', company_id: 1 },
    clearing_agent: { id: 4, name: 'Clearing Agent', role: 'clearing_agent', company_id: 1 },
};

/* What each role could reach BEFORE the reorganisation, read out of the
   menus as they were (git show <the commit before it>: the same three
   layout files). This list is the whole point of the harness: if the new
   menus drop one of these for one role, the change loses a door. */
const BEFORE = {
    company_admin: [
        'dashboard', 'receive.index', 'packages.details', 'packages.index', 'schedules.index',
        'batches.index', 'consolidations.index', 'clearance.index', 'staff.alerts.index',
        'staff.problems.index', 'customers.index', 'team.index', 'notifications.index',
        'usage.index', 'reports.index', 'company.settings.edit', 'staff.guide',
    ],
    china_warehouse: [
        'dashboard', 'receive.index', 'packages.index', 'schedules.index', 'batches.index',
        'consolidations.index', 'clearance.index', 'staff.alerts.index', 'staff.problems.index',
        'staff.guide',
    ],
    ghana_operations: [
        'dashboard', 'packages.details', 'packages.index', 'schedules.index', 'batches.index',
        'consolidations.index', 'clearance.index', 'staff.alerts.index', 'staff.problems.index',
        'staff.guide',
    ],
    clearing_agent: ['clearance.index'],
};

const BEFORE_OWNER = [
    'owner.dashboard', 'owner.companies.index', 'owner.sales-enquiries.index', 'owner.staff.index',
    'owner.shipments.index', 'owner.notifications.index', 'owner.reports.index',
    'owner.activity.index', 'owner.monitoring.index', 'owner.integrations.whatsapp',
];

const BEFORE_CUSTOMER = [
    'customer.dashboard', 'customer.packages.index', 'customer.problems.index',
    'customer.documents.index', 'customer.estimates.index',
];

const routesFile = fs.readFileSync(path.join(projectRoot, 'routes/web.php'), 'utf8');
const routed = name => routesFile.includes(`->name('${name}')`);

console.log('\nThe five groups, and what each role can still reach\n');

setActiveLocale('en');

const staffHtml = {};
for (const [role, auth] of Object.entries(staffRoles)) {
    staffHtml[role] = await render(STAFF, auth, company);
}

/* The group names a role is allowed to be missing: everything else must be
   there, in the right order. A group is missing only because it is empty. */
const expectedGroups = role => (role === 'clearing_agent' ? ['TODAY'] : FIVE);

for (const role of Object.keys(staffRoles)) {
    const { groups, loose } = readMenu(staffHtml[role]);
    const labels = groups.map(group => group.label);
    const wanted = expectedGroups(role);

    assert(`${role} — the groups are exactly ${wanted.join(' → ')}`,
        JSON.stringify(labels) === JSON.stringify(wanted),
        `got ${JSON.stringify(labels)}`);

    const empty = groups.filter(group => group.items.length === 0).map(group => group.label);
    assert(`${role} — no empty group is drawn`, empty.length === 0, `empty: ${empty.join(', ')}`);

    const biggest = groups.reduce((worst, group) => Math.max(worst, group.items.length), 0);
    assert(`${role} — no group is a wall of items (biggest is ${biggest})`, biggest <= 6);

    assert(`${role} — every item sits inside a group`, loose === 0, `${loose} loose item(s)`);
}

for (const [role, before] of Object.entries(BEFORE)) {
    const hrefs = [...new JSDOM(`<body>${staffHtml[role]}</body>`).window.document.querySelectorAll('a')]
        .map(anchor => anchor.getAttribute('href'));
    const missing = before.filter(name => !hrefs.includes(PATHS[name]));

    assert(`${role} — nothing lost: all ${before.length} of yesterday's doors are still on the menu`,
        missing.length === 0, `missing ${missing.join(', ')}`);

    const unrouted = before.filter(name => !routed(name));
    assert(`${role} — every one of those route names still exists in routes/web.php`,
        unrouted.length === 0, `gone from the app: ${unrouted.join(', ')}`);
}

/* ── the owner portal ─────────────────────────────────────────────── */
console.log('\nThe control panel\n');

const ownerHtml = await render(OWNER, { id: 1, name: 'Platform Owner', email: 'owner@techengysolutions.com' });
{
    const { groups, loose } = readMenu(ownerHtml);
    assert('the owner sees the five groups in order',
        JSON.stringify(groups.map(group => group.label)) === JSON.stringify(OWNER_FIVE),
        JSON.stringify(groups.map(group => group.label)));

    const empty = groups.filter(group => group.items.length === 0).map(group => group.label);
    assert('no empty group is drawn', empty.length === 0, empty.join(', '));

    const biggest = groups.reduce((worst, group) => Math.max(worst, group.items.length), 0);
    assert(`no group is a wall of items (biggest is ${biggest})`, biggest <= 6);
    assert('every item sits inside a group', loose === 0, `${loose} loose item(s)`);

    const hrefs = [...new JSDOM(`<body>${ownerHtml}</body>`).window.document.querySelectorAll('a')]
        .map(anchor => anchor.getAttribute('href'));
    const missing = BEFORE_OWNER.filter(name => !hrefs.includes(PATHS[name]));
    assert(`nothing lost: all ${BEFORE_OWNER.length} control-panel pages are still on the menu`,
        missing.length === 0, `missing ${missing.join(', ')}`);
    assert('every control-panel route name still exists in routes/web.php',
        BEFORE_OWNER.every(routed));

    assert('"All notifications" is called "Messages sent" now',
        ownerHtml.includes('Messages sent') && !ownerHtml.includes('All notifications'));
}

/* ── the importer portal ──────────────────────────────────────────── */
console.log('\nThe importer portal\n');

pageAuth.current = null;
const customerHtml = await render(CUSTOMER, null, null);
{
    const { groups } = readMenu(customerHtml);
    assert('the importer sees the three groups in order',
        JSON.stringify(groups.map(group => group.label)) === JSON.stringify(CUSTOMER_THREE),
        JSON.stringify(groups.map(group => group.label)));

    const empty = groups.filter(group => group.items.length === 0).map(group => group.label);
    assert('no empty group is drawn', empty.length === 0, empty.join(', '));

    const biggest = groups.reduce((worst, group) => Math.max(worst, group.items.length), 0);
    assert(`no group is a wall of items (biggest is ${biggest})`, biggest <= 6);

    const hrefs = [...new JSDOM(`<body>${customerHtml}</body>`).window.document.querySelectorAll('a')]
        .map(anchor => anchor.getAttribute('href'));
    const missing = BEFORE_CUSTOMER.filter(name => !hrefs.includes(PATHS[name]));
    assert(`nothing lost: all ${BEFORE_CUSTOMER.length} importer doors are still on the menu`,
        missing.length === 0, `missing ${missing.join(', ')}`);
    assert('every importer route name still exists in routes/web.php',
        BEFORE_CUSTOMER.every(routed));

    assert('"Help & replies" and "Report a problem" are one door now',
        customerHtml.includes('Ask the office')
        && !customerHtml.includes('Help &amp; replies')
        && !customerHtml.includes('Report a problem'));
}

/* ── the rename the reorganisation exists for ─────────────────────── */
console.log('\nThe two names nobody could tell apart\n');

{
    const english = new JSDOM(`<body>${staffHtml.company_admin}</body>`).window.document;
    const labels = [...english.querySelectorAll('.nav-item')].map(item => item.textContent.trim());
    assert('the list of things needing attention is "What needs attention"', labels.includes('What needs attention'));
    assert('the log of what we sent is "Messages sent"', labels.includes('Messages sent'));
    assert('the two are not the same word', !labels.includes('Alerts') && !labels.includes('Notifications'));
    assert('the cargo desk says what it does — "Weigh & measure"', labels.includes('Weigh & measure'));
    assert('and receiving says what it does — "Receive cargo"', labels.includes('Receive cargo'));

    setActiveLocale('zh');
    const chinese = await render(STAFF, staffRoles.company_admin, company);
    const zhDoc = new JSDOM(`<body>${chinese}</body>`).window.document;
    const zhLabels = [...zhDoc.querySelectorAll('.nav-item')].map(item => item.textContent.trim());
    setActiveLocale('en');

    /* They were 通知 and 通知 — the same Chinese word for two opposite ideas,
       which is worse than the English version of the problem. */
    assert('in Chinese the two are different words too',
        zhLabels.includes(dictionaries.zh['staff.nav.alerts'])
        && zhLabels.includes(dictionaries.zh['staff.nav.notifications'])
        && dictionaries.zh['staff.nav.alerts'] !== dictionaries.zh['staff.nav.notifications'],
        zhLabels.join(' | '));
    assert('and the Chinese menu carries the five groups',
        FIVE.every(label => chinese.includes(dictionaries.zh[`staff.nav.group_${label.toLowerCase()}`])),
        chinese.slice(0, 0) || '');
}

/* ── a phone reads the same groups ────────────────────────────────── */
console.log('\nA phone reads the same groups\n');

{
    /* The bottom bar keeps its four taps and the scanner; "More" opens the same
       grouped sidebar. Assert the sidebar a phone opens is the grouped one —
       the flat list of seventeen is what the owner complained about. */
    const sheet = new JSDOM(`<body>${staffHtml.company_admin}</body>`).window.document.querySelector('.sidebar-nav');
    assert('the sheet behind "More" is the grouped menu', sheet !== null
        && sheet.querySelectorAll('.nav-group').length === FIVE.length);
    assert('and it holds every one of yesterday\'s items',
        sheet.querySelectorAll('.nav-item').length === BEFORE.company_admin.length,
        `${sheet.querySelectorAll('.nav-item').length} items`);
}

console.log(`\n${failures === 0 ? 'PASS' : 'FAIL'} — ${checks} checks, ${failures} failed\n`);
process.exit(failures === 0 ? 0 : 1);
