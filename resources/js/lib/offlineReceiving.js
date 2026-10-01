/* ════════════════════════════════════════════════════════════════════
   The offline receiving queue, on the phone.

   A warehouse phone with no signal still receives cartons: the clerk scans,
   weighs, photographs, and saves. Each capture waits in the browser's own
   database — not in memory, because the page may be closed before the signal
   returns and the queue must survive that. When the network comes back the
   queue posts the batch to route('receive.offline'), gets one answer per
   carton, and shows what happened: sent, or a conflict that waits for the
   clerk's decision. Nothing is merged silently (owner's rule, 29 September).

   Storage: IndexedDB where the browser allows it, localStorage as a fallback
   (private windows, old browsers). Photos are the compressed JPEG data URLs
   the scanner already produces; one too large to keep is dropped with a flag
   rather than silently failed — the numbers still travel.
   ════════════════════════════════════════════════════════════════════ */

const DB_NAME = 'spanhaul-offline';
const DB_VERSION = 1;
const STORE = 'receives';
const FALLBACK_KEY = 'spanhaul.offline.queue';

/* A sent row stays on screen for ten minutes so the clerk can see it go, then
   clears itself: the queue is a worklist, not a second ledger. */
const DONE_KEEP_MS = 10 * 60 * 1000;
const MAX_PHOTO_CHARS = 4_000_000; // ≈ 3 MB of JPEG

let dbPromise = null;
let syncing = false;
const listeners = new Set();

export function subscribe(listener) {
    listeners.add(listener);
    return () => listeners.delete(listener);
}

function notify() {
    for (const listener of listeners) {
        try { listener(); } catch { /* a listener's problem is not the queue's */ }
    }
}

export function newClientId() {
    if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') return crypto.randomUUID();
    return `off-${Date.now().toString(36)}-${Math.random().toString(36).slice(2, 10)}`;
}

function openDb() {
    if (dbPromise) return dbPromise;

    dbPromise = new Promise((resolve, reject) => {
        if (typeof indexedDB === 'undefined') {
            reject(new Error('no-indexeddb'));
            return;
        }
        const request = indexedDB.open(DB_NAME, DB_VERSION);
        request.onupgradeneeded = () => {
            const db = request.result;
            if (!db.objectStoreNames.contains(STORE)) {
                db.createObjectStore(STORE, { keyPath: 'client_id' });
            }
        };
        request.onsuccess = () => resolve(request.result);
        request.onerror = () => reject(request.error || new Error('indexeddb-error'));
    });

    return dbPromise;
}

/* ── storage, one face over the two backends ─────────────────────────── */

function lsRead() {
    try {
        const raw = JSON.parse(localStorage.getItem(FALLBACK_KEY) || '[]');
        return Array.isArray(raw) ? raw : [];
    } catch {
        return [];
    }
}

function lsWrite(items) {
    try { localStorage.setItem(FALLBACK_KEY, JSON.stringify(items)); } catch { /* full or refused */ }
}

async function readAll() {
    try {
        const db = await openDb();
        return await new Promise((resolve, reject) => {
            const request = db.transaction(STORE, 'readonly').objectStore(STORE).getAll();
            request.onsuccess = () => resolve(request.result || []);
            request.onerror = () => reject(request.error);
        });
    } catch {
        return lsRead();
    }
}

async function aPut(record) {
    try {
        const db = await openDb();
        await new Promise((resolve, reject) => {
            const request = db.transaction(STORE, 'readwrite').objectStore(STORE).put(record);
            request.onsuccess = () => resolve();
            request.onerror = () => reject(request.error);
        });
        return;
    } catch {
        const items = lsRead().filter(item => item.client_id !== record.client_id);
        items.push(record);
        lsWrite(items);
    }
}

async function aDelete(clientId) {
    try {
        const db = await openDb();
        await new Promise((resolve, reject) => {
            const request = db.transaction(STORE, 'readwrite').objectStore(STORE).delete(clientId);
            request.onsuccess = () => resolve();
            request.onerror = () => reject(request.error);
        });
        return;
    } catch {
        lsWrite(lsRead().filter(item => item.client_id !== clientId));
    }
}

/* ── shaping a capture ───────────────────────────────────────────────── */

/* Empty strings are the form's way of saying "nothing here"; the server would
   refuse several of them, so they are dropped before the payload is stored. */
function slimPayload(payload = {}) {
    const slim = {};
    for (const [key, value] of Object.entries(payload)) {
        if (value === '' || value === null || value === undefined) continue;
        slim[key] = value;
    }
    return slim;
}

export async function queueCapture({ kind, packageId = null, payload = {}, capturedAt = null, mark = null }) {
    const slim = slimPayload(payload);
    let photoDropped = false;

    if (typeof slim.label_photo === 'string' && slim.label_photo.length > MAX_PHOTO_CHARS) {
        delete slim.label_photo;
        delete slim.label_scan_method;
        photoDropped = true;
    }

    const record = {
        client_id: newClientId(),
        kind,
        package_id: packageId ?? null,
        payload: slim,
        captured_at: capturedAt || new Date().toISOString(),
        created_at: Date.now(),
        mark: mark || slim.shipping_mark || slim.courier_tracking_number || '',
        override: false,
        state: 'waiting',
        reason: null,
        package: null,
        price: null,
        same_as_file: false,
        photo_dropped: photoDropped,
        tries: 0,
        last_try: null,
        done_at: null,
    };

    await aPut(record);
    notify();

    return record;
}

/* ── reading the queue ───────────────────────────────────────────────── */

export async function listCaptures() {
    const all = await readAll();
    const now = Date.now();
    const live = [];

    for (const record of all) {
        if (record.state === 'done' && record.done_at && now - record.done_at > DONE_KEEP_MS) {
            // Self-clearing: a sent carton that has been on screen long enough.
            aDelete(record.client_id);
            continue;
        }
        live.push(record);
    }

    /* The clerk's eye goes where the work is: a waiting conflict first, then
       anything about to go, then what already went. */
    const rank = { conflict: 0, waiting: 1, syncing: 2, done: 3 };

    return live.sort((a, b) => (rank[a.state] - rank[b.state]) || (a.created_at - b.created_at));
}

export function counts(items = []) {
    return {
        waiting: items.filter(item => item.state === 'waiting').length,
        conflicts: items.filter(item => item.state === 'conflict').length,
        done: items.filter(item => item.state === 'done').length,
        total: items.length,
    };
}

/* ── sending ─────────────────────────────────────────────────────────── */

function csrfToken() {
    return document.querySelector('meta[name="csrf-token"]')?.content || '';
}

function wire(record) {
    return {
        client_id: record.client_id,
        kind: record.kind,
        package_id: record.package_id,
        payload: record.payload,
        captured_at: record.captured_at,
        override: Boolean(record.override),
    };
}

function absorb(record, result) {
    record.tries = (record.tries || 0) + 1;
    record.verdict = result.result;
    record.last_try = Date.now();
    record.reason = result.reason || null;
    record.package = result.package || record.package || null;
    record.price = result.price || null;
    record.same_as_file = Boolean(result.same_as_file);

    if (result.result === 'applied') {
        record.state = 'done';
        record.done_at = Date.now();
        record.reason = null;
    } else {
        /* conflict, unknown and invalid all wait for a person: the queue never
           decides on its own what a mismatch means. */
        record.state = 'conflict';
    }

    return record;
}

/**
 * Send everything that is waiting. Never marks a capture sent that the server
 * did not answer for; a network failure leaves the batch exactly as it was so
 * the next attempt is safe.
 */
export async function syncCaptures() {
    if (syncing) return { skipped: true };
    if (typeof navigator !== 'undefined' && navigator.onLine === false) return { offline: true, sent: 0, conflicts: 0 };

    const items = (await readAll()).filter(item => item.state === 'waiting');
    if (items.length === 0) return { sent: 0, conflicts: 0, unknown: 0, invalid: 0 };

    syncing = true;
    notify();

    let sent = 0;
    let conflicts = 0;
    let unknown = 0;
    let invalid = 0;

    try {
        for (let index = 0; index < items.length; index += 20) {
            const batch = items.slice(index, index + 20);

            const response = await fetch(route('receive.offline'), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken(),
                },
                body: JSON.stringify({ captures: batch.map(wire) }),
            });

            if (!response.ok) throw new Error(`HTTP ${response.status}`);

            const data = await response.json();
            const byId = new Map(batch.map(item => [item.client_id, item]));

            for (const result of data.results || []) {
                const record = byId.get(result.client_id);
                if (!record) continue;

                await aPut(absorb(record, result));

                if (result.result === 'applied') sent += 1;
                else if (result.result === 'conflict') conflicts += 1;
                else if (result.result === 'unknown') unknown += 1;
                else invalid += 1;
            }
        }

        return { sent, conflicts, unknown, invalid };
    } catch (error) {
        /* The signal went away again, or the session has expired. Nothing is
           lost and nothing is marked: the batch stays waiting. */
        for (const record of items) {
            record.tries = (record.tries || 0) + 1;
            record.last_try = Date.now();
            await aPut(record);
        }

        return { failed: true, reason: error?.message || 'network' };
    } finally {
        syncing = false;
        notify();
    }
}

/* ── a clerk's decision about a conflict ─────────────────────────────── */

export async function resolveCapture(clientId, action) {
    const items = await readAll();
    const record = items.find(item => item.client_id === clientId);
    if (!record) return null;

    if (action === 'remove') {
        await aDelete(clientId);
        notify();
        return null;
    }

    if (action === 'keep_file') {
        /* The record on file stands; the capture is closed without touching it. */
        record.state = 'done';
        record.done_at = Date.now();
        record.reason = null;
        record.mark = record.mark || '';
        record.kept_file = true;
        await aPut(record);
        notify();
        return record;
    }

    if (action === 'use_mine' || action === 'retry') {
        /* A new identifier, deliberately: the server remembers decisions, and
           the earlier conflict must not shadow the clerk's decision now. The
           old key is deleted because this record's key IS the identifier — a
           re-keyed copy left behind would show the conflict row for ever
           (caught by preview/offline-receive, in a real browser). */
        const previousId = record.client_id;
        record.client_id = newClientId();
        record.override = action === 'use_mine' ? true : record.override;
        record.state = 'waiting';
        record.reason = null;
        record.verdict = null;
        record.kept_file = false;
        await aPut(record);
        if (previousId !== record.client_id) await aDelete(previousId);
        notify();
        return record;
    }

    return record;
}

/** How many are waiting, for callers that only need the number. */
export async function waitingCount() {
    return (await listCaptures()).filter(item => item.state === 'waiting').length;
}

/** Remove one capture outright (used when the phone's data is wrong). */
export async function forgetCapture(clientId) {
    await aDelete(clientId);
    notify();
}
