/**
 * What is worth remembering as a recent search on the tracking page.
 *
 * The owner, 26 September 2026, looking at the tracking page on his phone:
 * *"even that tracking numbers are just displaying string of text"* — the
 * "Recent:" row was full of UUIDs like `8300a5dd-ffb8-49e9-b7c5-ac75fdb4f4cf`.
 *
 * Those were not tracking numbers at all: they are a package's **secure token**,
 * the private key that a row's arrow in the importer portal puts in the address
 * (`/track/<token>`). The tracking page treated whatever it was opened with as a
 * thing the reader had typed, and remembered it — so one tap on a package left
 * a UUID chip under the search box for ever.
 *
 * Two rules, and they are deliberately different rules:
 *
 *   1. **A token is never remembered.** It is not something a person can retype
 *      or read to somebody over the phone, and it is the package's private key —
 *      keeping it on the page, in a chip, is both useless and worse than useless.
 *   2. **A number someone could have typed is remembered**, whatever shape the
 *      company's numbers take: `YT7939342259138`, `9823019410490`,
 *      `CGH-260831-001`, a shipping mark like `DCL(AMA-ACCRA-021)`.
 *
 * Devices that already have token chips stored get them cleaned out on the next
 * visit (see `cleanRecentTracks` usage in Tracking/Show.jsx), so the owner's own
 * phone is fixed without him clearing anything.
 */

/** A UUID — the shape of every package's secure token (with or without dashes). */
const TOKEN_SHAPES = [
    /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i,
    /^(?=[0-9a-f]*[a-f])[0-9a-f]{32}$/i,   // the same token, no dashes (must contain a letter: a 32-digit number is a real number)
];

export function isTrackingToken(value) {
    const raw = String(value ?? '').trim();
    return TOKEN_SHAPES.some(shape => shape.test(raw));
}

/**
 * A recent-search list with everything that is not a rememberable search
 * removed: tokens, blanks, too-short fragments, duplicates. Order is kept, and
 * the list is capped at five — the same five the page shows.
 */
export function cleanRecentTracks(list, limit = 5) {
    if (!Array.isArray(list)) return [];

    const seen = new Set();
    const cleaned = [];

    for (const entry of list) {
        const value = String(entry ?? '').trim();

        if (value.length < 4 || isTrackingToken(value) || seen.has(value)) continue;

        seen.add(value);
        cleaned.push(value);
        if (cleaned.length === limit) break;
    }

    return cleaned;
}

/** The list after a search, with the searched value first — if it is rememberable. */
export function rememberTrackQuery(list, value, limit = 5) {
    const cleaned = cleanRecentTracks(list, limit);
    const query = String(value ?? '').trim();

    if (query.length < 4 || isTrackingToken(query)) return cleaned;

    return cleanRecentTracks([query, ...cleaned], limit);
}
