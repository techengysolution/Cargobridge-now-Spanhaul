/* ════════════════════════════════════════════════════════════════════
   The measured-price harness.

   Two pages and four states, driven by preview/measured-price/check.mjs:
   Ghana's cargo-details worklist (priced and unpriced rows), the save
   confirmation, the receiving desk's "just verified" block, and a group whose
   rate has not been set.

   The props are the shapes the controllers actually send — every key of the
   price payload is present, because a missing field renders as a silent blank
   and a harness that invents its own shape can never catch that.
   ════════════════════════════════════════════════════════════════════ */
import { createRoot } from 'react-dom/client';
import { pageState } from '@inertiajs/react-stub';
import Details from '@/Pages/Packages/Details';
import Receive from '@/Pages/Receive/Index';

/* Ziggy's route() returns a String subclass carrying .current()/.has(). */
class HarnessRoute extends String {
    current() { return false; }
    has() { return true; }
}
globalThis.route = (name, params) => {
    const id = params && typeof params === 'object' && 'id' in params ? params.id : params;
    return new HarnessRoute(id === undefined ? `/stub/${name}` : `/stub/${name}/${id}`);
};

/** A price payload exactly as App\Support\CartonPrice returns it. */
const price = (overrides = {}) => ({
    priced: false, amount: null, currency: 'GHS', cbm: 0, weight: null,
    group: null, rate: null, rate_currency: null, rate_in_cedis: null,
    group_charge: null, reason: null,
    ...overrides,
});

const priced = (overrides = {}) => price({
    priced: true, currency: 'GHS', rate: 300, rate_currency: 'GHS', rate_in_cedis: 300,
    ...overrides,
});

const company = { id: 4, name: 'Goldfileds Translog', cargo_detail_stage: 'ghana' };

const rows = [
    /* A carton measured in Ghana that can be priced the moment it is saved:
       the worklist row that carries a figure. */
    {
        id: 31, internal_package_id: 'CGH-260930-031', courier_tracking_number: 'JT3128572587680',
        shipping_mark: 'GT(JOSHUA-TESHIE-005)', importer: 'Joshua Binka', customer_code: 'C-0004',
        status: 'arrived_ghana', cartons: 2, expected_cartons: 2, actual_weight: 44.2,
        length_cm: 100, width_cm: 100, height_cm: 42, warehouse_location: 'A-04',
        arrived_days_ago: 2, volume_hint: 0.42, photos: 1,
        price: priced({ cbm: 0.42, weight: 44.2, group: 'CONS-260930-07', group_charge: 126.0, amount: 126.0 }),
    },
    /* Nothing measured yet: the common case, and the sentence has to say so. */
    {
        id: 32, internal_package_id: 'CGH-260930-032', courier_tracking_number: 'SF1234567890123',
        shipping_mark: 'GT(NAOMI-ACCRA-001)', importer: 'Naomi Tetteh', customer_code: 'C-0001',
        status: 'arrived_ghana', cartons: 3, expected_cartons: 3, actual_weight: null,
        length_cm: null, width_cm: null, height_cm: null, warehouse_location: null,
        arrived_days_ago: 4, volume_hint: null, photos: 0,
        price: price({ reason: 'no_measure' }),
    },
];

const matchedPackage = {
    id: 33, internal_package_id: 'CGH-260930-033', courier_tracking_number: '9823019410490',
    shipping_mark: 'GT(JOSHUA-TESHIE-005)', customer: { id: 5, name: 'Joshua Binka' },
    expected_quantity: 1, description: 'Household goods', shipping_method: 'sea',
    current_status: 'received_verified_china', warehouse_location: 'C-02',
};

const states = {
    /* Ghana: the worklist, with a priced carton and one that cannot be priced. */
    'worklist': {
        page: 'Packages/Details.jsx',
        props: { company, rows, waiting: rows.length, arrived: 5 },
        page_props: null,
    },
    /* Ghana: the confirmation after saving, which is where a completed carton's
       price is seen — it leaves the worklist at that moment. */
    'just-measured': {
        page: 'Packages/Details.jsx',
        props: { company, rows: [rows[1]], waiting: 1, arrived: 5 },
        page_props: {
            just_measured: {
                internal_package_id: 'CGH-260930-031',
                price: priced({ cbm: 0.25, weight: 29.8, group: 'CONS-260930-07', amount: 87.5, rate: 350, rate_in_cedis: 350 }),
            },
        },
    },
    /* Ghana: a carton on a group whose rate the office has not set. */
    'no-rate': {
        page: 'Packages/Details.jsx',
        props: {
            company,
            rows: [{ ...rows[0], price: priced({ cbm: 0.42, amount: null, rate: null, rate_in_cedis: null, group_charge: null, priced: false, reason: 'no_rate' }) }],
            waiting: 1,
            arrived: 5,
        },
        page_props: null,
    },
    /* China: the receiving desk, told what the carton it just measured comes to. */
    'just-verified': {
        page: 'Receive/Index.jsx',
        props: {
            tracking: '9823019410490',
            matchedPackage,
            group: null,
            searched: true,
            suggestions: [],
            warehouses: [{ id: 1, name: 'Guangzhou Warehouse', code: 'CAN-01', city: 'Guangzhou' }],
            awaitingOwner: [],
            importers: [],
        },
        page_props: {
            just_verified: {
                internal_package_id: 'CGH-260930-033',
                courier_tracking_number: '9823019410490',
                customer: 'Joshua Binka',
                quantity: 2,
                weight: 61.4,
                location: 'C-02',
                condition: 'good',
                verified_at: '2026-09-30T15:04:00Z',
                verified_by: 'Ama Boateng',
                price: priced({ cbm: 0.68, weight: 61.4, group: 'CONS-260930-09', amount: 204.0 }),
            },
        },
    },
};

const components = { 'Packages/Details.jsx': Details, 'Receive/Index.jsx': Receive };
const root = createRoot(document.getElementById('root'));

window.__renderPrice = (state) => {
    const entry = states[state];
    if (!entry) throw new Error(`no such state: ${state}`);

    /* Flashes ride on the page props (the receiving desk's "just verified", the
       Ghana desk's "details saved"), so the stub is given them for this render
       and the page reads them exactly as it does in the app. */
    pageState.props = entry.page_props;

    /* JSX reads a lowercase tag as an HTML element, so the entry is bound to a
       capitalised name first. */
    const Page = components[entry.page];
    root.render(<Page {...entry.props} />);
    return true;
};

window.__states = Object.keys(states);
