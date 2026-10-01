/* The receiving desk's view of the offline queue.

   Owns three things and nothing else: the list of captures on this phone, the
   network's state, and the act of sending. The panel and the page read from
   here so the queue is one thing on screen, not two that disagree. */

import { useCallback, useEffect, useRef, useState } from 'react';
import { tu } from '@/Hooks/useI18n';
import {
    counts as countStates,
    listCaptures,
    queueCapture,
    resolveCapture,
    subscribe,
    syncCaptures,
} from '@/lib/offlineReceiving';

export default function useReceivingQueue() {
    const [items, setItems] = useState([]);
    const [online, setOnline] = useState(() => (typeof navigator === 'undefined' ? true : navigator.onLine !== false));
    const [syncing, setSyncing] = useState(false);
    const [note, setNote] = useState(null);
    const running = useRef(false);

    const refresh = useCallback(async () => {
        setItems(await listCaptures());
    }, []);

    const send = useCallback(async (quiet = false) => {
        if (running.current) return;

        if (typeof navigator !== 'undefined' && navigator.onLine === false) {
            setOnline(false);
            return;
        }

        running.current = true;
        setSyncing(true);

        try {
            const outcome = await syncCaptures();

            if (outcome?.failed) {
                setNote(tu('The signal went away again. Nothing was lost — the queue tried again.'));
            } else if (!quiet && outcome?.sent) {
                setNote(tu('Sent to the office.'));
            }

            if (outcome?.conflicts) {
                setNote(tu(':count cartons need your decision before they can be sent.', { count: outcome.conflicts }));
            } else if (outcome?.unknown || outcome?.invalid) {
                setNote(tu(':count captures need you to look at them.', { count: (outcome.unknown || 0) + (outcome.invalid || 0) }));
            }
        } finally {
            running.current = false;
            setSyncing(false);
            await refresh();
        }
    }, [refresh]);

    useEffect(() => {
        refresh();

        const unsubscribe = subscribe(refresh);
        const goOnline = () => { setOnline(true); send(true); };
        const goOffline = () => setOnline(false);

        window.addEventListener('online', goOnline);
        window.addEventListener('offline', goOffline);

        /* A queue that fills while the page is open should not wait for a reload
           to notice that the signal came back. */
        const timer = setInterval(() => {
            if (typeof navigator === 'undefined' || navigator.onLine !== false) send(true);
        }, 20000);

        if (typeof navigator === 'undefined' || navigator.onLine !== false) send(true);

        return () => {
            unsubscribe();
            window.removeEventListener('online', goOnline);
            window.removeEventListener('offline', goOffline);
            clearInterval(timer);
        };
    }, [refresh, send]);

    const capture = useCallback(async (kind, { packageId = null, payload = {}, mark = null } = {}) => {
        const record = await queueCapture({ kind, packageId, payload, mark });

        setNote(record.photo_dropped
            ? tu('Saved on this phone. The photo was too large to keep — the numbers will be sent when the signal returns.')
            : tu('Saved on this phone. It will be sent when the signal returns.'));

        await refresh();

        return record;
    }, [refresh]);

    const resolve = useCallback(async (clientId, action) => {
        await resolveCapture(clientId, action);
        await refresh();
        if (action === 'use_mine') await send(true);
    }, [refresh, send]);

    return {
        items,
        counts: countStates(items),
        online,
        syncing,
        note,
        clearNote: () => setNote(null),
        capture,
        send,
        resolve,
        refresh,
    };
}
