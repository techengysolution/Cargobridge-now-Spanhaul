/* The queue the warehouse clerk can see.

   Four states, and the clerk is told which one each carton is in: waiting for
   a signal, being sent, sent, or waiting for a decision. A conflict never
   resolves itself — the row shows what the office already has on file and two
   buttons, and the history keeps whichever record the clerk chose. */

import { AlertTriangle, Check, CloudOff, CloudUpload, Send, Trash2 } from 'lucide-react';
import { tu } from '@/Hooks/useI18n';

function whenLabel(iso, fallback = '') {
    if (!iso) return fallback;
    const date = new Date(iso);
    if (Number.isNaN(date.getTime())) return fallback;

    const today = new Date();
    const sameDay = date.toDateString() === today.toDateString();
    const time = date.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });

    return sameDay ? time : `${date.toLocaleDateString([], { day: 'numeric', month: 'short' })} ${time}`;
}

function title(item) {
    return item.package?.internal_package_id
        || item.payload?.courier_tracking_number
        || item.mark
        || tu('Unregistered carton');
}

function captured(item) {
    const parts = [];

    if (item.payload?.actual_weight) parts.push(tu('Weight :weight kg', { weight: item.payload.actual_weight }));
    if (item.payload?.received_quantity) parts.push(tu(':count cartons', { count: item.payload.received_quantity }));
    if (item.reason) parts.push(item.reason);

    return parts;
}

function stateLabel(item) {
    if (item.state === 'waiting') return tu('Waiting for the signal');
    if (item.state === 'syncing') return tu('Sending…');
    if (item.state === 'done') return item.kept_file ? tu('Kept the record on file') : tu('Sent');
    return tu('Needs your decision');
}

function Row({ item, online, onResolve, busy }) {
    const [primary, ...rest] = captured(item);

    return (
        <li className="offline-queue-row" data-offline-row data-offline-state={item.state} data-offline-verdict={item.verdict || ''}>
            <div className="offline-queue-row-main">
                <div className="offline-queue-row-top">
                    <strong>{title(item)}</strong>
                    <span className={`offline-state-chip state-${item.state}`}>{stateLabel(item)}</span>
                </div>
                <p className="offline-queue-meta">
                    <span>{tu('Captured :when', { when: whenLabel(item.captured_at) })}</span>
                    {primary && <span>{primary}</span>}
                    {item.photo_dropped && <span className="offline-warn">{tu('Photo not kept — too large')}</span>}
                </p>
                {item.reason && <p className="offline-queue-reason" data-offline-reason>{item.reason}</p>}
                {item.state === 'done' && item.price?.priced && (
                    <p className="offline-queue-price">{item.price.currency} {item.price.amount}</p>
                )}
            </div>

            {item.state === 'conflict' && (
                <div className="offline-queue-actions">
                    {item.verdict === 'unknown' || item.verdict === 'invalid' ? (
                        <>
                            {item.verdict === 'invalid' && (
                                <button type="button" className="btn btn-secondary btn-sm" data-offline-action="retry" disabled={busy} onClick={() => onResolve(item.client_id, 'retry')}>
                                    {tu('Send again')}
                                </button>
                            )}
                            <button type="button" className="btn btn-secondary btn-sm" data-offline-action="remove" disabled={busy} onClick={() => onResolve(item.client_id, 'remove')}>
                                <Trash2 size={13} /> {tu('Remove')}
                            </button>
                        </>
                    ) : (
                        <>
                            <button type="button" className="btn btn-primary btn-sm" data-offline-action="use_mine" disabled={busy} onClick={() => onResolve(item.client_id, 'use_mine')}>
                                {tu('Use mine')}
                            </button>
                            <button type="button" className="btn btn-secondary btn-sm" data-offline-action="keep_file" disabled={busy} onClick={() => onResolve(item.client_id, 'keep_file')}>
                                {tu('Keep the record on file')}
                            </button>
                            <button type="button" className="btn btn-secondary btn-sm" data-offline-action="remove" disabled={busy} onClick={() => onResolve(item.client_id, 'remove')}>
                                <Trash2 size={13} />
                            </button>
                        </>
                    )}
                </div>
            )}

            {item.state === 'done' && (
                <span className="offline-queue-check" aria-hidden="true"><Check size={15} /></span>
            )}
        </li>
    );
}

export default function OfflineQueuePanel({ queue }) {
    const { items, counts, online, syncing, note, send, resolve } = queue;

    /* Nothing to say on a good day: no items, no note, signal healthy. */
    if (items.length === 0 && !note && online) return null;

    const summary = counts.conflicts
        ? tu(':waiting waiting · :conflicts need your decision · :done sent', { waiting: counts.waiting, conflicts: counts.conflicts, done: counts.done })
        : tu(':waiting waiting to be sent · :done sent', { waiting: counts.waiting, done: counts.done });

    return (
        <section className={`panel offline-queue${online ? '' : ' is-offline'}`} data-offline-queue data-online={online ? 'yes' : 'no'}>
            <div className="queue-head">
                <div>
                    <h2>
                        {online
                            ? <><CloudUpload size={16} /> {tu('Offline queue')}</>
                            : <><CloudOff size={16} /> {tu('No signal — captures are kept on this phone')}</>}
                    </h2>
                    <p data-offline-summary>{summary}</p>
                </div>
                <button
                    type="button"
                    className="btn btn-secondary btn-sm"
                    data-offline-send
                    onClick={() => send()}
                    disabled={!online || syncing || counts.waiting === 0}
                >
                    <Send size={13} /> {syncing ? tu('Sending…') : tu('Send now')}
                </button>
            </div>

            {note && (
                <p className="offline-queue-note" role="status" data-offline-note>
                    {counts.conflicts > 0 && <AlertTriangle size={13} />} {note}
                </p>
            )}

            {items.length > 0 && (
                <ul className="offline-queue-list">
                    {items.map(item => (
                        <Row key={item.client_id} item={item} online={online} onResolve={resolve} busy={syncing || item.state === 'syncing'} />
                    ))}
                </ul>
            )}
        </section>
    );
}
