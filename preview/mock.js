/* ════════════════════════════════════════════════════════════════════
   Preview harness — mock Inertia pages for the public flows and staff package list.

   This file is deliberately plain JS with no JSX and no browser-only
   APIs, so BOTH the browser entry (preview/main.jsx) and the Vite dev
   middleware (vite.preview.config.js) can import it and agree on the
   exact same page payloads.

   The mock payloads mirror what the real controllers return:
     App\Http\Controllers\TrackingController@show
     App\Http\Controllers\CustomerPortalController@login / @verify
     App\Http\Controllers\PackageController@index
   ════════════════════════════════════════════════════════════════════ */

const DEMO_ID = 'CGH-260831-001';

const PACKAGE = {
    internal_id: DEMO_ID,
    description: 'Electronics & spare parts — 2 cartons',
    shipping_method: 'air',
    current_status: 'in_transit',
    actual_weight: '18.4',
    received_at: '2026-08-18T09:20:00+00:00',
    batch: {
        id: 118,
        reference: 'GZ-ACC-118',
        estimated_arrival_at: '2026-09-08T00:00:00+00:00',
    },
    histories: [
        {
            status: 'in_transit',
            location: 'Guangzhou Baiyun (CAN)',
            note: 'Departed China. Customs cleared and handed to the air carrier.',
            date: '2026-08-25T06:40:00+00:00',
        },
        {
            status: 'assigned_to_batch',
            location: 'Guangzhou warehouse',
            note: 'Assigned to air batch GZ-ACC-118, loading cutoff 26 August.',
            date: '2026-08-22T11:05:00+00:00',
        },
        {
            status: 'received_verified_china',
            location: 'Guangzhou warehouse',
            note: 'Received and verified. Weight 18.4 kg, 2 cartons, photos attached.',
            date: '2026-08-18T09:20:00+00:00',
        },
        {
            status: 'package_expected',
            location: 'Registered by customer',
            note: 'Expected package registered with courier number SF7781204466.',
            date: '2026-08-16T14:02:00+00:00',
        },
    ],
    company: {
        id: 3,
        name: 'GoldCoast Cargo Ltd',
        support_email: 'support@goldcoastcargo.example',
        support_phone: '+233 30 200 4411',
    },
};

export const SHARED = {
    auth: { user: null, company: null },
    customer_portal: null,
    support_preview: null,
    flash: { success: null, error: null },
    errors: {},
    // Mirrors HandleInertiaRequests::share(). The harness overwrites this from
    // preview/render-check.mjs (setActiveLocale) so it can prove both
    // languages, and preview/main.jsx can offer a live switcher.
    i18n: { locale: 'en', available: [], translations: {} },
};

const COMPONENTS = {
    welcome: 'Welcome',
    companies: 'Sales/Companies',
    pricing: 'Sales/Pricing',
    contact: 'Sales/Contact',
    tracking: 'Tracking/Show',
    login: 'Customer/Auth/Login',
    verify: 'Customer/Auth/Verify',
    privacy: 'Legal/Privacy',
    terms: 'Legal/Terms',
    'staff-packages': 'Packages/Index',
};

export const NAV = [
    { key: 'welcome', label: 'Marketing site' },
    { key: 'companies', label: 'For shipping companies' },
    { key: 'pricing', label: 'Pricing' },
    { key: 'contact', label: 'Request a demo' },
    { key: 'tracking', label: 'Tracking' },
    { key: 'tracking-found', label: 'Tracking · found' },
    { key: 'tracking-branded', label: 'Tracking · branded (slice 7)' },
    { key: 'widget', label: 'Widget · search (slice 8)' },
    { key: 'widget-found', label: 'Widget · found (slice 8)' },
    { key: 'widget-branded', label: 'Widget · branded (slice 8)' },
    { key: 'tracking-missing', label: 'Tracking · not found' },
    { key: 'login', label: 'Customer login' },
    { key: 'pin', label: 'PIN sign-in' },
    { key: 'verify', label: 'Code verify' },
    { key: 'privacy', label: 'Privacy' },
    { key: 'terms', label: 'Terms' },
    { key: 'staff-packages', label: 'Staff packages' },
];

/** Build the Inertia page object for a given URL search string. */
export function buildPage(search = '') {
    const params = new URLSearchParams(search);
    const key = params.get('p') || 'welcome';
    const url = `/?${params.toString()}`;

    const base = { url, version: 'preview', props: { ...SHARED } };

    if (key === 'tracking' || key === 'tracking-found' || key === 'tracking-missing' || key === 'tracking-branded' || key === 'widget' || key === 'widget-found' || key === 'widget-branded') {
        // The controller only searches when `q` is present.
        let query = params.get('q') || '';
        if (!query && (key === 'tracking-found' || key === 'tracking-branded' || key === 'widget-found' || key === 'widget-branded')) query = DEMO_ID;
        if (!query && key === 'tracking-missing') query = 'CGH-0000-NOPE';

        const embed = key.startsWith('widget');
        const searched = Boolean(query);
        const found = searched && query.trim().toUpperCase() === DEMO_ID;
        const company = (key === 'tracking-branded' || key === 'widget-branded')
            ? { ...PACKAGE.company, brand_color: '#1F5C3D', logo_data: 'data:image/png;base64,SLICE7BRANDLOGO', logo_path: null }
            : PACKAGE.company;

        return {
            ...base,
            component: COMPONENTS.tracking,
            props: { ...base.props, query, searched, package: found ? { ...PACKAGE, company } : null, embed },
        };
    }

    if (key === 'companies' || key === 'pricing' || key === 'contact') {
        return {
            ...base,
            component: COMPONENTS[key],
            props: { ...base.props, ...(key === 'contact' ? { submitted: false } : {}) },
        };
    }

    if (key === 'privacy' || key === 'terms') {
        return { ...base, component: COMPONENTS[key], props: { ...base.props } };
    }

    if (key === 'login') {
        return {
            ...base,
            component: COMPONENTS.login,
            props: { ...base.props, status: params.get('status') || null },
        };
    }

    if (key === 'verify' || key === 'pin') {
        const hasPin = key === 'pin';
        return {
            ...base,
            component: COMPONENTS.verify,
            props: {
                ...base.props,
                phone: '+233 24 000 0000',
                status: hasPin ? 'Account found. Enter your personal PIN.' : 'Your secure setup code is ready.',
                previewCode: hasPin ? null : '482916',
                hasPin,
            },
        };
    }

    if (key === 'staff-packages') {
        const packageRow = {
            id: 5,
            internal_package_id: 'CGH-260825-001',
            courier_tracking_number: 'PL-0001-CN',
            shipping_mark: 'AMA-021',
            description: 'Electronics and replacement parts',
            current_status: 'received_verified_china',
            shipping_method: 'air',
            actual_weight: '18.40',
            warehouse_location: 'A-04',
            created_at: '2026-08-24T09:00:00Z',
            received_at: '2026-08-25T09:00:00Z',
            customer: { id: 3, name: 'Ama Boateng', customer_code: 'C-0001' },
            warehouse: { id: 1, name: 'Guangzhou Warehouse', code: 'CAN-01' },
            batch: null,
        };

        return {
            ...base,
            component: COMPONENTS[key],
            props: {
                ...base.props,
                auth: {
                    user: { id: 1, name: 'Company Admin', email: 'admin@goldcoast.example', role: 'company_admin' },
                    company: { id: 3, name: 'GoldCoast Cargo Ltd' },
                },
                packages: {
                    data: [packageRow], total: 1, from: 1, to: 1, current_page: 1, last_page: 1,
                    links: [{ url: null, label: 'Previous', active: false }, { url: '/staff/packages?page=1', label: '1', active: true }, { url: null, label: 'Next', active: false }],
                },
                filters: { search: '', status: '', method: '', awaiting_owner: null, from: '', to: '' },
                awaitingOwner: 0,
                customers: [packageRow.customer],
                batches: [],
            },
        };
    }

    return { ...base, component: COMPONENTS.welcome, props: { ...base.props } };
}

const ROUTE_MAP = {
    'tracking.home': '/?p=tracking',
    'tracking.show': '/?p=tracking',
    'marketing.about': '/?p=welcome',
    'marketing.companies': '/?p=companies',
    'marketing.pricing': '/?p=pricing',
    'marketing.contact': '/?p=contact',
    'marketing.contact.store': '/?p=contact',
    'marketing.privacy': '/?p=privacy',
    'marketing.terms': '/?p=terms',
    'customer.login': '/?p=login',
    'customer.verify': '/?p=verify',
    'customer.request-code': '/?p=verify',
    'customer.confirm-code': '/?p=tracking-found',
    'customer.dashboard': '/?p=tracking-found',
    'customer.logout': '/?p=login',
    /* The importer's own pages, so every link on them resolves to something
       distinct rather than falling back to '/'. */
    'customer.packages.index': '/?p=my-packages',
    'customer.packages.bulk': '/?p=my-packages',
    'customer.problems.index': '/?p=help',
    'customer.problems.store': '/?p=help',
    'customer.problems.reply': '/?p=help',
    'customer.problems.close': '/?p=help',
    'customer.preferences.notifications': '/?p=help',
    'customer.documents.index': '/?p=documents',
    'customer.documents.statement': '/?p=statement',
    'customer.documents.statement.csv': '/?p=statement.csv',
    'customer.documents.receipts': '/?p=receipts',
    'customer.documents.receipts.csv': '/?p=receipts.csv',
    'customer.documents.supplier-card': '/?p=supplier-card',
    'customer.documents.estimate': '/?p=estimate',
    'customer.estimates.index': '/?p=estimate-calculator',
    'customer.dashboard': '/?p=dashboard',
    'customer.packages.store': '/?p=my-packages',
    'customer.packages.update': '/?p=my-packages',
    'customer.notifications.read': '/?p=dashboard',
    'staff.login': '/?p=welcome',
    'owner.login': '/?p=welcome',

    /* Control panel. The checker only needs each name to resolve to a
       distinct, non-empty URL so dead links can be detected. */
    'owner.dashboard': '/control/dashboard',
    'owner.companies.index': '/control/companies',
    'owner.companies.show': '/control/companies/1',
    'owner.companies.edit': '/control/companies/1/edit',
    'owner.companies.update': '/control/companies/1',
    'owner.companies.toggle': '/control/companies/1/toggle',
    'owner.staff.index': '/control/staff',
    'owner.staff.store': '/control/companies/1/staff',
    'owner.staff.toggle': '/control/staff/2/toggle',
    'owner.staff.reset': '/control/staff/2/reset-password',
    'owner.staff.preview': '/control/staff/2/preview',
    'owner.customers.preview': '/control/customers/3/preview',
    'owner.shipments.index': '/control/shipments',
    'owner.reports.index': '/control/reports',
    'owner.sales-enquiries.index': '/control/sales-enquiries',
    'owner.sales-enquiries.update': '/control/sales-enquiries/1',
    'owner.search': '/control/search',
    'owner.activity.index': '/control/activity',
    'owner.billing.show': '/control/companies/1/billing',
    'owner.billing.subscription': '/control/companies/1/billing/subscription',
    'owner.billing.payments.store': '/control/companies/1/billing/payments',
    'owner.billing.payments.toggle': '/control/billing/payments/4/toggle',
    'owner.integrations.whatsapp': '/control/integrations/whatsapp',
    'profile.edit': '/control/profile',

    /* Staff portal, enough for the consolidation pages to render. */
    'dashboard': '/staff/dashboard',
    'receive.index': '/staff/receive',
    'packages.index': '/staff/packages',
    'clearance.index': '/staff/clearance',
    'packages.export': '/staff/packages/export',
    'packages.show': '/staff/packages/1',
    'packages.update': '/staff/packages/1',
    'packages.assign': '/staff/packages/1/assign',
    'packages.bulk': '/staff/packages/bulk',
    'batches.storeFrom': '/staff/shipments/from-selection',
    'schedules.index': '/staff/schedules',
    'batches.index': '/staff/shipments',
    'customers.index': '/staff/customers',
    'team.index': '/staff/team',
    'notifications.index': '/staff/notifications',
    'company.settings.edit': '/staff/company-settings',
    'support.return-owner': '/staff/support/return-owner',
    'staff.problems.index': '/staff/problems',
    'staff.problems.reply': '/staff/problems/1/reply',
    'staff.problems.close': '/staff/problems/1/close',
    'staff.problems.reopen': '/staff/problems/1/reopen',
    'consolidations.index': '/staff/consolidations',
    'consolidations.store': '/staff/consolidations',
    'consolidations.show': '/staff/consolidations/1',
    'consolidations.update': '/staff/consolidations/1',
    'consolidations.recompute': '/staff/consolidations/1/recompute',
    'consolidations.confirm': '/staff/consolidations/1/confirm',
    'consolidations.destroy': '/staff/consolidations/1/delete',
    'consolidations.packages.remove': '/staff/consolidations/1/packages/2/remove',
};

/** Stand in for Ziggy's `route()` helper, which Laravel injects globally. */
export function installRouteMock() {
    // Ziggy's route() returns the Router itself when called with no name —
    // internal layouts rely on `route().current(...)`.
    const routerApi = {
        current: () => false,
        has: name => Object.prototype.hasOwnProperty.call(ROUTE_MAP, name),
        asset: path => `/${path}`,
    };

    const route = (name, params) => {
        if (name === undefined) return routerApi;
        const base = ROUTE_MAP[name] || '/';
        if (!params) return base;
        const query = new URLSearchParams();
        Object.entries(params).forEach(([key, value]) => {
            if (value !== undefined && value !== null && value !== '') query.set(key, value);
        });
        const qs = query.toString();
        return qs ? `${base}${base.includes('?') ? '&' : '?'}${qs}` : base;
    };

    Object.assign(route, routerApi);

    globalThis.route = route;
    if (typeof window !== 'undefined') window.route = route;
}
