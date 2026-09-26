/**
 * The word for the end of a package's journey.
 *
 * The owner was asked which ending this business actually has — do importers
 * collect from you, or do you sometimes deliver? — and answered in one word:
 * "Collect" (26 September 2026). So a package's last state reads **Collected**
 * on every screen an importer, a staff member or the owner himself looks at, and
 * an importer is never told their goods were delivered when what happened is
 * that they came and took them from the collection point.
 *
 * The stored value does NOT change. Every record in the database keeps
 * `delivered` — the archive rules, the dashboard counts and the message log all
 * key on it — and nothing here rewrites the owner's records on the strength of
 * one word. This is the word on the screen, and only that.
 *
 * It is deliberately NOT a change to the `statuses.delivered` entry itself:
 * that same word is used for a message reaching a phone ("delivery status"),
 * where "Delivered" is exactly right. Two sentences, two words — goods are
 * collected, messages are delivered — and they must not be swapped, which is
 * why the ending is applied at the point a PACKAGE is described rather than
 * inside the shared wording.
 */
const PACKAGE_ENDINGS = { delivered: 'statuses.collected' };

/**
 * The dictionary key a package status should be read from, or null to leave the
 * usual wording alone.
 */
export function packageEndingKey(status = '') {
    return PACKAGE_ENDINGS[String(status || '').toLowerCase()] ?? null;
}
