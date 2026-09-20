import OperationsLayout from '@/Layouts/OperationsLayout';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft, CheckCircle2, History, MapPin, Pencil, UserCheck, X } from 'lucide-react';
import { Avatar, humanStatus, MethodBadge, PageHeading, StatusBadge } from '@/Components/ProductUI';
import FormField from '@/Components/FormField';
import { useState, useEffect } from 'react';
import { tu } from '@/Hooks/useI18n';

export default function Show({ package: pkg, warehouses = [], customers = [], eta = null }) {
    const role = usePage().props.auth.user?.role;
    const canManage = role === 'company_admin' || role === 'china_warehouse';
    const [editing, setEditing] = useState(false);

    const form = useForm({
        supplier: pkg.supplier || '',
        description: pkg.description || '',
        shipping_method: pkg.shipping_method || 'air',
        expected_quantity: pkg.expected_quantity || '',
        received_quantity: pkg.received_quantity || '',
        quantity_unit: pkg.quantity_unit || 'cartons',
        actual_weight: pkg.actual_weight || '',
        length_cm: pkg.length_cm || '',
        width_cm: pkg.width_cm || '',
        height_cm: pkg.height_cm || '',
        condition: pkg.condition || 'unverified',
        warehouse_id: pkg.warehouse_id || warehouses[0]?.id || '',
        warehouse_location: pkg.warehouse_location || '',
        internal_notes: pkg.internal_notes || '',
    });

    const assignForm = useForm({ customer_id: '', shipping_mark: pkg.shipping_mark || '' });

    // Typing the current shipping mark, customer code or importer name
    // suggests the matching account so staff confirm rather than search.
    const enteredMark = assignForm.data.shipping_mark.trim().toLowerCase();
    const suggested = customers.find(c =>
        [c.shipping_mark, c.customer_code, c.name].some(value => value && value.toLowerCase() === enteredMark)
    );

    const assign = event => {
        event.preventDefault();
        if (suggested && !assignForm.data.customer_id) assignForm.setData('customer_id', String(suggested.id));
        assignForm.post(route('packages.assign', pkg.id));
    };

    const save = event => {
        event.preventDefault();
        form.put(route('packages.update', pkg.id), { onSuccess: () => setEditing(false) });
    };

    const detailsComplete = Boolean(pkg.actual_weight && pkg.warehouse_location && pkg.condition && pkg.condition !== 'unverified');

    return (
        <OperationsLayout>
            <Head title={pkg.internal_package_id} />
            <PageHeading
                eyebrow="Package details"
                title={pkg.internal_package_id}
                description={pkg.courier_tracking_number}
                actions={
                    <div className="row-actions">
                        {canManage && (
                            <button type="button" className="btn btn-secondary" onClick={() => setEditing(value => !value)}>
                                {editing ? <X size={17} /> : <Pencil size={17} />} {editing ? 'Cancel' : 'Add or edit details'}
                            </button>
                        )}
                        <Link className="btn btn-secondary" href={route('packages.index')}><ArrowLeft size={17} />{tu("Back")}</Link>
                    </div>
                }
            />

            {/* Packing-list receipts arrive with numbers only — flag what is
                still missing so staff know to come back and finish it. */}
            {!detailsComplete && (
                <div className="panel detail-incomplete">
                    <strong>Physical details not recorded yet</strong>
                    <p>This package was received from a packing list. Add its weight, measurements and shelf location when the carton has been inspected.</p>
                    {canManage && !editing && <button type="button" className="btn btn-primary" onClick={() => setEditing(true)}><Pencil size={16} /> Record details now</button>}
                </div>
            )}

            {canManage && !pkg.customer && (
                <form className="panel assign-panel" onSubmit={assign}>
                    <div className="panel-head border-head">
                        <div>
                            <h2>Match this package to its importer</h2>
                            <p>No importer registered this tracking number. Read the shipping mark on the carton and attach it to the right customer — they'll be notified it was received.</p>
                        </div>
                    </div>
                    <div className="form-grid">
                        <FormField label="Shipping mark on the carton" error={assignForm.errors.shipping_mark}>
                            <input value={assignForm.data.shipping_mark} onChange={event => assignForm.setData('shipping_mark', event.target.value)} placeholder="e.g. C-0042" />
                        </FormField>
                        <FormField label={tu("Importer")} required error={assignForm.errors.customer_id}>
                            <select value={assignForm.data.customer_id} onChange={event => assignForm.setData('customer_id', event.target.value)}>
                                <option value="">{tu("Choose importer…")}</option>
                                {customers.map(c => <option key={c.id} value={c.id}>{c.name} · {c.shipping_mark || c.customer_code}</option>)}
                            </select>
                        </FormField>
                    </div>
                    {suggested && (
                        <div className="assign-suggestion">
                            <UserCheck size={16} />
                            <span>{tu("Mark")}<strong>{suggested.shipping_mark || suggested.customer_code}</strong> matches <strong>{suggested.name}</strong>.</span>
                            <button type="button" className="btn btn-secondary btn-tiny" onClick={() => assignForm.setData('customer_id', String(suggested.id))}>Use {suggested.name}</button>
                        </div>
                    )}
                    <div className="form-actions">
                        <button type="submit" className="btn btn-primary" disabled={assignForm.processing || !assignForm.data.customer_id}>
                            <UserCheck size={17} />{tu("Assign & notify importer")}</button>
                    </div>
                </form>
            )}

            {canManage && editing && (
                <form className="panel detail-edit" onSubmit={save}>
                    <div className="panel-head border-head">
                        <div><h2>Package details</h2><p>Changes are saved to the audit trail. The status is not affected.</p></div>
                    </div>

                    <div className="form-grid measurement-grid">
                        <FormField label={tu("Description")} error={form.errors.description} className="span-2">
                            <input value={form.data.description} onChange={event => form.setData('description', event.target.value)} />
                        </FormField>
                        <FormField label={tu("Supplier")} error={form.errors.supplier}>
                            <input value={form.data.supplier} onChange={event => form.setData('supplier', event.target.value)} />
                        </FormField>
                        <FormField label={tu("Shipping method")} error={form.errors.shipping_method}>
                            <select value={form.data.shipping_method} onChange={event => form.setData('shipping_method', event.target.value)}>
                                <option value="air">Air</option>
                                <option value="sea">Sea</option>
                            </select>
                        </FormField>
                        <FormField label={tu("Actual weight (kg)")} error={form.errors.actual_weight}>
                            <input type="number" step="0.01" value={form.data.actual_weight} onChange={event => form.setData('actual_weight', event.target.value)} />
                        </FormField>
                        <FormField label={tu("Quantity received")} error={form.errors.received_quantity}>
                            <input type="number" min="1" value={form.data.received_quantity} onChange={event => form.setData('received_quantity', event.target.value)} />
                        </FormField>
                        <FormField label={tu("Length (cm)")}><input type="number" step="0.1" value={form.data.length_cm} onChange={event => form.setData('length_cm', event.target.value)} /></FormField>
                        <FormField label={tu("Width (cm)")}><input type="number" step="0.1" value={form.data.width_cm} onChange={event => form.setData('width_cm', event.target.value)} /></FormField>
                        <FormField label={tu("Height (cm)")}><input type="number" step="0.1" value={form.data.height_cm} onChange={event => form.setData('height_cm', event.target.value)} /></FormField>
                        <FormField label={tu("Condition")} error={form.errors.condition}>
                            <select value={form.data.condition} onChange={event => form.setData('condition', event.target.value)}>
                                <option value="unverified">Not inspected yet</option>
                                <option value="good">{tu("Good condition")}</option>
                                <option value="damaged">{tu("Damaged")}</option>
                                <option value="incomplete">{tu("Incomplete")}</option>
                                <option value="prohibited_hold">{tu("Prohibited / hold")}</option>
                            </select>
                        </FormField>
                        <FormField label={tu("Warehouse")} error={form.errors.warehouse_id}>
                            <select value={form.data.warehouse_id} onChange={event => form.setData('warehouse_id', event.target.value)}>
                                <option value="">Not received</option>
                                {warehouses.map(warehouse => <option key={warehouse.id} value={warehouse.id}>{warehouse.name}</option>)}
                            </select>
                        </FormField>
                        <FormField label={tu("Storage location")} error={form.errors.warehouse_location}>
                            <input value={form.data.warehouse_location} onChange={event => form.setData('warehouse_location', event.target.value)} placeholder={tu("e.g. A-04")} />
                        </FormField>
                        <FormField label={tu("Internal note")} className="span-2" error={form.errors.internal_notes}>
                            <textarea value={form.data.internal_notes} onChange={event => form.setData('internal_notes', event.target.value)} />
                        </FormField>
                    </div>

                    <div className="form-actions">
                        <button type="submit" className="btn btn-primary" disabled={form.processing}>
                            <CheckCircle2 size={17} /> {form.processing ? 'Saving…' : 'Save details'}
                        </button>
                    </div>
                </form>
            )}

            {/* Label photo attachments — saved when scanning courier label */}
            {pkg.attachments?.length > 0 && (
                <section className="panel" style={{marginBottom:16}}>
                    <div className="panel-head border-head">
                        <div><h2>{tu("Reference photos")}</h2><p>{tu("Courier label scans saved at receive — proof and for WhatsApp")}</p></div>
                    </div>
                    <div style={{display:'flex', gap:12, flexWrap:'wrap', padding:16}}>
                        {pkg.attachments.filter(a=>a.type==='label' || a.path?.includes('package-labels')).map(att=>(
                            <div key={att.id} style={{border:'1px solid #e5e7eb', borderRadius:10, overflow:'hidden', width:180}}>
                                <a href={att.url} target="_blank" rel="noopener noreferrer">
                                    <img src={att.url} alt={att.original_name} style={{width:'100%', height:180, objectFit:'cover', background:'#f3f4f6'}} />
                                </a>
                                <div style={{padding:8, fontSize:11, lineHeight:1.4}}>
                                    <strong style={{display:'block', fontSize:12}}>{att.type === 'label' ? tu('Courier label') : att.type}</strong>
                                    <span style={{color:'#6b7a8e'}}>{new Date(att.created_at).toLocaleString()}</span><br/>
                                    <span style={{color:'#6b7a8e'}}>{att.original_name}</span>
                                </div>
                            </div>
                        ))}
                        {pkg.attachments.filter(a=>a.type!=='label' && !a.path?.includes('package-labels')).length > 0 && (
                            <div style={{width:'100%', marginTop:8}}>
                                <h4 style={{fontSize:12, color:'#6b7a8e', marginBottom:6}}>{tu('Other attachments')}</h4>
                                <div style={{display:'flex', gap:8, flexWrap:'wrap'}}>
                                    {pkg.attachments.filter(a=>a.type!=='label' && !a.path?.includes('package-labels')).map(att=>(
                                        <a key={att.id} href={att.url} target="_blank" rel="noopener noreferrer" style={{fontSize:11, border:'1px solid #e5e7eb', borderRadius:6, padding:'6px 10px', background:'#f9fafb'}}>{att.original_name || att.path}</a>
                                    ))}
                                </div>
                            </div>
                        )}
                    </div>
                </section>
            )}

            {eta && (
                <div className="panel" style={{marginBottom:16, border: eta.is_delayed ? '1px solid #fecaca' : '1px solid #dbeafe', background: eta.is_delayed ? '#fef2f2' : '#f0f7ff', padding:14}}>
                    <div style={{display:'flex', gap:10, alignItems:'center', flexWrap:'wrap'}}>
                        <span style={{fontSize:12, fontWeight:700, background: eta.is_delayed ? '#dc2626' : '#2563eb', color:'#fff', borderRadius:6, padding:'4px 8px'}}>{eta.is_delayed ? '⚠ Delayed' : 'AI ETA'}</span>
                        <span style={{fontSize:13}}><strong>{eta.method?.toUpperCase()}</strong> · {eta.days_in_transit !== null ? `${eta.days_in_transit} days in transit` : 'Not yet departed'}</span>
                        <span style={{fontSize:12, color:'#475569'}}>Predicted: {eta.avg_date} (range {eta.min_date} - {eta.max_date})</span>
                        {eta.is_delayed && <span style={{fontSize:11, color:'#dc2626', fontWeight:600}}>Past max {eta.max_date} — auto alert will be sent</span>}
                    </div>
                    <div style={{fontSize:11, color:'#6b7a8e', marginTop:6, display:'flex', gap:12, flexWrap:'wrap'}}>
                        {eta.departed_at && <span>Departed: {new Date(eta.departed_at).toLocaleDateString()}</span>}
                        <span>Confidence: {eta.confidence}</span>
                        {eta.source === 'historical' ? (
                            <span style={{color:'#0a8f63', fontWeight:600}}>Based on your last {eta.historical_count} {eta.method} shipments (avg {eta.historical_avg} days) — not generic</span>
                        ) : (
                            <span>Based on industry norms (air 5-9d, sea 32-42d) — will improve as you ship more</span>
                        )}
                    </div>
                </div>
            )}
            <ProhibitedCheckWidget pkg={pkg} />

            <div className="package-show-grid">
                <section className="panel package-overview-card">
                    <div className="show-status-line">
                        <StatusBadge status={pkg.current_status} />
                        <MethodBadge method={pkg.shipping_method} />
                    </div>
                    <h2>{pkg.description || 'Package'}</h2>

                    <div className="drawer-section customer-summary">
                        <Avatar name={pkg.customer?.name || 'Unidentified'} tone="violet" />
                        <span>
                            <small>{tu("Customer")}</small>
                            <strong>{pkg.customer?.name || pkg.shipping_mark || 'Unidentified package'}</strong>
                            <em>{pkg.customer
                                ? ((pkg.current_shipping_mark || pkg.customer.shipping_mark || pkg.customer.customer_code) + ' · ' + pkg.customer.customer_code + ' · ' + (pkg.customer.phone || ''))
                                : (pkg.shipping_mark ? 'Shipping mark — not found in system' : 'Awaiting customer match')}</em>
                        </span>
                    </div>

                    <div className="info-grid show-info-grid">
                        <div><span>{tu("Supplier")}</span><strong>{pkg.supplier || '—'}</strong></div>
                        <div><span>{tu("Actual weight")}</span><strong>{pkg.actual_weight ? `${pkg.actual_weight} kg` : 'Not recorded'}</strong></div>
                        <div><span>{tu("Quantity")}</span><strong>{pkg.received_quantity || pkg.expected_quantity || '—'} {pkg.quantity_unit}</strong></div>
                        <div><span>{tu("Dimensions")}</span><strong>{pkg.length_cm ? `${pkg.length_cm} × ${pkg.width_cm} × ${pkg.height_cm} cm` : 'Not recorded'}</strong></div>
                        <div><span>{tu("Condition")}</span><strong>{pkg.condition ? humanStatus(pkg.condition) : 'Not inspected'}</strong></div>
                        <div><span>{tu("Warehouse")}</span><strong>{pkg.warehouse?.name || 'Not received'}</strong></div>
                        <div><span>{tu("Storage location")}</span><strong>{pkg.warehouse_location || '—'}</strong></div>
                    </div>
                </section>

                <section className="panel package-history-card">
                    <div className="panel-head border-head">
                        <div><h2>Status history</h2><p>Immutable operational record</p></div>
                        <History size={19} />
                    </div>
                    <div className="status-timeline production-timeline">
                        {pkg.histories.map((item, index) => (
                            <div className={index === 0 ? 'current' : ''} key={item.id}>
                                <span className="timeline-node">{index === 0 ? '✓' : ''}</span>
                                <section>
                                    <strong>{humanStatus(item.new_status)}</strong>
                                    <small>{new Date(item.created_at).toLocaleString()}</small>
                                    <em><MapPin size={13} />{item.location || 'System'}</em>
                                    {item.note && <p>{item.note}</p>}
                                </section>
                            </div>
                        ))}
                    </div>
                </section>
            </div>
        </OperationsLayout>
    );
}

function ProhibitedCheckWidget({ pkg }) {
    const [result, setResult] = useState(null);
    const [loading, setLoading] = useState(false);
    const check = async () => {
        setLoading(true);
        try {
            const res = await fetch(route('packages.ai-prohibited-check', pkg.id), {
                method: 'POST',
                headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '', 'Content-Type': 'application/json' },
                body: JSON.stringify({}),
            });
            const data = await res.json();
            setResult(data);
        } catch {}
        finally { setLoading(false); }
    };
    useEffect(() => { if (pkg.condition === 'prohibited_hold' || pkg.description) { check(); } }, []);
    const risk = result?.risk_level;
    if (!result && !loading) {
        return (
            <div className="panel" style={{marginBottom:16, padding:10, display:'flex', gap:8, alignItems:'center'}}>
                <button type="button" className="btn btn-secondary btn-sm" onClick={check} disabled={loading}>{loading ? 'Checking...' : 'AI Prohibited Check'}</button>
                <span style={{fontSize:11, color:'#6b7a8e'}}>Scan description for batteries, liquids, weapons before Ghana customs</span>
            </div>
        );
    }
    if (loading) return <div className="panel" style={{marginBottom:16, padding:12, fontSize:12}}>Checking prohibited items...</div>;
    if (!result) return null;
    return (
        <div className="panel" style={{marginBottom:16, padding:12, border: risk==='high' ? '1px solid #fecaca' : risk==='medium' ? '1px solid #fde68a' : '1px solid #bbf7d0', background: risk==='high' ? '#fef2f2' : risk==='medium' ? '#fffbeb' : '#f0fdf4'}}>
            <div style={{display:'flex', gap:8, alignItems:'center', flexWrap:'wrap'}}>
                <span style={{fontSize:11, fontWeight:700, padding:'3px 8px', borderRadius:6, background: risk==='high' ? '#dc2626' : risk==='medium' ? '#d97706' : '#16a34a', color:'#fff'}}>{risk==='high' ? '⚠ Prohibited' : risk==='medium' ? 'Review' : '✓ Safe'}</span>
                <span style={{fontSize:12}}>{result.message}</span>
            </div>
            {result.found?.length > 0 && (
                <div style={{marginTop:8, display:'flex', gap:6, flexWrap:'wrap'}}>
                    {result.found.map((f,i) => <span key={i} style={{fontSize:10, background:'#fff', border:'1px solid #e5e7eb', borderRadius:4, padding:'2px 6px'}}>{f.category}: {f.keyword}</span>)}
                </div>
            )}
            {result.ai_result?.reason && <div style={{marginTop:6, fontSize:11, color:'#6b7a8e'}}>AI: {result.ai_result.reason}</div>}
            <div style={{marginTop:8}}><button type="button" className="btn btn-secondary btn-tiny" onClick={check}>Re-check</button></div>
        </div>
    );
}
