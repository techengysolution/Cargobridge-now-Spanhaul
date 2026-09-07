import OperationsLayout from '@/Layouts/OperationsLayout';
import FormField from '@/Components/FormField';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Check, History, MoreHorizontal, Package, PackagePlus, Pencil, Plane, Plus, RefreshCw, Ship, Trash2, X } from 'lucide-react';
import { MethodBadge, PageHeading, PrimaryButton, SecondaryButton, StatusBadge } from '@/Components/ProductUI';
import { useEffect, useState } from 'react';

const ALL_BATCH_STATUSES = ['draft', 'open_for_assignment', 'scheduled', 'loading', 'loaded', 'departed_china', 'in_transit', 'arrived_ghana', 'customs_clearance', 'released', 'closed'];
const CHINA_BATCH_STATUSES = ['draft', 'open_for_assignment', 'scheduled', 'loading', 'loaded', 'departed_china', 'in_transit'];
const GHANA_BATCH_STATUSES = ['in_transit', 'arrived_ghana', 'customs_clearance', 'released', 'closed'];

export default function Index({ batches }) {
    const { auth, errors = {} } = usePage().props;
    const role = auth.user?.role;
    const canManage = role === 'company_admin' || role === 'china_warehouse';
    const allowedBatchStatuses = role === 'china_warehouse'
        ? CHINA_BATCH_STATUSES
        : role === 'ghana_operations'
            ? GHANA_BATCH_STATUSES
            : ALL_BATCH_STATUSES;
    const [open, setOpen] = useState(false);
    const [editing, setEditing] = useState(null);
    const [menuId, setMenuId] = useState(null);
    const [menuPos, setMenuPos] = useState({ x: 0, y: 0 });
    const [statusFor, setStatusFor] = useState(null);
    const [targetStatus, setTargetStatus] = useState('loaded');
    const [correctionReason, setCorrectionReason] = useState('');
    const [trailFor, setTrailFor] = useState(null);

    useEffect(() => {
        const close = () => setMenuId(null);
        const key = e => { if (e.key === 'Escape') setMenuId(null); };
        window.addEventListener('click', close);
        window.addEventListener('keydown', key);
        return () => { window.removeEventListener('click', close); window.removeEventListener('keydown', key); };
    }, []);

    const form = useForm({ reference: '', shipping_method: 'air', origin: '', destination: '', estimated_loading_at: '', estimated_departure_at: '', transit_days: '', estimated_arrival_at: '', notes: '' });

    const openEdit = batch => {
        setEditing(batch);
        form.setData({
            reference: batch.reference, shipping_method: batch.shipping_method, origin: batch.origin, destination: batch.destination,
            estimated_loading_at: batch.estimated_loading_at || '', estimated_departure_at: batch.estimated_departure_at || '',
            transit_days: batch.transit_days ?? '', estimated_arrival_at: batch.estimated_arrival_at || '', notes: batch.notes || '',
        });
        setMenuId(null);
    };

    const submitCreate = e => { e.preventDefault(); form.post(route('batches.store'), { onSuccess: () => { setOpen(false); form.reset(); } }); };
    const submitEdit = e => { e.preventDefault(); form.put(route('batches.update', editing.id), { onSuccess: () => setEditing(null) }); };

    const remove = batch => { if (window.confirm(`Delete ${batch.reference}? This cannot be undone.`)) router.delete(route('batches.destroy', batch.id)); };
    const canChangeBatchStatus = batch => role === 'company_admin'
        || (role === 'china_warehouse' && CHINA_BATCH_STATUSES.includes(batch.status))
        || (role === 'ghana_operations' && GHANA_BATCH_STATUSES.includes(batch.status));
    const canAdvanceBatch = batch => batch.status !== 'closed' && canChangeBatchStatus(batch);
    const statusMovesBackward = statusFor && ALL_BATCH_STATUSES.indexOf(targetStatus) < ALL_BATCH_STATUSES.indexOf(statusFor.status);
    const submitExactStatus = e => {
        e.preventDefault();
        if (statusMovesBackward && !window.confirm(`Move ${statusFor.reference} backward from ${statusFor.status.replaceAll('_', ' ')} to ${targetStatus.replaceAll('_', ' ')}? This correction also moves its packages backward and notifies customers.`)) return;
        router.post(route('batches.setStatus', statusFor.id), {
            status: targetStatus,
            correction_reason: statusMovesBackward ? correctionReason : null,
        }, {
            onSuccess: () => {
                setStatusFor(null);
                setCorrectionReason('');
            },
        });
    };

    const openMenu = (e, id) => { e.preventDefault(); e.stopPropagation(); setMenuId(c => c === id ? null : id); };

    return (
        <OperationsLayout>
            <Head title="Shipments" />
            <PageHeading eyebrow="Shipment operations" title="Air & sea batches" description="Plan consignments and update every affected customer in one action." actions={canManage ? <PrimaryButton icon={Plus} onClick={() => setOpen(true)}>Create batch</PrimaryButton> : null} />

            <div className="batch-summary-grid">
                <div className="summary-tile"><span className="batch-mode batch-mode-blue"><Plane size={19} /></span><span><small>Air batches</small><strong>{batches.data.filter(b => b.shipping_method === 'air').length}</strong></span></div>
                <div className="summary-tile"><span className="batch-mode batch-mode-teal"><Ship size={19} /></span><span><small>Sea batches</small><strong>{batches.data.filter(b => b.shipping_method === 'sea').length}</strong></span></div>
                <div className="summary-tile"><span className="batch-mode batch-mode-amber"><Package size={19} /></span><span><small>Total assigned</small><strong>{batches.data.reduce((n, b) => n + b.packages_count, 0)}</strong></span></div>
            </div>

            <div className="panel list-panel">
                <div className="panel-head border-head"><div><h2>Shipment batches</h2><p>{batches.total} total records</p></div></div>
                <div className="table-wrap">
                    <table className="data-table">
                        <thead><tr><th>Batch</th><th>Method</th><th>Route</th><th>Packages</th><th>Weight</th><th>Estimated arrival</th><th>Status</th><th /></tr></thead>
                        <tbody>
                            {batches.data.map(batch => (
                                <tr key={batch.id} onContextMenu={e => openMenu(e, batch.id)}>
                                    <td><strong>{batch.reference}</strong></td>
                                    <td><MethodBadge method={batch.shipping_method} /></td>
                                    <td>{batch.origin} → {batch.destination}</td>
                                    <td>{batch.packages_count}</td>
                                    <td>{batch.packages_sum_actual_weight || 0} kg</td>
                                    <td>{batch.estimated_arrival_at ? new Date(batch.estimated_arrival_at).toLocaleDateString() : '—'}</td>
                                    <td><StatusBadge status={batch.status} /></td>
                                    <td>
                                        <div className="row-menu-wrap">
                                            <button type="button" className="icon-btn" aria-label={`Actions for ${batch.reference}`} onClick={e => openMenu(e, batch.id)}><MoreHorizontal size={17} /></button>
                                            {menuId === batch.id && (
                                                <div className="row-menu" onClick={e => e.stopPropagation()}>
                                                    <button type="button" onClick={() => { setTrailFor(batch); setMenuId(null); }}><History size={15} />View audit trail</button>
                                                    {canManage && <button type="button" onClick={() => { router.post(route('batches.attach', batch.id)); setMenuId(null); }}><PackagePlus size={15} />Attach received cargo</button>}
                                                    {canManage && <button type="button" onClick={() => openEdit(batch)}><Pencil size={15} />Edit shipment</button>}
                                                    {canChangeBatchStatus(batch) && <button type="button" onClick={() => { setStatusFor(batch); setTargetStatus(batch.status); setCorrectionReason(''); setMenuId(null); }}><RefreshCw size={15} />Set exact status</button>}
                                                    {canAdvanceBatch(batch) && <button type="button" onClick={() => { router.post(route('batches.advance', batch.id)); setMenuId(null); }}><RefreshCw size={15} />Advance stage</button>}
                                                    {canManage && <button type="button" className="danger-ghost" disabled={batch.packages_count > 0} onClick={() => remove(batch)}><Trash2 size={15} />Delete</button>}
                                                </div>
                                            )}
                                        </div>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                    {!batches.data.length && <div className="empty-state"><Plane size={30} /><h3>No shipment batches</h3><p>{canManage ? 'Create the first air or sea batch.' : 'A company administrator or China warehouse operator can create the first batch.'}</p></div>}
                </div>
            </div>

            {open && <BatchModal title="Create shipment batch" form={form} onSubmit={submitCreate} onClose={() => setOpen(false)} submitLabel="Create batch" />}
            {editing && <BatchModal title={`Edit ${editing.reference}`} form={form} onSubmit={submitEdit} onClose={() => setEditing(null)} submitLabel="Save changes" />}
            {statusFor && (
                <div className="modal-layer">
                    <div className="modal-scrim" onClick={() => setStatusFor(null)} />
                    <form className="modal" onSubmit={submitExactStatus}>
                        <div className="modal-head"><div><span className="eyebrow">{statusFor.reference}</span><h2>Set exact status</h2><p>Moves the shipment to the chosen stage and updates its packages + notifications.</p></div><button type="button" className="icon-btn" aria-label="Close dialog" onClick={() => setStatusFor(null)}><X size={20} /></button></div>
                        <div className="modal-body">
                            <FormField label="Status" required error={errors.status}>
                                <select value={targetStatus} onChange={e => setTargetStatus(e.target.value)}>
                                    {allowedBatchStatuses.map(status => <option key={status} value={status}>{status.replaceAll('_', ' ')}</option>)}
                                </select>
                            </FormField>
                            {statusMovesBackward && <>
                                <p className="form-error" role="alert">This is a backward correction. The shipment’s packages will also move backward and customers will be notified.</p>
                                <FormField label="Reason for the correction" required error={errors.correction_reason}>
                                    <textarea value={correctionReason} onChange={e => setCorrectionReason(e.target.value)} placeholder="Explain what was entered incorrectly and why this stage is correct." />
                                </FormField>
                            </>}
                        </div>
                        <div className="modal-footer"><button type="button" className="btn btn-secondary" onClick={() => setStatusFor(null)}>Cancel</button><button type="submit" className="btn btn-primary" disabled={targetStatus === statusFor.status || (statusMovesBackward && correctionReason.trim().length < 10)}>Set status</button></div>
                    </form>
                </div>
            )}
            {trailFor && (
                <div className="modal-layer">
                    <div className="modal-scrim" onClick={() => setTrailFor(null)} />
                    <section className="modal shipment-audit-modal">
                        <div className="modal-head"><div><span className="eyebrow">{trailFor.reference}</span><h2>Shipment audit trail</h2><p>Every recorded stage change, operator and correction reason.</p></div><button type="button" className="icon-btn" aria-label="Close dialog" onClick={() => setTrailFor(null)}><X size={20} /></button></div>
                        <div className="modal-body shipment-audit-list">
                            {(trailFor.histories || []).map(history => (
                                <article key={history.id} className={history.source === 'backward_correction' ? 'correction' : ''}>
                                    <span className="audit-dot" />
                                    <div>
                                        <strong>{history.previous_status ? history.previous_status.replaceAll('_', ' ') : 'Created'} → {history.new_status.replaceAll('_', ' ')}</strong>
                                        <p>{history.note || (history.source === 'stage_advance' ? 'Advanced through the normal workflow.' : 'Exact stage selected by an authorised operator.')}</p>
                                        <small>{history.changed_by?.name || 'System'} · {new Date(history.created_at).toLocaleString()}</small>
                                    </div>
                                    {history.source === 'backward_correction' && <span className="audit-correction-badge">Correction</span>}
                                </article>
                            ))}
                            {!trailFor.histories?.length && <div className="empty-state"><History size={28} /><p>No shipment status changes have been recorded yet.</p></div>}
                        </div>
                        <div className="modal-footer"><button type="button" className="btn btn-secondary" onClick={() => setTrailFor(null)}>Close</button></div>
                    </section>
                </div>
            )}
        </OperationsLayout>
    );
}

function BatchModal({ title, form, onSubmit, onClose, submitLabel }) {
    const dep = form.data.estimated_departure_at;
    const days = parseInt(form.data.transit_days, 10);
    const autoArrival = dep && days > 0 ? new Date(new Date(dep).getTime() + days * 86400000) : null;
    const arrivalHint = autoArrival
        ? autoArrival.toLocaleDateString(undefined, { day: '2-digit', month: 'short', year: 'numeric' })
        : null;

    return (
        <div className="modal-layer">
            <div className="modal-scrim" onClick={onClose} />
            <form className="modal batch-modal" onSubmit={onSubmit}>
                <div className="modal-head"><div><span className="eyebrow">Shipment planning</span><h2>{title}</h2><p>Group eligible packages for one operational journey.</p></div><button type="button" className="icon-btn" aria-label="Close dialog" onClick={onClose}><X size={20} /></button></div>
                <div className="modal-body">
                    <div className="method-options">
                        <button type="button" className={form.data.shipping_method === 'air' ? 'selected' : ''} onClick={() => form.setData('shipping_method', 'air')}><Plane size={21} /><span><strong>Air freight</strong><small>Guangzhou → Accra</small></span></button>
                        <button type="button" className={form.data.shipping_method === 'sea' ? 'selected' : ''} onClick={() => form.setData('shipping_method', 'sea')}><Ship size={21} /><span><strong>Sea freight</strong><small>Shenzhen → Tema</small></span></button>
                    </div>
                    <div className="form-grid">
                        <FormField label="Batch reference" required error={form.errors.reference}><input value={form.data.reference} onChange={e => form.setData('reference', e.target.value)} /></FormField>
                        <FormField label="Origin" required><input value={form.data.origin} onChange={e => form.setData('origin', e.target.value)} /></FormField>
                        <FormField label="Destination" required><input value={form.data.destination} onChange={e => form.setData('destination', e.target.value)} /></FormField>
                        <FormField label="Est. loading"><input type="datetime-local" value={form.data.estimated_loading_at} onChange={e => form.setData('estimated_loading_at', e.target.value)} /></FormField>
                        <FormField label="Est. departure"><input type="datetime-local" value={form.data.estimated_departure_at} onChange={e => form.setData('estimated_departure_at', e.target.value)} /></FormField>
                        <FormField label="Days in transit"><input type="number" min="1" max="365" inputMode="numeric" value={form.data.transit_days} onChange={e => form.setData('transit_days', e.target.value)} placeholder="e.g. 45" /></FormField>
                        <FormField label="Est. arrival"><input type="datetime-local" value={form.data.estimated_arrival_at} onChange={e => form.setData('estimated_arrival_at', e.target.value)} />
                            {arrivalHint && <span style={{ color: '#0b6b52', fontSize: '8.5px', fontWeight: 650, marginTop: 2 }}>Auto-calculated from departure + {days} day(s): {arrivalHint}</span>}
                        </FormField>
                        <FormField label="Notes" className="span-2"><textarea value={form.data.notes} onChange={e => form.setData('notes', e.target.value)} /></FormField>
                    </div>
                </div>
                <div className="modal-footer"><SecondaryButton onClick={onClose}>Cancel</SecondaryButton><PrimaryButton type="submit" icon={Check}>{submitLabel}</PrimaryButton></div>
            </form>
        </div>
    );
}
