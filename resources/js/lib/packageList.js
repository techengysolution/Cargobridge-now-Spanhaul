/**
 * Finding one carton in the importer's list.
 *
 * Pulled out of the dashboard component so it can be tested directly: the
 * behaviour that matters here is a pure question — given the packages and what
 * the importer typed, which rows should they see? — and answering it inside a
 * React component made it untestable, which is how "there is no way to search"
 * survived as long as it did.
 *
 * No JSX, no framework imports: any test runner can require this file.
 */

/* The states an importer thinks in, not the thirteen we store. A package is at
   the warehouse, on the way, in Ghana, or ready. */
export const PACKAGE_FILTERS = [
    ['all', 'All'],
    ['at_warehouse', 'At warehouse'],
    ['in_transit', 'On the way'],
    ['ghana', 'In Ghana'],
    ['ready', 'Ready to collect'],
];

export const PACKAGE_FILTER_GROUPS = {
    at_warehouse: ['package_expected', 'received_verified_china', 'unidentified_package', 'discrepancy_reported', 'damaged_package'],
    in_transit: ['loaded_for_shipment', 'departed_china', 'in_transit'],
    ghana: ['arrived_ghana', 'customs_clearance'],
    ready: ['ready_for_collection'],
};

/**
 * Does this look like a tracking number an importer could register?
 *
 * Six digits or more, ignoring the spaces, dashes and prefixes people type
 * around a number. Used to offer "Register this number" only when the thing
 * they searched for could actually be one — a half-typed word should not
 * suggest registering it as a package.
 */
export const looksLikeTrackingNumber = value =>
    /\d{6,}/.test(String(value ?? '').replace(/[^0-9]/g, ''));

/**
 * What the importer searches by: anything they have in front of them.
 *
 * The number their supplier gave them, our own reference, the shipping mark on
 * the carton, what the goods are, the shipping company, and the shipment it is
 * travelling on. Case and surrounding spaces do not matter.
 */
const SEARCHABLE = ['courier_tracking_number', 'internal_package_id', 'description', 'shipping_mark'];

export function matchesQuery(pkg, query) {
    const needle = String(query ?? '').trim().toLowerCase();
    if (needle === '') return true;

    const flat = [
        ...SEARCHABLE.map(field => pkg?.[field]),
        pkg?.company?.name,
        pkg?.batch?.reference,
    ];

    return flat.some(value => String(value ?? '').toLowerCase().includes(needle));
}

export function matchesFilter(pkg, statusFilter) {
    const allowed = PACKAGE_FILTER_GROUPS[statusFilter];

    return !allowed || allowed.includes(pkg?.current_status);
}

/** The rows to show, in the order they arrived. */
export function filterPackages(packages, query = '', statusFilter = 'all') {
    return (packages || []).filter(pkg => matchesFilter(pkg, statusFilter) && matchesQuery(pkg, query));
}

/** "12 packages" / "Showing 3 of 12 packages" — what the count line says. */
export function countLabel(shown, total, isFiltered) {
    return isFiltered
        ? `Showing ${shown} of ${total} packages`
        : `${total} packages`;
}
