/* The two screens that carry a copy control, with the values a real customer
   would see. Kept deliberately close to preview/render-check.mjs's fixtures so
   the two harnesses tell the same story about the same data — a drifting
   fixture is how a harness starts passing for the wrong reason. */

export const TRACKING_NUMBER = 'YT7939342259138';
export const PACKAGE_ID = 'CGH-260831-001';
export const SECURE_TOKEN = '9f2c1d7e-1a5b-4c8d-9e0f-aa11bb22cc33';
export const COLLECTION_CODE = 'COL-4821';

export const TRACKING_FOUND = {
    query: TRACKING_NUMBER,
    searched: true,
    eta: null,
    package: {
        internal_id: PACKAGE_ID,
        description: 'Electronics & spare parts — 2 cartons',
        shipping_method: 'air',
        current_status: 'in_transit',
        current_shipping_mark: 'GCC(AMA-ACCRA-021)',
        actual_weight: '18.4',
        received_at: '2026-08-18T09:20:00+00:00',
        batch: { id: 118, reference: 'GZ-ACC-118', estimated_arrival_at: '2026-09-08T00:00:00+00:00' },
        warehouse: { name: 'Guangzhou Warehouse' },
        histories: [
            { status: 'in_transit', location: 'Guangzhou Baiyun (CAN)', note: 'Departed China.', date: '2026-08-25T06:40:00+00:00' },
            { status: 'received_verified_china', location: 'Guangzhou warehouse', note: 'Received and verified.', date: '2026-08-18T09:20:00+00:00' },
        ],
        company: {
            id: 3, name: 'GoldCoast Cargo Ltd', support_email: 'support@goldcoastcargo.example',
            support_phone: '+233302004411', brand_color: '#16324F', logo_data: null,
        },
    },
};

export const TRACKING_SIGNED_IN = {
    ...TRACKING_FOUND,
    props: {
        customer_portal: { name: 'Ama Boateng', phone: '+233 24 000 0000', language: 'en', company: null },
    },
};

export const DASHBOARD = {
    customer: { name: 'Ama Boateng', phone: '+233 24 000 0000', email: null },
    companies: [{
        customer_id: 11, company_id: 3, name: 'GoldCoast Cargo', customer_code: 'GC-0042',
        shipping_mark: 'GCC(AMA-ACCRA-021)', location: 'Accra', warehouse_receiver_prefix: 'GCC',
        china_warehouse_contact: '+86 138 0000 0000',
        china_warehouse_address: 'Room 402, Baiyun District\nGuangzhou, Guangdong, China',
        warehouse_address_block: 'Mark: GCC(AMA-ACCRA-021)\nContact: +86 138 0000 0000\nAddress: Room 402, Baiyun District\nGuangzhou, Guangdong, China\n\nGCC(AMA-ACCRA-021)',
        support_phone: '+233 30 200 4411',
    }],
    packages: [
        {
            id: 900, description: 'Electronics', current_status: 'in_transit',
            internal_package_id: PACKAGE_ID, courier_tracking_number: TRACKING_NUMBER,
            secure_token: SECURE_TOKEN,
            shipping_method: 'air', actual_weight: '18.4',
            updated_at: '2026-08-25T06:40:00+00:00',
            company: { name: 'GoldCoast Cargo' },
        },
        {
            id: 901, description: 'Kitchen appliances', current_status: 'package_expected',
            internal_package_id: 'CGH-260901-014', courier_tracking_number: '435322492298732',
            secure_token: 'token-901',
            shipping_method: 'sea', actual_weight: null,
            updated_at: '2026-09-01T06:40:00+00:00',
            company: { name: 'GoldCoast Cargo' },
        },
    ],
    loadingSchedules: [],
    metrics: { active: 1, ready: 1, completed: 0 },
    updates: [],
    charges: [],
    consolidations: [],
    clearances: [{
        id: 41, boe_number: 'BOE-2026-00041', stage: 'ready_for_collection',
        stage_label: 'Ready for collection', stages: [], position: 7,
        reference: 'CONS-00088', shipping_method: 'sea', destination: 'Tema', risk_channel: 'green',
        risk_label: 'Green channel', duty_assessed: 1840.5, duty_paid: 1840.5, currency: 'GHS',
        agent_name: null, agent_phone: null, released_at: '2026-09-20T09:00:00+00:00',
        ready_at: '2026-09-22T09:00:00+00:00',
        collection: {
            code: COLLECTION_CODE, point: 'Tema Port, Gate 3', hours: 'Mon–Sat, 8am–5pm',
            bring: 'The collection code above and a photo ID for the importer named on the consignment.',
        },
        events: [], icums_url: null, icums_label: null,
    }],
    payments: [],
    statement: null,
    paystack: { enabled: false },
    focus: null,
    recent: [],
    unreadCount: 0,
};

export const buildPage = (name) => {
    if (name === 'Customer/Dashboard') return { page: 'Customer/Dashboard', props: DASHBOARD, shared: {} };
    if (name === 'Tracking/Show') return { page: 'Tracking/Show', props: TRACKING_FOUND, shared: {} };
    if (name === 'Tracking/Show signed in') {
        return {
            page: 'Tracking/Show',
            props: TRACKING_FOUND,
            shared: {
                customer_portal: TRACKING_SIGNED_IN.props.customer_portal,
                auth: { user: null, company: null },
            },
        };
    }
    throw new Error(`no fixture named ${name}`);
};
