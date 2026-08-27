import OperationsLayout from '@/Layouts/OperationsLayout';
import FormField from '@/Components/FormField';
import { Head, router, useForm } from '@inertiajs/react';
import { Check, MoreHorizontal, Package, PackagePlus, Pencil, Plane, Plus, RefreshCw, Ship, Trash2, X } from 'lucide-react';
import { MethodBadge, PageHeading, PrimaryButton, SecondaryButton, StatusBadge } from '@/Components/ProductUI';
import { useEffect, useState } from 'react';

export default function Index({ batches }) {
    const [open, setOpen] = useState(false);
    const [editing, setEditing] = useState(null);
    const [menuId, setMenuId] = useState(null);
    const [menuPos, setMenuPos] = useState({ x: 0, y: 0 });
    const [statusFor, setStatusFor] = useState(null);
    const [targetStatus, setTargetStatus] = useState('loaded');

    useEffect(() => {
        const close = () => setMenuId(null);
        const key = e => { if (e.key === 'Escape') setMenuId(null); };
        window.addEventListener('click', close);
        window.addEventListener('keydown', key);
        return () => { window.removeEventListener('click', close); window.removeEventListener('keydown', key); };
    }, []);

    const form = useForm({ reference: '', shipping_method: 'air', origin: '', destination: '', estimated_loading_at: '', estimated_departure_at: '', estimated_arrival_at: '', notes: '' });

    const openEdit = batch => {
        setEditing(batch);
        form.setData({
            reference: batch.reference, shipping_method: batch.shipping_method, origin: batch.origin, destination: batch.destination,
            estimated_loading_at: batch.estimated_loading_at || '', estimated_departure_at: batch.estimated_departure_at || '',
            estimated_arrival_at: batch.estimated_arrival_at || '', notes: batch.notes || '',
        });
        setMenuId(null);
    };

    const submitCreate = e => { e.preventDefault(); form.post(route('batches.store'), { onSuccess: () => { setOpen(false); form.reset(); } }); };
    const submitEdit = e => { e.preventDefault(); form.put(route('batches.update', editing.id), { onSuccess: () => setEditing(null) }); };

    const remove = batch => { if (window.confirm(`Delete ${batch.reference}? This cannot be undone.`)) router.delete(route('batches.destroy', batch.id)); };

    const openMenu = (e, id) => { e.preventDefault(); e.stopPropagation(); setMenuId(c => c === id ? null : id); };

    return (
        <OperationsLayout>
            <Head title="Shipments" />
            <PageHeading eyebrow="Shipment operations" title="Air & sea batches" description="Plan consignments and update every affected customer in one action." actions={<PrimaryButton icon={Plus} onClick={() => setOpen(true)}>Create batch</PrimaryButton>} />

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
                                            <button type="button" className="icon-btn" aria-label="Shipment actions" onClick={e => openMenu(e, batch.id)}><MoreHorizontal size={17} /></button>
                                            {menuId === batch.id && (
                                                <div className="row-menu" onClick={e => e.stopPropagation()}>
                                                    <button type="button" onClick={() => { router.post(route('batches.attach', batch.id)); setMenuId(null); }}><PackagePlus size={15} />Attach received cargo</button>
                                                    <button type="button" onClick={() => openEdit(batch)}><Pencil size={15} />Edit shipment</button>
                                                    <button type="button" onClick={() => { setStatusFor(batch); setTargetStatus(batch.status); setMenuId(null); }}><RefreshCw size={15} />Set exact status</button>
                                                    <button type="button" onClick={() => { router.post(route('batches.advance', batch.id)); setMenuId(null); }}><RefreshCw size={15} />Advance stage</button>
                                                    <button type="button" className="danger-ghost" disabled={batch.packages_count > 0} onClick={() => remove(batch)}><Trash2 size={15} />Delete</button>
                                                </div>
                                            )}
                                        </div>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                    {!batches.data.length && <div className="empty-state"><Plane size={30} /><h3>No shipment batches</h3><p>Create the first air or sea batch.</p></div>}
                </div>
            </div>

            {open && <BatchModal title="Create shipment batch" form={form} onSubmit={submitCreate} onClose={() => setOpen(false)} submitLabel="Create batch" />}
            {editing && <BatchModal title={`Edit ${editing.reference}`} form={form} onSubmit={submitEdit} onClose={() => setEditing(null)} submitLabel="Save changes" />}
            {statusFor && (
                <div className="modal-layer">
                    <div className="modal-scrim" onClick={() => setStatusFor(null)} />
                    <form className="modal" onSubmit={e => { e.preventDefault(); router.post(route('batches.setStatus', statusFor.id), { status: targetStatus }, { onSuccess: () => setStatusFor(null) }); }}>
                        <div className="modal-head"><div><span className="eyebrow">{statusFor.reference}</span><h2>Set exact status</h2><p>Moves the shipment to the chosen stage and updates its packages + notifications.</p></div><button type="button" className="icon-btn" onClick={() => setStatusFor(null)}><X size={20} /></button></div>
                        <div className="modal-body">
                            <FormField label="Status" required>
                                <select value={targetStatus} onChange={e => setTargetStatus(e.target.value)}>
                                    {['draft','open_for_assignment','scheduled','loading','loaded','departed_china','in_transit','arrived_ghana','customs_clearance','released','closed'].map(st => <option key={st} value={st}>{st.replaceAll('_',' ')}</option>)}
                                </select>
                            </FormField>
                        </div>
                        <div className="modal-footer"><button type="button" className="btn btn-secondary" onClick={() => setStatusFor(null)}>Cancel</button><button type="submit" className="btn btn-primary">Set status</button></div>
                    </form>
                </div>
            )}
        </OperationsLayout>
    );
}

function BatchModal({ title, form, onSubmit, onClose, submitLabel }) {
    return (
        <div className="modal-layer">
            <div className="modal-scrim" onClick={onClose} />
            <form className="modal batch-modal" onSubmit={onSubmit}>
                <div className="modal-head"><div><span className="eyebrow">Shipment planning</span><h2>{title}</h2><p>Group eligible packages for one operational journey.</p></div><button type="button" className="icon-btn" onClick={onClose}><X size={20} /></button></div>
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
                        <FormField label="Est. arrival"><input type="datetime-local" value={form.data.estimated_arrival_at} onChange={e => form.setData('estimated_arrival_at', e.target.value)} /></FormField>
                        <FormField label="Notes" className="span-2"><textarea value={form.data.notes} onChange={e => form.setData('notes', e.target.value)} /></FormField>
                    </div>
                </div>
                <div className="modal-footer"><SecondaryButton onClick={onClose}>Cancel</SecondaryButton><PrimaryButton type="submit" icon={Check}>{submitLabel}</PrimaryButton></div>
            </form>
        </div>
    );
}
