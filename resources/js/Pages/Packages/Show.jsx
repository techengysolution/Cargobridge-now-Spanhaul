import OperationsLayout from '@/Layouts/OperationsLayout';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft, CheckCircle2, History, MapPin, Pencil, Tag, UserCheck, WalletCards, X } from 'lucide-react';
import PrintLink from '@/Components/PrintLink';
import PdfLink from '@/Components/PdfLink';
import { Avatar, MethodBadge, PackageStatusBadge, PageHeading, StatusBadge, humanStatus } from '@/Components/ProductUI';
import FormField from '@/Components/FormField';
import ImporterPicker from '@/Components/ImporterPicker';
import { useState } from 'react';
import { tu } from '@/Hooks/useI18n';

export default function Show({ package: pkg, warehouses = [], customers = [], eta = null, platformCost = null }) {
    const role = usePage().props.auth.user?.role;
    const canManage = role === 'company_admin' || role === 'china_warehouse';
    const ghs = v => `GHS ${Number(v || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
    const [editing, setEditing] = useState(false);
    const [busyPhoto, setBusyPhoto] = useState(null);
    /* Collection is recorded here as well as from the packages list, because
       the person handing the carton over is often standing on this screen.
       Whoever took the goods is named, and that name is what the proof of
       delivery prints. */
    const [collecting, setCollecting] = useState(false);
    const [collector, setCollector] = useState({ name: '', phone: '', relation: '' });
    const pageErrors = usePage().props.errors || {};
    const collectionError = pageErrors.collected_by_name || pageErrors.collected_by_phone || pageErrors.collected_by_relation;
    const canCollect = role === 'company_admin' || role === 'ghana_operations';
    const collected = Boolean(pkg.collected_by_name);

    /* Whether the importer may see a photo of their own carton. Default off: a
       courier label or a pallet carrying other people's marks is not something to
       publish by accident, so sharing is a deliberate act, photo by photo. */
    const togglePhotoVisibility = (attachmentId, next) => {
        setBusyPhoto(attachmentId);
        router.patch(route('packages.attachments.visibility', [pkg.id, attachmentId]), { customer_visible: next }, {
            preserveScroll: true,
            onFinish: () => setBusyPhoto(null),
        });
    };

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

    const recordCollection = event => {
        event.preventDefault();
        router.post(route('packages.collect', pkg.id), {
            collected_by_name: collector.name,
            collected_by_phone: collector.phone,
            collected_by_relation: collector.relation,
        }, {
            preserveScroll: true,
            onSuccess: () => { setCollecting(false); setCollector({ name: '', phone: '', relation: '' }); },
        });
    };

    return (
        <OperationsLayout>
            <Head title={pkg.internal_package_id} />
            <PageHeading
                eyebrow={tu("Package details")}
                title={pkg.internal_package_id}
                description={pkg.courier_tracking_number}
                actions={
                    <div className="row-actions">
                        {canManage && (
                            <>
                                <PrintLink href={route('documents.label', pkg.id)} icon={Tag}>{tu("Print carton label")}</PrintLink>
                                <PdfLink href={route('documents.label.pdf', pkg.id)}>{tu("Download PDF")}</PdfLink>
                            </>
                        )}
                        {canManage && (
                            <button type="button" className="btn btn-secondary" onClick={() => setEditing(value => !value)}>
                                {editing ? <X size={17} /> : <Pencil size={17} />} {editing ? tu("Cancel") : tu("Add or edit details")}
                            </button>
                        )}
                        <Link className="btn btn-secondary" href={route('packages.index')}><ArrowLeft size={17} />{tu("Back")}</Link>
                    </div>
                }
            />

            {/* Who collected the goods. The proof of delivery prints this, so a
                handover that is not recorded here cannot be printed later. */}
            {(collected || canCollect) && (
                <div className="panel" style={{ marginBottom: 16 }}>
                    <div className="panel-head border-head">
                        <div>
                            <h2>{tu("Collection")}</h2>
                            <p>{tu("Who took the goods, and when. This is what the proof of delivery prints.")}</p>
                        </div>
                    </div>
                    <div style={{ padding: '14px 19px' }}>
                        {collected ? (
                            <div className="row-actions" style={{ alignItems: 'baseline', gap: 14 }}>
                                <div>
                                    <div className="eyebrow">{tu("Collected by")}</div>
                                    <strong>{pkg.collected_by_name}</strong>
                                    {pkg.collected_by_relation ? <span className="muted"> · {pkg.collected_by_relation}</span> : null}
                                </div>
                                <div>
                                    <div className="eyebrow">{tu("Contact")}</div>
                                    <span>{pkg.collected_by_phone}</span>
                                </div>
                                <div>
                                    <div className="eyebrow">{tu("Collected at")}</div>
                                    <span>{pkg.collected_at ? new Date(pkg.collected_at).toLocaleString() : '—'}</span>
                                </div>
                            </div>
                        ) : collecting ? (
                            <form onSubmit={recordCollection} className="row-actions" style={{ flexWrap: 'wrap', gap: 10 }}>
                                {(collectionError) && (
                                    <p className="bulk-error" role="alert" style={{ width: '100%' }}>
                                        {collectionError}
                                    </p>
                                )}
                                <FormField label={tu("Collected by — name")}>
                                    <input value={collector.name} onChange={e => setCollector(c => ({ ...c, name: e.target.value }))} required />
                                </FormField>
                                <FormField label={tu("Phone")}>
                                    <input value={collector.phone} onChange={e => setCollector(c => ({ ...c, phone: e.target.value }))} inputMode="tel" required />
                                </FormField>
                                <FormField label={tu("Relation (optional)")}>
                                    <input value={collector.relation} onChange={e => setCollector(c => ({ ...c, relation: e.target.value }))} placeholder={tu("Wife, driver, staff…")} />
                                </FormField>
                                <div className="row-actions">
                                    <button type="submit" className="btn btn-primary"><UserCheck size={17} />{' '}{tu("Record collection")}</button>
                                    <button type="button" className="btn btn-secondary" onClick={() => setCollecting(false)}>{tu("Cancel")}</button>
                                </div>
                            </form>
                        ) : (
                            <button type="button" className="btn btn-primary" onClick={() => setCollecting(true)}><UserCheck size={17} />{' '}{tu("Mark as collected")}</button>
                        )}
                    </div>
                </div>
            )}

            {/* Packing-list receipts arrive with numbers only — flag what is
                still missing so staff know to come back and finish it. */}
            {!detailsComplete && (
                <div className="panel detail-incomplete">
                    <strong>{tu("Physical details not recorded yet")}</strong>
                    <p>{tu("This package was received from a packing list. Add its weight, measurements and shelf location when the carton has been inspected.")}</p>
                    {canManage && !editing && <button type="button" className="btn btn-primary" onClick={() => setEditing(true)}><Pencil size={16} />{' '}{tu("Record details now")}</button>}
                </div>
            )}

            {canManage && !pkg.customer && (
                <form className="panel assign-panel" onSubmit={assign}>
                    <div className="panel-head border-head">
                        <div>
                            <h2>{tu("Match this package to its importer")}</h2>
                            <p>{tu("No importer registered this tracking number. Read the shipping mark on the carton and attach it to the right customer — they'll be notified it was received.")}</p>
                        </div>
                    </div>
                    <div className="form-grid">
                        <FormField label={tu("Shipping mark on the carton")} error={assignForm.errors.shipping_mark}>
                            <input value={assignForm.data.shipping_mark} onChange={event => assignForm.setData('shipping_mark', event.target.value)} placeholder="e.g. C-0042" />
                        </FormField>
                        <FormField label={tu("Importer")} required error={assignForm.errors.customer_id}>
                            <ImporterPicker
                                id="show-assign-importer"
                                importers={customers}
                                value={assignForm.data.customer_id}
                                onChange={id => assignForm.setData('customer_id', id)}
                            />
                        </FormField>
                    </div>
                    {suggested && (
                        <div className="assign-suggestion">
                            <UserCheck size={16} />
                            <span>{tu("Mark")}<strong>{suggested.shipping_mark || suggested.customer_code}</strong> matches <strong>{suggested.name}</strong>.</span>
                            <button type="button" className="btn btn-secondary btn-tiny" onClick={() => assignForm.setData('customer_id', String(suggested.id))}>{tu("Use")} {suggested.name}</button>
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
                        <div><h2>{tu("Package details")}</h2><p>{tu("Changes are saved to the audit trail. The status is not affected.")}</p></div>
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
                                <option value="air">{tu("Air")}</option>
                                <option value="sea">{tu("Sea")}</option>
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
                                <option value="unverified">{tu("Not inspected yet")}</option>
                                <option value="good">{tu("Good condition")}</option>
                                <option value="damaged">{tu("Damaged")}</option>
                                <option value="incomplete">{tu("Incomplete")}</option>
                                <option value="prohibited_hold">{tu("Prohibited / hold")}</option>
                            </select>
                        </FormField>
                        <FormField label={tu("Warehouse")} error={form.errors.warehouse_id}>
                            <select value={form.data.warehouse_id} onChange={event => form.setData('warehouse_id', event.target.value)}>
                                <option value="">{tu("Not received")}</option>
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
                            <CheckCircle2 size={17} /> {form.processing ? tu("Saving…") : tu("Save details")}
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
                            <div key={att.id} style={{border:'1px solid #E4DDD1', borderRadius:10, overflow:'hidden', width:180}}>
                                <a href={att.url} target="_blank" rel="noopener noreferrer">
                                    <img src={att.url} alt={att.original_name} style={{width:'100%', height:180, objectFit:'cover', background:'#F0ECE3'}} />
                                </a>
                                <div style={{padding:8, fontSize: 14.5, lineHeight:1.4}}>
                                    <strong style={{display:'block', fontSize: 15}}>{att.type === 'label' ? tu('Courier label') : (att.type === 'cargo_detail' ? tu('Cargo photo') : att.type)}</strong>
                                    <span style={{color:'#6F767D'}}>{new Date(att.created_at).toLocaleString()}</span><br/>
                                    <span style={{color:'#6F767D'}}>{att.original_name}</span>
                                    {/* Photo by photo: does the importer get to see this? */}
                                    <button
                                        type="button"
                                        onClick={() => togglePhotoVisibility(att.id, !att.customer_visible)}
                                        disabled={busyPhoto === att.id}
                                        className={att.customer_visible ? 'photo-share is-shared' : 'photo-share'}
                                        title={att.customer_visible
                                            ? tu('The importer can see this photo. Tap to hide it again.')
                                            : tu('Share this photo with the importer in their portal.')}
                                    >
                                        {busyPhoto === att.id
                                            ? tu('Saving…')
                                            : att.customer_visible ? tu('Importer can see it') : tu('Share with importer')}
                                    </button>
                                </div>
                            </div>
                        ))}
                        {pkg.attachments.filter(a=>a.type!=='label' && !a.path?.includes('package-labels')).length > 0 && (
                            <div style={{width:'100%', marginTop:8}}>
                                <h4 style={{fontSize: 15, color:'#6F767D', marginBottom:6}}>{tu('Other attachments')}</h4>
                                <div style={{display:'flex', gap:8, flexWrap:'wrap'}}>
                                    {pkg.attachments.filter(a=>a.type!=='label' && !a.path?.includes('package-labels')).map(att=>(
                                        <a key={att.id} href={att.url} target="_blank" rel="noopener noreferrer" style={{fontSize: 14.5, border:'1px solid #E4DDD1', borderRadius:6, padding:'6px 10px', background:'#f9fafb'}}>{att.original_name || att.path}</a>
                                    ))}
                                </div>
                            </div>
                        )}
                    </div>
                </section>
            )}

            {eta && (
                <div className="panel" style={{marginBottom:16, border: eta.is_delayed ? '1px solid #E3C6C2' : '1px solid #EDF1F6', background: eta.is_delayed ? '#F7E9E7' : '#f0f7ff', padding:14}}>
                    <div style={{display:'flex', gap:10, alignItems:'center', flexWrap:'wrap'}}>
                        <span style={{fontSize: 15, fontWeight:700, background: eta.is_delayed ? '#A33A32' : '#16324F', color:'#fff', borderRadius:6, padding:'4px 8px'}}>{eta.is_delayed ? tu("⚠ Delayed") : tu("AI ETA")}</span>
                        <span style={{fontSize: 16}}><strong>{eta.method?.toUpperCase()}</strong> · {eta.days_in_transit !== null ? tu(":eta_days_in_transit days in transit", { eta_days_in_transit: eta.days_in_transit }) : tu("Not yet departed")}</span>
                        <span style={{fontSize: 15, color:'#4A5560'}}>{tu("Predicted:")} {eta.avg_date}{' '}{tu("(range")}{' '}{eta.min_date} - {eta.max_date})</span>
                        {eta.is_delayed && <span style={{fontSize: 14.5, color:'#A33A32', fontWeight:600}}>{tu("Past max")}{' '}{eta.max_date}{' '}{tu("— auto alert will be sent")}</span>}
                    </div>
                    <div style={{fontSize: 14.5, color:'#6F767D', marginTop:6, display:'flex', gap:12, flexWrap:'wrap'}}>
                        {eta.departed_at && <span>{tu("Departed:")} {new Date(eta.departed_at).toLocaleDateString()}</span>}
                        <span>{tu("Confidence:")} {eta.confidence}</span>
                        {eta.source === 'historical' ? (
                            <span style={{color:'#0a8f63', fontWeight:600}}>{tu("Based on your last")}{' '}{eta.historical_count} {eta.method}{' '}{tu("shipments (avg")}{' '}{eta.historical_avg}{' '}{tu("days) — not generic")}</span>
                        ) : (
                            <span>{tu("Based on industry norms (air 5-9d, sea 32-42d) — will improve as you ship more")}</span>
                        )}
                    </div>
                </div>
            )}

            <div className="package-show-grid">
                <section className="panel package-overview-card">
                    <div className="show-status-line">
                        <PackageStatusBadge status={pkg.current_status} />
                        <MethodBadge method={pkg.shipping_method} />
                    </div>
                    <h2>{pkg.description || tu("Package")}</h2>

                    <div className="drawer-section customer-summary">
                        <Avatar name={pkg.customer?.name || 'Unidentified'} tone="violet" />
                        <span>
                            <small>{tu("Customer")}</small>
                            <strong>{pkg.customer?.name || pkg.shipping_mark || tu("Unidentified package")}</strong>
                            <em>{pkg.customer
                                ? ((pkg.current_shipping_mark || pkg.customer.shipping_mark || pkg.customer.customer_code) + ' · ' + pkg.customer.customer_code + ' · ' + (pkg.customer.phone || ''))
                                : (pkg.shipping_mark ? tu("Shipping mark — not found in system") : tu("Awaiting customer match"))}</em>
                        </span>
                    </div>

                    <div className="info-grid show-info-grid">
                        <div><span>{tu("Supplier")}</span><strong>{pkg.supplier || '—'}</strong></div>
                        <div><span>{tu("Actual weight")}</span><strong>{pkg.actual_weight ? `${pkg.actual_weight} kg` : tu("Not recorded")}</strong></div>
                        <div><span>{tu("Quantity")}</span><strong>{pkg.received_quantity || pkg.expected_quantity || '—'} {pkg.quantity_unit}</strong></div>
                        <div><span>{tu("Dimensions")}</span><strong>{pkg.length_cm ? `${pkg.length_cm} × ${pkg.width_cm} × ${pkg.height_cm} cm` : tu("Not recorded")}</strong></div>
                        <div><span>{tu("Condition")}</span><strong>{pkg.condition ? humanStatus(pkg.condition) : tu("Not inspected")}</strong></div>
                        <div><span>{tu("Warehouse")}</span><strong>{pkg.warehouse?.name || tu("Not received")}</strong></div>
                        <div><span>{tu("Storage location")}</span><strong>{pkg.warehouse_location || '—'}</strong></div>
                        <div><span>{tu("Details recorded")}</span><strong>{detailsStamp(pkg)}</strong></div>
                    </div>
                </section>

                {platformCost && (
                    /* What this parcel costs the platform. Company admins (and
                       the platform owner) only, per the owner's rule of
                       28 September 2026: "Only shipping company admin and me."
                       The numbers are the same ones the monthly statement is
                       built from — nothing here is rounded for comfort. */
                    <section className="panel" style={{ marginBottom: 16 }}>
                        <div className="panel-head border-head">
                            <div>
                                <h2>{tu("Platform cost")}</h2>
                                <p>{tu("What this package costs on the platform: its share of the shipment unit and the messages sent about it.")}</p>
                            </div>
                            <WalletCards size={19} />
                        </div>
                        <div style={{ display: 'grid', gap: 10, gridTemplateColumns: 'repeat(auto-fit, minmax(160px, 1fr))' }}>
                            <div style={{ display: 'flex', flexDirection: 'column', gap: 3 }}>
                                <span style={{ fontSize: 12, color: '#6F767D' }}>{tu("Share of the shipment unit")}</span>
                                <strong>{ghs(platformCost.unit_share)}</strong>
                                <small style={{ color: '#6F767D', fontSize: 12 }}>{ghs(platformCost.unit_rate)}{platformCost.consolidation_packages > 1 ? ` · ${tu("one unit shared by")} ${platformCost.consolidation_packages} ${tu("packages")}` : ''}</small>
                            </div>
                            <div style={{ display: 'flex', flexDirection: 'column', gap: 3 }}>
                                <span style={{ fontSize: 12, color: '#6F767D' }}>{tu("Messages about it")}</span>
                                <strong>{platformCost.sms_messages} × {ghs(platformCost.sms_unit)}</strong>
                                <small style={{ color: '#6F767D', fontSize: 12 }}>{ghs(platformCost.sms_amount)}{platformCost.free_messages > 0 ? ` · ${platformCost.free_messages} ${tu("included in the free pilot")}` : ''}</small>
                            </div>
                            <div style={{ display: 'flex', flexDirection: 'column', gap: 3 }}>
                                <span style={{ fontSize: 12, color: '#6F767D' }}>{tu("Platform cost for this package")}</span>
                                <strong>{ghs(platformCost.total)}</strong>
                                <small style={{ color: '#6F767D', fontSize: 12 }}>
                                    {platformCost.rate.rebate_percent > 0
                                        ? tu("Volume rebate −:value1% applied", { value1: platformCost.rate.rebate_percent })
                                        : tu("No rebate yet: :value1 shipments this month, :value2 earns one", { value1: platformCost.rate.shipments_this_month, value2: Object.keys(platformCost.rate.tiers || {})[0] || '' })}
                                    {platformCost.rate.provisional ? ` · ${tu("provisional until the month closes")}` : ''}
                                </small>
                            </div>
                        </div>
                    </section>
                )}

                <section className="panel package-history-card">
                    <div className="panel-head border-head">
                        <div><h2>{tu("Status history")}</h2><p>{tu("Immutable operational record")}</p></div>
                        <History size={19} />
                    </div>
                    <div className="status-timeline production-timeline">
                        {pkg.histories.map((item, index) => (
                            <div className={index === 0 ? 'current' : ''} key={item.id}>
                                <span className="timeline-node">{index === 0 ? '✓' : ''}</span>
                                <section>
                                    <strong>{humanStatus(item.new_status)}</strong>
                                    {/* The smallest text on a package screen; on a phone it was 10.5px. */}
                                    <small className="detail-timestamp">{new Date(item.created_at).toLocaleString()}</small>
                                    <em><MapPin size={13} />{item.location || tu("System")}</em>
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

/**
 * Who finished the weight and measurements, and when.
 *
 * A carton that has arrived but has not been measured says so, because the
 * person reading this page is usually the one who has to fetch the tape
 * measure. The desk is only shown when the record knows which one it was:
 * cartons measured before this was recorded keep their date and stay silent
 * about the rest.
 */
function detailsStamp(pkg) {
    if (pkg.details_completed_at) {
        const desk = pkg.details_source === 'ghana' ? tu('Ghana desk')
            : pkg.details_source === 'china' ? tu('China desk')
            : null;

        return [pkg.details_completed_by_name, new Date(pkg.details_completed_at).toLocaleDateString(), desk]
            .filter(Boolean)
            .join(' · ');
    }

    return pkg.received_at ? tu('Waiting to be measured') : '—';
}
