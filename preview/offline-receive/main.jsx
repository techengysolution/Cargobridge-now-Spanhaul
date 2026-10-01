/* ════════════════════════════════════════════════════════════════════
   The offline receiving queue harness.

   The REAL receiving page (Resources/js/Pages/Receive/Index.jsx) on a stub
   page, wired to the real queue module and the real hook — nothing here is a
   copy of the product code. What the browser check beside this file drives:

     · the desk goes offline and captures a carton — the page must keep it,
       not lose it to a failed request;
     · the queue is IndexedDB, so it must survive a reload;
     · when the signal returns the batch is posted to /receive/offline and each
       carton gets its answer: Sent, or a conflict waiting for a decision;
     · a conflict shows the office's facts and two buttons, and "Use mine"
       re-sends with override and a NEW identifier so the earlier decision
       cannot shadow the clerk's.

   The page's own paths are exercised, including the one that must NOT pretend:
   with no signal, a pasted list and a number correction say why they wait.
   ════════════════════════════════════════════════════════════════════ */
import { createRoot } from 'react-dom/client';
import { pageState } from '@inertiajs/react-stub';
import Receive from '@/Pages/Receive/Index';

/* Ziggy's route(): the page and the queue both call it. 'receive.offline'
   resolves to '/receive/offline', which is what the check intercepts. */
class HarnessRoute extends String {
    current() { return false; }
    has() { return true; }
}
globalThis.route = (name, params) => {
    const path = '/' + String(name).replace(/\./g, '/');
    return new HarnessRoute(params === undefined ? path : `${path}/${params}`);
};

const warehouses = [{ id: 1, name: 'Guangzhou Warehouse', code: 'CAN-01', city: 'Guangzhou' }];

const matchedPackage = {
    id: 33,
    internal_package_id: 'CGH-261001-033',
    courier_tracking_number: '9823019410490',
    shipping_mark: 'GT(JOSHUA-TESHIE-005)',
    customer: { id: 5, name: 'Joshua Binka' },
    expected_quantity: 1,
    description: 'Household goods',
    shipping_method: 'sea',
    current_status: 'package_expected',
};

const root = createRoot(document.getElementById('root'));

window.__renderReceive = () => {
    /* The China desk, on a company that records details in China, so the
       weight field the clerk types into is really on screen. */
    pageState.auth = {
        user: { id: 9, name: 'Ama Boateng', email: 'ama@goldfileds.test', role: 'china_warehouse' },
        company: { id: 4, name: 'Goldfileds Translog', cargo_detail_stage: 'china', brand_color: '#16324F' },
    };
    pageState.props = {};

    root.render(
        <Receive
            tracking="9823019410490"
            matchedPackage={matchedPackage}
            group={null}
            searched
            suggestions={[]}
            warehouses={warehouses}
            awaitingOwner={[]}
            importers={[]}
        />
    );
};

window.__HARNESS_READY = true;
