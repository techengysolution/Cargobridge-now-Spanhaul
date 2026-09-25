/* The real consolidation screen, at phone width, with the real stylesheet.

   The owner photographed this screen as "very messy" on a phone and then set
   the rule: "anything you do henceforth, mobile display, feel and experience
   must be top most priority." So this renders the actual page component —
   and the actual staff layout around it — at 390x720 and measures it.

   Props are the shape ConsolidationController::show() sends, including the
   BILLED case (confirmed, not yet sent) where the action row carries the most
   buttons, because that is where the labels collided. */
import { createRoot } from 'react-dom/client';
import Show from '@/Pages/Consolidations/Show';

/* Ziggy's route() returns a String subclass carrying .current()/.has() for the
   active-link state in the layout — a plain string is not enough, and a plain
   object breaks rendering. This mirrors the real thing closely enough that the
   layout's own navigation logic runs. */
class HarnessRoute extends String {
    current() { return false; }
    has() { return true; }
    valueOf() { return String(this); }
}
globalThis.route = (name, params) => {
    const id = params && typeof params === 'object' && 'id' in params ? params.id : params;
    return new HarnessRoute(id === undefined ? `/stub/${name}` : `/stub/${name}/${id}`);
};

const customer = { id: 5, name: 'Joshua Binka', customer_code: 'C-0005', phone: '233549253380' };
const batch = { reference: 'SH-0007', estimated_arrival_at: '2026-10-12T00:00:00Z' };
const pack = (id, tracking, status, dims) => ({
    id,
    courier_tracking_number: tracking,
    internal_package_id: `CGH-260925-00${id}`,
    shipping_mark: 'GT(JOSHUA-TESHIE-005)',
    description: 'Mixed household goods',
    current_status: status,
    received_quantity: 1,
    expected_quantity: 1,
    length_cm: dims[0], width_cm: dims[1], height_cm: dims[2],
    actual_weight: 12.5,
    shipping_method: 'air',
    batch,
    customer,
});

const PACKAGES = [
    pack(1, '9823019410490', 'received_verified_china', [70, 50, 40]),
    pack(2, '131147069470', 'received_verified_china', [60, 40, 35]),
    pack(3, '79026894671671', 'received_verified_china', [55, 45, 30]),
];

const PROPS = {
    consolidation: {
        id: 2,
        reference: 'CONS-00002',
        status: 'confirmed',
        currency: 'GHS',
        rate_currency: 'GHS',
        rate_per_cbm: 240,
        fx_rate: null,
        total_cbm: 0.6,
        charge_amount: 144,
        amount_paid: 0,
        cbm_overridden: false,
        bill_due_at: '2026-10-02',
        created_at: '2026-09-25T09:00:00Z',
        paid_at: null,
        customer,
        creator: { id: 3, name: 'Worlesy' },
        bill_sender: null,
    },
    packages: PACKAGES,
    computedCbm: 0.6,
    computedCharge: 144,
    settlement: { charge: 144, paid: 0, outstanding: 144, status: 'unpaid', bill_status: 'ready_to_send', due_at: '2026-10-02', sent_at: null, sent_by: null, last_reminder_at: null },
    progress: [
        { key: 'grouped', label: 'Cartons grouped', done: true, current: false, hint: 'The packages are charged as one group.' },
        { key: 'confirmed', label: 'Confirmed for billing', done: true, current: false, hint: 'Locks the customer charge so an issued bill cannot move.' },
        { key: 'sent', label: 'Bill sent', done: false, current: true, hint: 'The importer gets the amount, the due date and the online payment link.' },
        { key: 'paid', label: 'Paid', done: false, current: false, hint: 'Recorded automatically from an online payment, or by hand for cash and mobile money.' },
    ],
    cargo: { total: 3, counts: { received_verified_china: 3 }, stage: 'received_verified_china', all_at_one_stage: true },
    payments: [],
    canManageFinance: true,
    paystack: { enabled: false, company_connected: false, mode: 'test' },
};

/* Two states of the same screen, because they carry different numbers of
   buttons — and the one the owner photographed was the DRAFT, where five
   actions share the row (Consolidations · Print carton labels · Confirm for
   billing · Ungroup). A harness that only showed the confirmed page would have
   passed while that bug was live. */
const DRAFT = {
    ...PROPS,
    consolidation: { ...PROPS.consolidation, status: 'draft', charge_amount: null, bill_due_at: null },
    settlement: { ...PROPS.settlement, status: 'not_priced', bill_status: 'ready_to_send', charge: null, outstanding: null, due_at: null },
    progress: [
        { key: 'grouped', label: 'Cartons grouped', done: true, current: false, hint: 'The packages are charged as one group.' },
        { key: 'confirmed', label: 'Confirmed for billing', done: false, current: true, hint: 'Locks the customer charge so an issued bill cannot move.' },
        { key: 'sent', label: 'Bill sent', done: false, current: false, hint: 'The importer gets the amount, the due date and the online payment link.' },
        { key: 'paid', label: 'Paid', done: false, current: false, hint: 'Recorded automatically from an online payment, or by hand for cash and mobile money.' },
    ],
};

const root = createRoot(document.getElementById('root'));
const scenarios = { draft: DRAFT, confirmed: PROPS };

window.__scenarios = Object.keys(scenarios);
window.__render = (name) => root.render(<Show {...(scenarios[name] || PROPS)} />);

window.__render('confirmed');
