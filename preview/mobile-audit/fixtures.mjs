/* Fixtures for the mobile audit.
 *
 * The audit renders REAL page components in a real browser at phone width, so
 * every screen below needs the props its controller would send. These are built
 * from the controllers' own shapes — ConsolidationController::show(),
 * CustomerPortalController::dashboard(), WarehouseReceiveController::index() —
 * and kept deliberately small: this is a layout audit, not a data test.
 *
 * A page with no fixture here still gets rendered with empty props (most list
 * pages survive it and show their empty state, which is worth auditing too);
 * if it throws, the audit reports it as not covered instead of pretending.
 */

const customer = { id: 5, name: 'Joshua Binka', customer_code: 'C-0005', phone: '233549253380', location: 'Teshie', shipping_mark: 'GT(JOSHUA-TESHIE-005)' };
/* One sea and one air shipment: the list must lead a sea row with volume and an
   air row with weight (the owner, 29 September 2026). */
const airBatch = { id: 8, reference: 'SH-0008', status: 'in_transit', shipping_method: 'air', origin: 'Guangzhou, China', destination: 'Kotoka, Accra', packages_count: 2, cartons_count: 4, packages_sum_actual_weight: 88.5, packages_sum_cbm: 0.42, estimated_arrival_at: '2026-10-04T00:00:00Z', carrier: 'Goldfileds' };
const batch = { id: 7, reference: 'SH-0007', status: 'in_transit', shipping_method: 'sea', origin: 'Shenzhen, China', destination: 'Tema, Ghana', packages_count: 3, cartons_count: 11, packages_sum_actual_weight: 214.4, packages_sum_cbm: 1.86, estimated_arrival_at: '2026-10-12T00:00:00Z', carrier: 'Goldfileds' };
const company = { id: 4, name: 'Goldfileds Translog', slug: 'goldfileds', brand_color: '#16324F', cargo_detail_stage: 'china', billing_style: 'cedis' };

const pack = (id, tracking, status, extra = {}) => ({
    id,
    courier_tracking_number: tracking,
    internal_package_id: `CGH-260925-0${id}`,
    shipping_mark: 'GT(JOSHUA-TESHIE-005)',
    description: 'Mixed household goods, kitchenware and fabrics',
    current_status: status,
    shipping_method: 'air',
    actual_weight: '18.40',
    received_quantity: 1,
    expected_quantity: 1,
    length_cm: 70, width_cm: 50, height_cm: 40,
    warehouse_location: 'A-04',
    customer, batch,
    created_at: '2026-09-25T09:00:00Z',
    received_at: '2026-09-25T10:00:00Z',
    updated_at: '2026-09-25T11:00:00Z',
    secure_token: `tok-${id}`,
    photos: id === 5 ? [{ id: 'p1', url: 'data:image/gif;base64,R0lGODlhAQABAIAAAP///wAAACH5BAEAAAAALAAAAAABAAEAAAICRAEAOw==' }] : [],
    ...extra,
});

const PACKAGES = [
    pack(1, '9823019410490', 'received_verified_china'),
    pack(2, '131147069470', 'package_expected'),
    pack(3, '435322492298732', 'in_transit', { shipping_method: 'sea' }),
    pack(4, '777000111222', 'ready_for_collection'),
    pack(5, '555111222333', 'received_verified_china'),
];

const paginated = (rows) => ({
    data: rows, total: rows.length, from: rows.length ? 1 : 0, to: rows.length, current_page: 1, last_page: 1,
    links: [{ url: null, label: 'Previous', active: false }, { url: '/?page=1', label: '1', active: true }, { url: null, label: 'Next', active: false }],
});

const staffAuth = { user: { id: 1, name: 'Company Admin', email: 'admin@goldfileds.test', role: 'company_admin' }, company };
const ownerAuth = { user: { id: 2, name: 'Owner', email: 'owner@techengysolutions.com', role: 'system_admin' }, company };

/* ── screens that only exist after a tap ────────────────────────────── */

/**
 * Open the receiving desk's AI preview with a payload that includes the lines
 * the reader could not read.
 *
 * The block this reveals is the one that tells the desk which lines carried no
 * number; it only exists after "AI Parse" is pressed and a response comes back,
 * so the static pass never saw it. The endpoint is stubbed rather than called:
 * the audit is about layout, and the shape of the answer is copied from the
 * controller. One of the lines is long and Chinese, which is the case most
 * likely to overflow a phone.
 */
async function openReceiveAiPreview() {
    const payload = {
        rows: [
            { tracking: 'SF1234567890123', mark: 'GT(JOSHUA-TESHIE-005)', suggested_customer: { id: 3, name: 'Naomi Tetteh', code: 'C-0001' }, confidence: 'high', already_exists: false },
            { tracking: '7390123456789012', mark: 'DCL(AMA-ACCRA-021)', suggested_customer: null, confidence: 'medium', already_exists: true, existing_status: 'received_verified_china' },
            { tracking: '8141301097411', mark: null, suggested_customer: null, confidence: 'low', already_exists: false },
        ],
        summary: { total: 3, high_confidence: 1, with_customer: 1, valid_tracking: 3, already_exists: 1, needs_review: 1 },
        unread_lines: [
            '菜鸟 6212345678901234567 张伟 备注：这批货要发到阿克拉的仓库，请务必核对单号后再装箱',
            '参考 998877665544332211 王芳',
            '小王 说他明天把货送过来 大概5箱',
            '顺丰单号看不清 麻烦仓库的同事收到后帮忙核对一下是不是同一个客户的货',
            '圆通 7390123456789013',
            '没有单号 一件纸箱',
        ],
        ai_enabled: true,
        ai_provider: 'gemini',
    };

    window.fetch = async () => ({ ok: true, status: 200, json: async () => payload });

    /* This fixture passes `searched`, so the page opens on the single-package
       tab and the AI bar is not on screen at all. Press the bulk tab first —
       without this the interaction "succeeds" while the preview stays hidden
       and the audit measures the wrong screen (which is exactly what happened
       the first time this was written). */
    const bulkTab = [...document.querySelectorAll('.receive-tabs button')].find(node => /Bulk receive/.test(node.textContent || ''));
    if (bulkTab) bulkTab.click();
    await new Promise(resolve => setTimeout(resolve, 120));

    const area = document.querySelector('textarea');
    if (!area) return;
    const setValue = Object.getOwnPropertyDescriptor(window.HTMLTextAreaElement.prototype, 'value').set;
    setValue.call(area, 'SF1234567890123\tGT(JOSHUA-TESHIE-005)\n菜鸟 6212345678901234567 张伟');
    area.dispatchEvent(new Event('input', { bubbles: true }));

    await new Promise(resolve => setTimeout(resolve, 60));

    const button = [...document.querySelectorAll('button')].find(node => /AI Parse|Parsing/.test(node.textContent || ''));
    if (button) button.click();
}

/**
 * Open the package picker on the Shipments page.
 *
 * It only exists after the row's action menu is used, so without this the
 * sheet the owner asked for would never be on screen while the audit looks.
 * The candidate list is stubbed — the audit is about layout — with the shapes
 * the endpoint returns, including a very long Chinese mark.
 */
async function openBatchPicker() {
    const payload = {
        batch: { id: 1, reference: 'SEA-0042', shipping_method: 'sea', status: 'open_for_assignment' },
        /* The importer's own method first, then the cartons stated otherwise,
           marked — the owner's priority order of 30 September 2026, with the
           shapes the endpoint returns. */
        packages: [
            { id: 101, tracking: 'SF1234567890123', mark: 'GT(JOSHUA-TESHIE-005)', customer: 'Naomi Tetteh', customer_code: 'C-0001', cartons: 4, weight: 38.5, received_at: '2026-09-26T09:00:00Z', declared_method: 'sea', agrees: true },
            { id: 102, tracking: '7390123456789012', mark: 'DCL(AMA-ACCRA-021)', customer: 'Ama Boateng', customer_code: 'C-0042', cartons: 1, weight: null, received_at: '2026-09-26T10:00:00Z', declared_method: 'sea', agrees: true },
            { id: 103, tracking: 'YT893472501CN', mark: '阿克拉仓库转交客户之前请先核对唛头与单号是否一致', customer: 'Kofi Mensah', customer_code: 'C-0007', cartons: 12, weight: 210.25, received_at: '2026-09-25T08:00:00Z', declared_method: 'air', agrees: false },
            { id: 104, tracking: '8141301097411', mark: null, customer: null, customer_code: null, cartons: 1, weight: null, received_at: '2026-09-25T08:00:00Z', declared_method: 'air', agrees: false },
        ],
        total_waiting: 2,
        total_other_method: 2,
    };

    window.fetch = async () => ({ ok: true, status: 200, json: async () => payload });

    const actions = document.querySelector('.row-menu-wrap .icon-btn');
    if (actions) actions.click();
    await new Promise(resolve => setTimeout(resolve, 80));

    const item = [...document.querySelectorAll('.row-menu button')].find(node => /Add packages/.test(node.textContent || ''));
    if (item) item.click();
    await new Promise(resolve => setTimeout(resolve, 200));

    // Tick two rows, so the footer count and the pinned action are both exercised.
    const boxes = [...document.querySelectorAll('.picker-list input[type="checkbox"]')];
    boxes.slice(0, 2).forEach(box => box.click());
}

export const FIXTURES = {
    'Customer/Dashboard.jsx': {
        props: {
            customer, companies: [{ ...company, customer_id: customer.id, warehouse_address_block: 'Guangzhou Warehouse · +86 85131364357' }],
            packages: PACKAGES, loadingSchedules: [], metrics: { packages: 5, in_transit: 1, ready: 1, expected: 1, delivered: 0, outstanding: 144 },
            updates: [{ id: 1, title: 'Carton received in China', body: '9823019410490 was scanned at the Guangzhou warehouse.', created_at: '2026-09-25T10:00:00Z' }],
            charges: [{ id: 2, reference: 'CONS-00002', company: 'Goldfileds Translog', currency: 'GHS', charge: 144, paid: 0, outstanding: 144, status: 'unpaid', bill_status: 'ready_to_send', confirmed_at: '2026-09-25T09:00:00Z', due_at: '2026-10-02', bill_url: '#', breakdown: null, can_pay: false }],
            // A clearance in the audit's dashboard, not an empty list: the
            // customs card is where <ExternalLink> was rendered without an
            // import on 26 September 2026, and an empty `clearances: []` gave
            // the audit nothing to render — which is how a crash on a live
            // importer's dashboard passed every gate. Never empty it again.
            clearances: [{
                id: 4, boe_number: 'BOE-2026-00041', stage: 'ready_for_collection',
                stage_label: 'Ready for collection', stages: [], position: 7,
                reference: 'CONS-00002', shipping_method: 'sea', destination: 'Tema',
                risk_channel: 'green', risk_label: 'Green channel',
                duty_assessed: 1840.5, duty_paid: 1840.5, currency: 'GHS',
                agent_name: null, agent_phone: null, released_at: '2026-09-20T09:00:00Z',
                ready_at: '2026-09-22T09:00:00Z',
                collection: {
                    code: 'COL-4821', point: 'Tema Port, Gate 3', hours: 'Mon–Sat, 8am–5pm',
                    bring: 'The collection code above and a photo ID for the importer named on the consignment.',
                },
                events: [{ stage: 'ready_for_collection', label: 'Ready for collection', note: 'Released by customs.', at: '2026-09-22T09:00:00Z', by: 'the Goldfileds Translog team', recorded_by: null }],
                icums_url: 'https://external.unipassghana.com/cl/dl/declaration/tracking/selectDeclarationTrackingList.do?decorator=popup&MENU_ID=II',
                icums_label: 'Check on ICUMS',
            }],
            payments: [], statement: null, paystack: { enabled: false }, focus: null, recent: [], unreadCount: 2,
            // The consolidated group the importer holds — real shape and real
            // numbers from CONS-00002, so the audit measures the card a live
            // importer actually sees, cartons and all.
            consolidations: [{
                id: 2, reference: 'CONS-00002', company: 'Goldfileds Translog',
                stage: 'received_verified_china', stage_label: 'Received & verified', all_at_one_stage: false, cartons: 3,
                packages: [
                    { id: 1, code: 'CGH-260925-001', tracking: '9823019410490', status: 'received_verified_china' },
                    { id: 2, code: 'CGH-260925-002', tracking: '131147069470', status: 'package_expected' },
                    { id: 3, code: 'CGH-260925-003', tracking: '435322492298732', status: 'in_transit' },
                ],
            }],
        },
    },
    // The importer's whole history — the owner's "Batch 1". Rendered with the
    // shapes ImporterPackageController::index() sends, so the audit measures the
    // real list: search bar, tabs, filters, journey rows and the pre-alert button.
    'Customer/Packages.jsx': {
        props: {
            packages: { ...paginated(PACKAGES), current_page: 1, last_page: 3, total: 57, per_page: 25 },
            filters: { q: '', status: '', company: '', from: '', to: '', view: 'active' },
            facets: {
                active: 54, archive: 3,
                /* The page must carry the importer's own account id — that is what
                   the pre-alert picker posts, and what it was missing. A fixture
                   shaped differently from the server hides exactly that defect. */
                companies: [{ customer_id: customer.id, company_id: company.id, name: company.name, customer_code: customer.customer_code }],
            },
            report: {
                message: '3 expected packages added.',
                accepted: [
                    { number: 'YT893472501CN', state: 'added', reference: 'CGH-260926-001' },
                    { number: '435322492298732', state: 'added', reference: 'CGH-260926-002' },
                    { number: '9823019410490', state: 'already_mine', reference: 'CGH-260925-001' },
                ],
                rejected: [
                    { number: '123456789012', reason: 'Already registered with Goldfileds Translog. Check the number, or contact your shipping company if it is not yours.' },
                ],
            },
        },
    },
    // The importer's paperwork with a date range (item D), the reply thread on a
    // report (item E) and the channel choices (item F) — the three screens the
    // owner asked for on 26 September, at phone width.
    'Customer/Documents.jsx': {
        props: {
            companies: [{ customer_id: customer.id, company_id: company.id, name: company.name, customer_code: customer.customer_code }],
            selected: customer.id,
            statement: {
                customer: { id: customer.id, name: customer.name, customer_code: customer.customer_code },
                currency: 'GHS', currencies: ['GHS'],
                period: { from: '2026-08-01T00:00:00Z', to: '2026-09-26T00:00:00Z', opening: { GHS: 300 } },
                rows: [
                    { kind: 'bill', reference: 'CONS-00002', description: 'Bill CONS-00002', at: '2026-09-10T09:00:00Z', debit: 850, credit: null, balance: 1150, currency: 'GHS', note: null, link: null },
                    { kind: 'payment', reference: 'PSK-7712', description: 'Payment received', at: '2026-09-20T09:00:00Z', debit: null, credit: 300, balance: 850, currency: 'GHS', note: null, link: '#' },
                ],
                totals: { GHS: { billed: 850, paid: 300, refunded: 0, outstanding: 550, opening: 300, closing: 850 } },
                row_count: 2, generated_at: '2026-09-26T09:00:00Z',
            },
            receipts: [{ id: 4, reference: 'PSK-7712', bill: 'CONS-00002', amount: 300, currency: 'GHS', paid_at: '2026-09-20', refunded: 0, receipt_url: '#' }],
            filters: { from: '2026-08-01', to: '2026-09-26', preset: '' },
        },
    },
    'Customer/Problems.jsx': {
        props: {
            companies: [{ customer_id: customer.id, company_id: company.id, name: company.name, customer_code: customer.customer_code }],
            reports: [{
                id: 21, subject: 'Two cartons arrived crushed', status: 'answered',
                created_at: '2026-09-18T09:00:00Z', answered_at: '2026-09-19T09:00:00Z', resolved_at: null, resolution_note: null,
                company: company.name, package: { id: 1, code: 'CGH-260925-001', tracking: '9823019410490' },
                thread: [
                    { id: 'report-21', from: 'customer', author: customer.name, body: 'Two of the four cartons were crushed.', at: '2026-09-18T09:00:00Z' },
                    { id: 'reply-1', from: 'staff', author: 'Office', body: 'We are sending a replacement carton this week.', at: '2026-09-19T09:00:00Z' },
                ],
            }],
            new_report: null,
            notification_preferences: {
                chosen: { package_updates: ['app', 'sms'] }, office_channels: ['sms'],
                groups: [
                    { key: 'package_updates', label: 'Where my packages are', hint: 'Received in China, loaded, shipped, arrived in Ghana, delays.' },
                    { key: 'bills_payments', label: 'Bills and payments', hint: 'A new bill, a reminder, a payment we received, a refund.' },
                    { key: 'loading_schedule', label: 'Loading dates', hint: 'A loading date is published, or one is cancelled.' },
                    { key: 'problem_replies', label: 'Answers to my reports', hint: 'When the office answers a problem you reported.' },
                ],
                channels: [{ key: 'sms', label: 'Text message' }, { key: 'app', label: 'In the app' }],
            },
        },
    },
    // What a carton costs to land (item G), with the company's own published
    // rates — the numbers the live company actually charges in.
    'Customer/Estimates.jsx': {
        props: {
            companies: [{
                customer_id: customer.id, company_id: company.id, name: company.name, customer_code: customer.customer_code,
                rates: { sea_rate_per_cbm_usd: 180, air_rate_per_kg_usd: 6.5, cedis_per_usd: 12.75, bills_in_dollars: false, updated_at: '2026-09-20T09:00:00Z', any_duty_published: true, duty: { import_duty: 20, vat: 15, nhil: 2.5, getfund: 2.5, covid: 1, exam: null } },
                duty_lines: [
                    { key: 'import_duty', label: 'Import duty' }, { key: 'vat', label: 'VAT' },
                    { key: 'nhil', label: 'NHIL' }, { key: 'getfund', label: 'GETFund levy' },
                    { key: 'covid', label: 'COVID-19 levy' }, { key: 'exam', label: 'Examination & handling' },
                ],
                divisors: [{ method: 'air', divisor: 167 }, { method: 'sea', divisor: 1000 }],
                support_phone: '+233 20 000 0001',
            }],
        },
    },
    // The office's side of a problem report: the queue with the answer box.
    'Problems/Index.jsx': {
        auth: staffAuth,
        props: {
            reports: {
                ...paginated([{
                    id: 21, subject: 'Two cartons arrived crushed', status: 'open',
                    created_at: '2026-09-18T09:00:00Z', answered_at: null, resolved_at: null, resolution_note: null,
                    company: company.name, customer: { id: customer.id, name: customer.name, code: customer.customer_code, phone: customer.phone },
                    package: { id: 1, code: 'CGH-260925-001', tracking: '9823019410490' },
                    thread: [{ id: 'report-21', from: 'customer', author: customer.name, body: 'Two of the four cartons were crushed.', at: '2026-09-18T09:00:00Z' }],
                }]),
            },
            filters: { status: 'open' },
            counts: { open: 1, answered: 0, closed: 4 },
        },
    },
    /* The shape DashboardController::__invoke() sends, not the row shape the
       package list uses: here `customer` is a NAME and the ids are renamed.
       Passing the list rows made the page throw and the audit skipped the one
       screen the company administrator lands on. */
    'Dashboard.jsx': { props: {
        metrics: { expected: 12, received_today: 34, awaiting_shipment: 21, needs_attention: 2, arrived_ghana: 18, customs: 6, ready: 9, failed_notifications: 0, queued_notifications: 3 },
        recentPackages: PACKAGES.slice(0, 3).map(row => ({
            id: row.id, internal_id: row.internal_package_id, tracking: row.courier_tracking_number,
            customer: customer.name, description: row.description, method: row.shipping_method,
            status: row.current_status, weight: row.actual_weight, updated_at: '2 hours ago',
        })),
        activeBatches: [{ ...batch, packages_count: 3, cartons_count: 7, origin: 'Guangzhou', destination: 'Tema', shipping_method: 'sea' }],
        etaStats: [{ method: 'sea', source: 'historical', count: 12, avg: 38, median: 36, p90: 47, min: 30, max: 52 }],
        warnings: [],
    } },
    'Packages/Index.jsx': { props: { packages: paginated(PACKAGES), filters: { search: '', status: '', method: '', awaiting_owner: null, from: '', to: '' }, awaitingOwner: 12, customers: [customer], batches: [batch] } },
    /* Cargo details recorded on arrival in Ghana (CargoDetailController::index).
       The fixture here was still the OLD shape of this route — a single
       `package`, some `warehouses`, `canManage` — from before the page became
       the Ghana worklist, so the component threw on `company.name` and the
       audit recorded it as "not measured" (findings.json, 29 September 2026:
       "Cannot read properties of undefined (reading 'name')"). The owner opened
       that exact screen on his phone that day. It now gets what the controller
       really sends, rows and all, so the ten-column table is measured at 390×844
       instead of being waved through. */
    'Packages/Details.jsx': {
        props: {
            company: { id: company.id, name: company.name, cargo_detail_stage: 'both' },
            waiting: 3,
            arrived: 5,
            rows: [
                { id: 11, internal_package_id: 'CGH-260925-011', courier_tracking_number: '9823019410490', shipping_mark: 'GT(JOSHUA-TESHIE-005)', importer: customer.name, customer_code: customer.customer_code, status: 'arrived_ghana', cartons: 2, expected_cartons: 2, actual_weight: null, length_cm: null, width_cm: null, height_cm: null, warehouse_location: null, arrived_days_ago: 3, volume_hint: null, photos: 0, price: { priced: false, amount: null, currency: 'GHS', cbm: 0, weight: null, group: null, rate: null, rate_currency: null, rate_in_cedis: null, group_charge: null, reason: 'no_measure' } },
                { id: 12, internal_package_id: 'CGH-260925-012', courier_tracking_number: '131147069470', shipping_mark: 'GT(JOSHUA-TESHIE-005)', importer: customer.name, customer_code: customer.customer_code, status: 'customs_clearance', cartons: 1, expected_cartons: 1, actual_weight: 18.4, length_cm: 70, width_cm: null, height_cm: 40, warehouse_location: 'A-04', arrived_days_ago: 6, volume_hint: 0, photos: 2, price: { priced: false, amount: null, currency: 'GHS', cbm: 0, weight: 18.4, group: null, rate: null, rate_currency: null, rate_in_cedis: null, group_charge: null, reason: 'no_group' } },
                { id: 13, internal_package_id: 'CGH-260925-013', courier_tracking_number: '435322492298732', shipping_mark: 'GT(NAOMI-ACCRA-001)', importer: 'Naomi Tetteh', customer_code: 'C-0001', status: 'ready_for_collection', cartons: 3, expected_cartons: 3, actual_weight: null, length_cm: 55, width_cm: 35, height_cm: 30, warehouse_location: 'B-11', arrived_days_ago: 11, volume_hint: null, photos: 1, price: { priced: true, amount: 126.0, currency: 'GHS', cbm: 0.42, weight: null, group: 'CONS-260925-04', rate: 300, rate_currency: 'GHS', rate_in_cedis: 300, group_charge: 126.0, reason: null } },
            ],
        },
    },
    'Packages/Show.jsx': { props: {
        /* histories rides on the package: the page reads pkg.histories (line
           337). It sat at the top level until 28 September 2026, so the page
           threw on `.map` of undefined and the audit could never vouch for the
           platform-cost panel it renders. */
        package: { ...PACKAGES[0], attachments: [], customer, warehouse: { id: 1, name: 'Guangzhou Warehouse', code: 'CAN-01' },
            histories: [{ id: 1, source: 'staff', note: 'Received & verified', created_at: '2026-09-25T10:00:00Z', user: { name: 'Ama Boateng' } }] },
        histories: [{ id: 1, source: 'staff', note: 'Received & verified', created_at: '2026-09-25T10:00:00Z', user: { name: 'Ama Boateng' } }],
        charges: [],
        warehouses: [{ id: 1, name: 'Guangzhou Warehouse', code: 'CAN-01', city: 'Guangzhou' }],
        customers: [customer],
        eta: null,
        platformCost: {
            package_id: PACKAGES[0].id, internal_package_id: PACKAGES[0].internal_package_id,
            unit_share: 0.33, unit_rate: 1.0, consolidation_packages: 3,
            sms_messages: 2.33, sms_unit: 0.1, sms_amount: 0.23,
            whatsapp_messages: 0, whatsapp_amount: 0, free_messages: 0.67, total: 0.56,
            rate: { rate: 1.0, list_rate: 1.0, rebate_percent: 0, shipments_this_month: 780, month: 'September 2026', provisional: true, tiers: { 2000: 0.75, 5000: 0.5 } },
        },
    } },
    'Consolidations/Index.jsx': { props: {
        consolidations: paginated([
            /* Three rows, one of each state the list can now show, so the audit
               and the harness see where a group is and what can be pressed. */
            { id: 2, reference: 'CONS-00002', status: 'confirmed', total_cbm: 0.6, currency: 'GHS', charge_amount: 144, amount_paid: 0, settlement_status: 'unpaid', outstanding_amount: 144, bill_status: 'ready_to_send', packages_count: 3, customer, created_at: '2026-09-25T09:00:00Z', creator: { id: 3, name: 'Worlesy' }, shipment_state: 'none', on_shipments: [], unchosen_count: 3 },
            { id: 3, reference: 'CONS-00003', status: 'confirmed', total_cbm: 0.9, currency: 'GHS', charge_amount: 216, amount_paid: 0, settlement_status: 'unpaid', outstanding_amount: 216, bill_status: 'ready_to_send', packages_count: 4, customer, created_at: '2026-09-24T09:00:00Z', creator: { id: 3, name: 'Worlesy' }, shipment_state: 'partly', on_shipments: [{ id: 7, reference: 'SH-0007', shipping_method: 'sea' }], unchosen_count: 2 },
            { id: 4, reference: 'CONS-00004', status: 'confirmed', total_cbm: 0.3, currency: 'GHS', charge_amount: 72, amount_paid: 72, settlement_status: 'paid', outstanding_amount: 0, bill_status: 'paid', packages_count: 2, customer, created_at: '2026-09-23T09:00:00Z', creator: { id: 3, name: 'Worlesy' }, shipment_state: 'all', on_shipments: [{ id: 8, reference: 'SH-0008', shipping_method: 'air' }], unchosen_count: 0 },
        ]),
        filters: {}, unassignedCount: 2, canAssign: true,
    } },
    'Consolidations/Show.jsx': { props: {
        consolidation: { id: 2, reference: 'CONS-00002', status: 'confirmed', currency: 'GHS', rate_currency: 'GHS', rate_per_cbm: 240, fx_rate: null, total_cbm: 0.6, charge_amount: 144, amount_paid: 0, cbm_overridden: false, bill_due_at: '2026-10-02', created_at: '2026-09-25T09:00:00Z', customer, creator: { id: 3, name: 'Worlesy' }, bill_sender: null },
        packages: PACKAGES.slice(0, 3), computedCbm: 0.6, computedCharge: 144,
        settlement: { charge: 144, paid: 0, outstanding: 144, status: 'unpaid', bill_status: 'ready_to_send', due_at: '2026-10-02', sent_at: null, sent_by: null, last_reminder_at: null },
        progress: [
            { key: 'grouped', label: 'Cartons grouped', done: true, current: false, hint: 'The packages are charged as one group.' },
            { key: 'confirmed', label: 'Confirmed for billing', done: true, current: false, hint: 'Locks the customer charge so an issued bill cannot move.' },
            { key: 'sent', label: 'Bill sent', done: false, current: true, hint: 'The importer gets the amount, the due date and the online payment link.' },
            { key: 'paid', label: 'Paid', done: false, current: false, hint: 'Recorded automatically from an online payment, or by hand for cash and mobile money.' },
        ],
        cargo: { total: 3, counts: { received_verified_china: 3 }, stage: 'received_verified_china', all_at_one_stage: true },
        payments: [], canManageFinance: true, paystack: { enabled: false, company_connected: false, mode: 'test' },
        /* The group's journey onto a shipment (29 September 2026), under the
           priority rule of 30 September: the panel shows where the cartons are,
           or every open shipment that can take the whole group — the one whose
           method the importer stated first, and one stated otherwise marked. */
        shipment: {
            batches: [],
            unchosen: 3,
            can_assign: true,
            choices: [
                { id: 7, reference: 'SH-0007', shipping_method: 'sea', status: 'open_for_assignment', origin: 'Shenzhen', destination: 'Tema', can_take_this_group: true, why_not: [], agrees: true, against_method: 0, against_sentence: null, declared_method: 'sea' },
                { id: 8, reference: 'SH-0008', shipping_method: 'sea', status: 'loading', origin: 'Guangzhou', destination: 'Kotoka', can_take_this_group: true, why_not: [], agrees: false, against_method: 1, against_sentence: 'CONS-00002 has 1 carton the importer says travels AIR and this shipment is SEA.', declared_method: 'air' },
            ],
        },
    } },
    /* The AI preview only exists after the button is pressed, so this fixture
       also says how to press it — otherwise the block that tells the desk which
       lines could not be read is never on screen while the audit looks. */
    'Receive/Index.jsx': { interact: openReceiveAiPreview, props: { tracking: '9823019410490', matchedPackage: PACKAGES[0], searched: true, suggestions: [], warehouses: [{ id: 1, name: 'Guangzhou Warehouse', code: 'CAN-01', city: 'Guangzhou' }], awaitingOwner: [], importers: [customer] } },
    'Customers/Index.jsx': { props: { customers: paginated([customer]), filters: {} } },
    'Reports/Index.jsx': { props: { summary: { billed: 48200, collected: 31000, outstanding: 17200, packages: 128 }, currenciesExcluded: [], currency: 'GHS', ageing: [{ bucket: '0-30', amount: 12000 }, { bucket: '31-60', amount: 4000 }], topDebtors: [{ name: 'Joshua Binka', outstanding: 1440 }], monthly: [{ month: 'Sep', billed: 12000, collected: 9000 }] } },
    'Settings/Company.jsx': { props: { company: { ...company, contact_name: 'Kofi', contact_email: 'ops@goldfileds.test', contact_phone: '+233 20 000 0000', support_email: 'help@goldfileds.test', support_phone: '+233 20 000 0001', china_warehouse_address: 'Guangzhou Warehouse, Baiyun', ghana_office_address: 'Accra', china_warehouse_contact: '+86 85131364357', warehouse_receiver_prefix: 'GT', usd_rate_per_cbm: '180.00', ghs_per_usd: '12.7500', logo_data: null }, warehouses: [{ id: 1, name: 'Guangzhou Warehouse', code: 'CAN-01', city: 'Guangzhou', is_active: true }], staff: [], paystack: { enabled: false, company_connected: false, mode: 'test' }, canManageWarehouses: true } },
    /* With the platform cost, because that is the block the owner asked for on
       28 September: every package in a batch costing the same rebated rate. The
       numbers are a real shape — 25% off the unit, three packages, messages on
       top — so the audit measures the layout the product actually draws. */
    'Batches/Index.jsx': { props: {
        batches: paginated([batch, airBatch]),
        filters: {},
        platformCosts: {
            [batch.id]: {
                batch_id: batch.id, reference: batch.reference, packages: 3,
                rate: { rate: 0.75, list_rate: 1.0, rebate_percent: 25, shipments_this_month: 2140, month: 'September 2026', provisional: true, tiers: { 2000: 0.75, 5000: 0.5 } },
                lines: [], unit_amount: 1.5, sms_messages: 9, sms_amount: 0.9,
                whatsapp_amount: 0, free_messages: 0, list_amount: 1.5,
                saved_by_rebate: 0.5, saved_by_shipment: 0.75, total: 2.4, average_per_package: 0.8,
            },
        },
    }, interact: openBatchPicker },
    /* One shipment, opened: two importers on one container, one of them with a
       consolidated group and a loose carton — exactly the arrangement the owner
       described on 29 September 2026. */
    'Batches/Show.jsx': { props: {
        batch: { id: 7, reference: 'SH-0007', status: 'in_transit', shipping_method: 'sea', origin: 'Shenzhen, China', destination: 'Tema, Ghana', estimated_arrival_at: '2026-10-12T00:00:00Z', notes: null, histories: [] },
        leadMeasure: 'cbm',
        canManage: true,
        documents: { manifest: '#', manifest_pdf: '#' },
        addableGroups: [
            { id: 9, reference: 'CONS-00009', customer: 'Naomi Adjei', customer_code: 'C-0001', packages_count: 2, cartons: 4, cbm: 0.44, weight: 61.2, declared_method: 'sea', agrees: true, against_method: 0, against_sentence: null },
            { id: 11, reference: 'CONS-00011', customer: 'Kofi Mensah', customer_code: 'C-0007', packages_count: 3, cartons: 5, cbm: 0.72, weight: 96.4, declared_method: 'air', agrees: false, against_method: 3, against_sentence: 'CONS-00011 has 3 cartons the importer says travel AIR and this shipment is SEA.' },
        ],
        cargo: {
            totals: { packages: 5, cartons: 11, weight: 214.4, cbm: 1.86 },
            importers: [
                {
                    customer: { ...customer, id: 5 },
                    packages_count: 4, cartons: 9, cbm: 1.42, weight: 165.4,
                    groups: [{
                        id: 2, reference: 'CONS-00002', status: 'confirmed', currency: 'GHS', charge_amount: 144,
                        packages_count: 3, cartons: 6, weight: 111.2, cbm: 0.96,
                        packages: PACKAGES.slice(0, 3).map((p, i) => ({ id: p.id, tracking: p.courier_tracking_number, internal_id: p.internal_package_id, mark: p.shipping_mark, description: p.description, cartons: 2, weight: 37.07, cbm: 0.32, status: p.current_status, consolidation_id: 2, customer_id: 5 })),
                    }],
                    singles: [{ id: 99, tracking: '9823019410490', internal_id: 'CGH-260925-099', mark: 'GT(JOSHUA-TESHIE-005)', description: 'One loose carton', cartons: 3, weight: 54.2, cbm: 0.46, status: 'received_verified_china', consolidation_id: null, customer_id: 5 }],
                },
                {
                    customer: { id: 6, name: 'Naomi Adjei', customer_code: 'C-0001', phone: '233201112222', location: 'Accra' },
                    packages_count: 1, cartons: 2, cbm: 0.44, weight: 49.0,
                    groups: [],
                    singles: [{ id: 98, tracking: 'YT893472501CN', internal_id: 'CGH-260925-098', mark: 'GT(NAOMI-ACCRA-001)', description: 'Spare parts', cartons: 2, weight: 49.0, cbm: 0.44, status: 'received_verified_china', consolidation_id: null, customer_id: 6 }],
                },
            ],
            unclaimed: [],
        },
    } },
    'Schedules/Index.jsx': { props: { schedules: paginated([{ id: 3, reference: 'SCH-0003', status: 'published', method: 'sea', cargo_cutoff_at: '2026-10-01T00:00:00Z', estimated_arrival_at: '2026-10-12T00:00:00Z', rate_per_cbm: 240, currency: 'GHS', carrier: 'MSC' }]), filters: {} } },
    /* The customs worklist, with the vocabulary the server sends: the stages
       (config/customs.php), the risk colours, the official ICUMS link and the
       consignments that can still be opened. Without them the page throws and
       the audit silently skipped the screen this page is about. */
    'Clearance/Index.jsx': { props: {
        clearances: paginated([{
            id: 4, boe_number: 'BOE-2026-778812', ucr_number: null, stage: 'duty_assessed',
            risk_channel: 'yellow', duty_assessed: '1840.00', duty_paid: null, currency: 'GHS',
            collection_code: null, collection_point: null, clearing_agent_id: null, clearing_agent_name: 'Tema Clearing Services',
            customer: { id: customer.id, name: customer.name, phone: customer.phone, customer_code: customer.customer_code },
            batch: { id: batch.id, reference: 'SEA-0042', destination: 'Tema', shipping_method: 'sea', status: 'arrived_ghana' },
            events: [{ id: 9, stage: 'duty_assessed', actor_name: 'Ama Boateng', source: 'staff', created_at: '2026-09-25T12:00:00Z' }],
        }]),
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
        openable: [{ customer_id: customer.id, customer_name: customer.name, shipment_batch_id: batch.id, batch_reference: 'SEA-0042', package_count: 3 }],
        isAgent: false,
        agents: [{ id: 11, name: 'Tema Clearing Services', phone: '+233 30 200 0000' }],
    } },
    'Notifications/Index.jsx': { props: {
        notifications: paginated([{
            id: 9, channel: 'sms', event_type: 'package.received', recipient: '+233 54 925 3380',
            rendered_message: '9823019410490 was scanned at the Guangzhou warehouse.',
            delivery_status: 'delivered', created_at: '2026-09-25T10:00:00Z', sent_at: '2026-09-25T10:00:01Z',
            customer: { id: customer.id, name: customer.name },
            package: { id: 1, internal_package_id: 'CGH-260925-001', courier_tracking_number: '9823019410490' },
            loading_schedule: null, consolidation: null,
        }]),
        health: { sent: 42, delivered: 40, failed: 1, queued: 1 },
        isSimulation: true,
    } },
    'Alerts/Index.jsx': { props: { alerts: paginated([{ id: 2, severity: 'high', title: 'Cargo waiting on an owner', body: 'One carton has been at the China warehouse for 6 days without an importer.', created_at: '2026-09-19T10:00:00Z', read_at: null }]), filters: {} } },
    'Team/Index.jsx': { props: { team: [{ id: 1, name: 'Ama Boateng', email: 'ama@goldfileds.test', phone: '+233 20 000 0000', role: 'china_warehouse', is_active: true, created_at: '2026-08-01T00:00:00Z' }, { id: 2, name: 'Company Admin', email: 'admin@goldfileds.test', role: 'company_admin', is_active: true, created_at: '2026-07-01T00:00:00Z' }], staffLimit: 10, ownId: 2 } },
    'Profile/Edit.jsx': { props: { mustVerifyEmail: false, status: null } },
    'Staff/ChinaDashboard.jsx': { props: { metrics: { awaiting: 12, received_today: 34, ready: 8, exceptions: 2 }, batches: [batch], recentPackages: PACKAGES.slice(0, 4), warehouses: [{ id: 1, name: 'Guangzhou Warehouse', code: 'CAN-01' }], awaitingOwner: 5 } },
    'Staff/GhanaDashboard.jsx': { props: { metrics: { arrived: 21, cleared: 14, ready: 8, collected: 40 }, clearances: [], recentPackages: PACKAGES.slice(0, 4), offices: [{ id: 1, name: 'Accra Office' }] } },
    /* The control portal's landing page, with the keys its controller sends.
       The old list (users/messages/revenue/alerts) belongs to no controller, so
       the page threw and the audit never measured the portal the owner reads. */
    'Owner/Dashboard.jsx': { props: {
        metrics: {
            companies: 2, active_companies: 2, staff: 9, customers: 41, packages: 340,
            active_shipments: 3, overdue_accounts: 1, failed_notifications: 2, queued_notifications: 4,
            collected_this_month: 18400, new_enquiries: 1,
        },
        companies: [
            { id: 4, name: 'Goldfileds Translog', status: 'active', users_count: 5, customers_count: 22, packages_count: 210, subscription: { id: 1, company_id: 4, amount: 900, currency: 'GHS', renews_on: '2026-10-01', is_active: true } },
            { id: 6, name: 'JK Cargo', status: 'active', users_count: 4, customers_count: 19, packages_count: 130, subscription: null },
        ],
        recentPackages: PACKAGES.slice(0, 3).map(row => ({
            id: row.id, internal_package_id: row.internal_package_id, courier_tracking_number: row.courier_tracking_number,
            current_status: row.current_status, created_at: row.created_at,
            company: { id: 4, name: 'Goldfileds Translog' }, customer: { id: customer.id, name: customer.name },
        })),
        recentActivity: [{ id: 1, action: 'package.received', description: 'Carton received at the Guangzhou warehouse.', created_at: '2026-09-25T10:00:00Z', user: { id: 3, name: 'Ama Boateng' }, company: { id: 4, name: 'Goldfileds Translog' } }],
        health: [
            { label: 'Database connection', ok: true, warning: false, detail: 'Reachable' },
            { label: 'SMS gateway', ok: true, warning: false, detail: 'Configured' },
            { label: 'WhatsApp Cloud API', ok: false, warning: true, detail: 'Simulating' },
        ],
    } },
    'Owner/Companies/Index.jsx': { props: { companies: paginated([{ id: 4, name: 'Goldfileds Translog', slug: 'goldfileds', plan: 'pilot', status: 'active', staff_limit: 10, activated_at: '2026-08-01T00:00:00Z', paystack_connection_status: null }]), filters: {} } },
    /* The invite screens a brand-new importer meets first — the two pages the
       audit had never rendered, because they had no fixture and were drawn
       with empty props (`company.brand_color` of undefined). */
    'Customer/Auth/Join.jsx': {
        props: {
            expired: false, token: 'inv-9f2c41',
            company: { id: 3, name: 'GoldCoast Cargo', brand_color: '#16324F', logo_data: null },
        },
    },
    'Customer/Auth/JoinVerify.jsx': {
        props: {
            token: 'inv-9f2c41', phone: '+233 24 000 0000', previewCode: null, status: null,
            company: { id: 3, name: 'GoldCoast Cargo', brand_color: '#16324F', logo_data: null },
        },
    },
    /* The public landed-cost calculator: config-driven, so this is exactly the
       shape config('marketing.estimator') gives it. */
    'Sales/CostEstimator.jsx': {
        props: {
            lanes: {
                air: { label: 'Air consolidation', volumetric_divisor: 167, transit_days_min: 5, transit_days_max: 9 },
                sea: { label: 'Sea (LCL container)', volumetric_divisor: 1000, transit_days_min: 32, transit_days_max: 42 },
                note: 'Chargeable weight follows the industry convention (1 m³ = 167 kg by air, 1 m³ = 1000 kg by sea).',
            },
        },
    },
    'Owner/Monitoring.jsx': { props: { checks: [{ key: 'db', label: 'Database', status: 'ok', detail: '2ms' }, { key: 'queue', label: 'Queue', status: 'warn', detail: '3 pending' }, { key: 'sms', label: 'SMS', status: 'ok', detail: 'balance 4210' }], metrics: { notifications_24h: 7, failed: 0, queue_depth: 3, disk: '41%' }, runbook: {} } },
    'Owner/Search.jsx': { props: { query: 'joshua', results: { packages: PACKAGES.slice(0, 2), customers: [customer], companies: [company], users: [] }, searched: true } },
    'Owner/Shipments/Index.jsx': { props: { batches: paginated([batch]), filters: {} } },
    'Owner/Staff/Index.jsx': { props: { staff: paginated([{ id: 1, name: 'Ama Boateng', email: 'ama@goldfileds.test', role: 'china_warehouse', is_active: true, company: { name: 'Goldfileds Translog' } }]), filters: {} } },
    'Owner/Reports/Index.jsx': { props: { summary: { billed: 48200, collected: 31000 }, rows: [{ company: 'Goldfileds Translog', billed: 30000, collected: 20000 }] } },
    'Owner/Activity/Index.jsx': { props: { activities: paginated([{ id: 1, description: 'Confirmed CONS-00002 for billing.', created_at: '2026-09-25T09:00:00Z', user: { name: 'Worlesy' }, company: { name: 'Goldfileds Translog' } }]), filters: {} } },
    'Owner/SalesEnquiries/Index.jsx': { props: { enquiries: paginated([{ id: 1, company_name: 'Sunrise Imports', contact_name: 'Kofi', phone: '233200000000', message: 'We import from Yiwu every month.', created_at: '2026-09-25T08:00:00Z', status: 'new' }]), filters: {} } },
    'Owner/Notifications/Index.jsx': { props: { notifications: paginated([{ id: 3, channel: 'email', subject: 'Daily health summary', status: 'sent', created_at: '2026-09-25T06:00:00Z' }]), filters: {} } },
    'Owner/Companies/Show.jsx': { props: { company: { ...company, plan: 'pilot', status: 'active', staff_limit: 10, activated_at: '2026-08-01T00:00:00Z', users: [], counts: { packages: 210, customers: 42 } }, usage: { sms: 120, email: 40 }, payments: [] } },
    'Owner/Companies/Billing.jsx': { props: { company, usage: { sms: 120, email: 40, whatsapp: 0 }, prices: { sms: 0.05, email: 0.001 }, statement: { totals: { GHS: { billed: 120, paid: 60, outstanding: 60 } }, lines: [] } } },
    'Owner/Companies/Edit.jsx': { props: { company: { ...company, plan: 'pilot', status: 'active', staff_limit: 10, timezone: 'Africa/Accra' } } },
    'Owner/Integrations/WhatsApp.jsx': { props: { connection: { configured: false, simulation: true, phone_number_id: null, waba_id: null, graph_version: 'v21.0' }, readiness: {} } },
};

/* Which signed-in user these props assume. The audit renders each page under
   the role that actually uses it — a warehouse clerk's menu is not the
   owner's, and the mobile navigation is a large part of what is being audited. */
export const AUTH = {
    default: staffAuth,
    'Owner/Dashboard.jsx': ownerAuth,
    'Owner/Companies/Index.jsx': ownerAuth,
    'Owner/Monitoring.jsx': ownerAuth,
    'Owner/Search.jsx': ownerAuth,
    'Owner/Shipments/Index.jsx': ownerAuth,
    'Owner/Staff/Index.jsx': ownerAuth,
    'Owner/Reports/Index.jsx': ownerAuth,
    'Owner/Activity/Index.jsx': ownerAuth,
    'Owner/SalesEnquiries/Index.jsx': ownerAuth,
    'Owner/Notifications/Index.jsx': ownerAuth,
    'Owner/Companies/Show.jsx': ownerAuth,
    'Owner/Companies/Billing.jsx': ownerAuth,
    'Owner/Companies/Edit.jsx': ownerAuth,
    'Owner/Integrations/WhatsApp.jsx': ownerAuth,
};
