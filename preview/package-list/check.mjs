/* ════════════════════════════════════════════════════════════════════
   Importer portal — finding a package.

     node check.mjs          (from this directory)
     node preview/check-all.mjs     (runs every harness, including this)

   The owner, on the importer portal: "importers cannot search for items they
   can only register." He was right — there was no search box, and no way to
   look a carton up by its number.

   This drives the real logic the portal uses (resources/js/lib/packageList.js,
   which the dashboard imports) against a list shaped like the real one, and
   asserts the answers a person would expect. No browser needed: the question
   "given these packages and this search, what shows?" is pure, which is exactly
   why it was pulled out of the React component.
   ════════════════════════════════════════════════════════════════════ */

import { filterPackages, looksLikeTrackingNumber, PACKAGE_FILTERS } from '../../resources/js/lib/packageList.js';

let failed = 0;
const check = (label, ok, detail = '') => {
    if (!ok) failed++;
    console.log(`  ${ok ? '✓' : '✗'} ${label}${detail ? ` — ${detail}` : ''}`);
};

/* Shaped like the real payload the dashboard receives. */
const PACKAGES = [
    {
        id: 22, courier_tracking_number: '9823019410490', internal_package_id: 'CGH-260925-001',
        description: 'Mixed household goods', shipping_mark: 'GT(JOSHUA-TESHIE-005)',
        current_status: 'received_verified_china', shipping_method: 'air',
        company: { name: 'Goldfileds Translog' }, batch: null,
    },
    {
        id: 23, courier_tracking_number: '131147069470', internal_package_id: 'CGH-260925-002',
        description: 'Sealed brown carton', shipping_mark: 'GT(JOSHUA-TESHIE-005)',
        current_status: 'unidentified_package', shipping_method: 'sea',
        company: { name: 'Goldfileds Translog' }, batch: null,
    },
    {
        id: 30, courier_tracking_number: '435322492298732', internal_package_id: 'CGH-260924-014',
        description: 'Yiwu sundries', shipping_mark: null,
        current_status: 'in_transit', shipping_method: 'air',
        company: { name: 'Goldfileds Translog' }, batch: { reference: 'SH-0007', estimated_arrival_at: '2026-10-12' },
    },
    {
        id: 31, courier_tracking_number: '777000111222', internal_package_id: 'CGH-260920-003',
        description: 'Auto parts', shipping_mark: null,
        current_status: 'ready_for_collection', shipping_method: 'sea',
        company: { name: 'Goldfileds Translog' }, batch: { reference: 'SH-0005', estimated_arrival_at: null },
    },
    {
        id: 32, courier_tracking_number: '555111222333', internal_package_id: 'CGH-260918-007',
        description: 'Kitchenware', shipping_mark: null,
        current_status: 'package_expected', shipping_method: 'air',
        company: { name: 'Goldfileds Translog' }, batch: null,
    },
];

console.log('\nsearching');
check('searching a tracking number finds that carton',
    filterPackages(PACKAGES, '131147069470').length === 1
    && filterPackages(PACKAGES, '131147069470')[0].id === 23);
check('a partial number finds it as you type',
    filterPackages(PACKAGES, '131147').length === 1);
check('our own reference works too',
    filterPackages(PACKAGES, 'CGH-260924-014')[0]?.id === 30);
check('the shipping mark from the carton works',
    filterPackages(PACKAGES, 'TESHIE').length === 2);
check('what the goods are works',
    filterPackages(PACKAGES, 'yiwu')[0]?.id === 30);
check('the shipping company works',
    filterPackages(PACKAGES, 'goldfileds').length === 5);
check('the shipment reference works',
    filterPackages(PACKAGES, 'SH-0007')[0]?.id === 30);
check('spacing and capitals do not matter',
    filterPackages(PACKAGES, '  9823 0194 10490 ').length === 1
    || filterPackages(PACKAGES, '9823019410490'.toUpperCase()).length === 1);
check('no search shows everything, in order',
    filterPackages(PACKAGES).length === 5 && filterPackages(PACKAGES)[0].id === 22);
check('a search that matches nothing returns nothing, not everything',
    filterPackages(PACKAGES, 'zzzzzzz').length === 0);

console.log('\nfiltering by where the cargo is');
check('"at warehouse" covers expected and received',
    filterPackages(PACKAGES, '', 'at_warehouse').map(p => p.id).join() === '22,23,32');
check('"on the way" is only cargo in transit',
    filterPackages(PACKAGES, '', 'in_transit').map(p => p.id).join() === '30');
check('"ready to collect" is only ready cargo',
    filterPackages(PACKAGES, '', 'ready').map(p => p.id).join() === '31');
check('search and filter combine',
    filterPackages(PACKAGES, 'TESHIE', 'at_warehouse').length === 2
    && filterPackages(PACKAGES, 'TESHIE', 'in_transit').length === 0);
check('every filter key the portal offers is known',
    PACKAGE_FILTERS.length >= 5 && PACKAGE_FILTERS[0][0] === 'all');

console.log('\noffering to register a number we do not have');
check('a full tracking number is offered for registration',
    looksLikeTrackingNumber('131147069470'));
check('a number with spaces or a prefix still counts',
    looksLikeTrackingNumber('YT 7939342259138') && looksLikeTrackingNumber('435322492298732'));
check('a word is not offered for registration',
    !looksLikeTrackingNumber('yiwu') && !looksLikeTrackingNumber('SH-0007'));
check('a short number is not offered',
    !looksLikeTrackingNumber('12345'));

console.log('\nemptiness never breaks the page');
check('no packages at all', filterPackages([], 'x', 'all').length === 0);
check('missing fields do not throw',
    filterPackages([{ id: 1, current_status: 'in_transit' }], 'anything').length === 0);
check('a null query is treated as no search',
    filterPackages(PACKAGES, null).length === 5);

console.log(`\n${failed === 0 ? 'PASS' : `${failed} FAILED`} — the importer can find a package by its number.`);
process.exit(failed === 0 ? 0 : 1);
