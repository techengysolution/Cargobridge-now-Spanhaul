import OperationsLayout from '@/Layouts/OperationsLayout';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft, CheckCircle2, Info, MapPin, Package, Pencil, Tag, UserCheck, X } from 'lucide-react';
import PrintLink from '@/Components/PrintLink';
import PdfLink from '@/Components/PdfLink';
import { Avatar, MethodBadge, PackageStatusBadge, humanStatus } from '@/Components/ProductUI';
import FormField from '@/Components/FormField';
import ImporterPicker from '@/Components/ImporterPicker';
import { useState } from 'react';
import { tu } from '@/Hooks/useI18n';

/* Action-first layout for a phone on the warehouse floor: the tracking number
   leads, the actions are one row of pills, the main step is pinned to the
   bottom of the screen, and the financial and history detail is folded away. */
const SHOW_CSS = `
.sh-page{max-width:820px;margin:0 auto;}
.sh-page.has-sticky{padding-bottom:120px;}
.sh-head{display:flex;align-items:center;gap:12px;margin:4px 0 12px;}
.sh-back{flex:0 0 auto;width:40px;height:40px;border-radius:999px;display:grid;place-items:center;background:#fff;border:1px solid #E4DDD1;color:#16324F;}
.sh-titles{min-width:0;}
.sh-track{margin:0;font-size:24px;line-height:1.2;font-weight:800;color:#16212A;overflow-wrap:anywhere;}
.sh-internal{margin:2px 0 0;font-size:13px;color:#8B96A5;}
.sh-pills{display:flex;gap:8px;overflow-x:auto;padding:2px 0 12px;scrollbar-width:none;-webkit-overflow-scrolling:touch;}
.sh-pills::-webkit-scrollbar{display:none;}
.sh-pill{flex:0 0 auto;height:40px !important;min-height:40px !important;padding:0 15px !important;border-radius:999px !important;font-size:14px !important;white-space:nowrap;}
.sh-banner{background:#EEF5FB;border:1px solid #D6E6F4;border-radius:14px;padding:12px 14px;margin-bottom:12px;}
.sh-banner.is-late{background:#F7E9E7;border-color:#E3C6C2;}
.sh-tags{display:flex;gap:8px;flex-wrap:wrap;align-items:center;}
.sh-eta{display:flex;align-items:center;gap:8px;margin-top:10px;flex-wrap:wrap;}
.sh-eta-label{font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:#4A5560;}
.sh-banner.is-late .sh-eta-label{color:#A33A32;}
.sh-eta strong{font-size:17px;color:#16212A;}
.sh-info{margin-left:auto;width:30px;height:30px;border-radius:999px;border:1px solid #C9D6E3;background:#fff;display:grid;place-items:center;color:#16324F;}
.sh-tip{margin-top:10px;padding:10px 12px;background:#fff;border-radius:10px;font-size:13px;color:#4A5560;line-height:1.5;}
.sh-tip p{margin:0 0 4px;}
.sh-tip-late{color:#A33A32;font-weight:600;}
.sh-card{padding:14px 16px;margin-bottom:12px;}
.sh-cust{display:flex;align-items:center;gap:10px;}
.sh-cust>div{min-width:0;display:flex;flex-direction:column;}
.sh-cust strong{font-size:16px;}
.sh-cust span{font-size:13px;color:#6F767D;}
.sh-cust .avatar{width:32px;height:32px;font-size:12px;flex:0 0 auto;}
.sh-desc{margin:10px 0 0;font-size:13.5px;color:#4A5560;}
.sh-grid{display:grid;grid-template-columns:1fr 1fr;gap:10px 14px;margin-top:12px;padding-top:12px;border-top:1px solid #EDE7DC;}
.sh-fact span{display:block;font-size:11.5px;color:#8B96A5;}
.sh-fact strong{display:block;font-size:14px;color:#16212A;font-weight:600;overflow-wrap:anywhere;}
.sh-stamp{margin:10px 0 0;font-size:12px;color:#8B96A5;}
.sh-collected{display:flex;gap:10px;align-items:flex-start;padding:12px 14px;margin-bottom:12px;background:#f0faf5;border-color:#d7eee4;color:#2d6a4f;}
.sh-collected>div{display:flex;flex-direction:column;gap:2px;font-size:13.5px;}
.sh-acc{margin-bottom:12px;padding:0;}
.sh-acc summary{list-style:none;cursor:pointer;min-height:52px;display:flex;align-items:center;padding:0 16px;font-weight:700;font-size:15px;color:#16212A;}
.sh-acc summary::-webkit-details-marker{display:none;}
.sh-acc summary em{margin-left:auto;font-style:normal;font-weight:600;color:#4A5560;font-size:14px;}
.sh-acc summary::after{content:"";width:8px;height:8px;border-right:2px solid #6F767D;border-bottom:2px solid #6F767D;transform:rotate(45deg);margin:0 2px 0 12px;transition:transform .15s;}
.sh-acc[open] summary::after{transform:rotate(-135deg);}
.sh-acc-body{padding:0 16px 14px;}
.sh-acc-note{margin:0 0 12px;font-size:13px;color:#6F767D;}
.sh-bar{position:fixed;left:10px;right:10px;bottom:calc(env(safe-area-inset-bottom,0px) + 16px);z-index:50;max-width:800px;margin:0 auto;}
.sh-primary{width:100%;min-height:52px;justify-content:center;font-size:16px;border-radius:14px;box-shadow:0 10px 24px rgba(22,50,79,.25);}
.sh-sheet{position:fixed;left:0;right:0;bottom:0;z-index:60;background:#fff;border-radius:18px 18px 0 0;padding:16px 16px calc(env(safe-area-inset-bottom,0px) + 20px);box-shadow:0 -10px 30px rgba(0,0,0,.18);display:flex;flex-direction:column;gap:10px;max-height:82vh;overflow:auto;}
.sh-sheet-head{display:flex;justify-content:space-between;align-items:center;}
.sh-sheet-head strong{font-size:17px;}
.sh-close{width:40px;height:40px;border-radius:999px;border:1px solid #E4DDD1;background:#fff;display:grid;place-items:center;}
@media (max-width:680px){.sh-bar{bottom:calc(env(safe-area-inset-bottom,0px) + 84px);}.sh-track{font-size:22px;}}
`;

/* "21 Nov 2026" + "26 Nov 2026" -> "21–26 Nov" */
function etaRange(min, max) {
    const a = String(min || '').split(' ');
    const b = String(max || '').split(' ');
    if (a.length === 3 && b.length === 3 && a[1] === b[1] && a[2] === b[2]) {
        return `${a[0]}–${b[0]} ${a[1]}`;
    }
    return [min, max].filter(Boolean).join(' – ');
}

/* 60.00 -> "60", 45.50 -> "45.5": short enough to stay on one line on a phone. */
function cmValue(value) {
    return String(Number(value));
}

function Fact({ label, value }) {
    return (
        <div className="sh-fact">
            <span>{label}</span>
            <strong>{value}</strong>
        </div>
    );
}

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

    const [showTip, setShowTip] = useState(false);
    const tracking = pkg.courier_tracking_number;
    const customer = pkg.customer;
    const isExpected = pkg.current_status === 'package_expected';
    const isReady = pkg.current_status === 'ready_for_collection';
    const showReceive = canManage && isExpected;
    const showCollect = canCollect && isReady && !collected;
    const stickyVisible = showReceive || showCollect;

    return (
        <OperationsLayout>
            <Head title={pkg.internal_package_id} />
            <style>{SHOW_CSS}</style>
            <div className={`sh-page${stickyVisible ? ' has-sticky' : ''}`}>
                <header className="sh-head">
                    <Link className="sh-back" href={route('packages.index')} aria-label={tu("Back to packages")}>
                        <ArrowLeft size={20} />
                    </Link>
                    <div className="sh-titles">
                        {/* The courier's number is what staff read to each other; the
                            internal ID is kept underneath for the office. */}
                        <h1 className="sh-track">{tracking || pkg.internal_package_id}</h1>
                        {tracking && <p className="sh-internal">{pkg.internal_package_id}</p>}
                    </div>
                </header>

                {canManage && (
                    <div className="sh-pills" role="toolbar" aria-label={tu("Package actions")}>
                        <PrintLink className="sh-pill" href={route('documents.label', pkg.id)} icon={Tag}>{tu("Print label")}</PrintLink>
                        <PdfLink className="sh-pill" href={route('documents.label.pdf', pkg.id)}>{tu("PDF")}</PdfLink>
                        <button type="button" className="btn btn-secondary sh-pill" aria-pressed={editing} onClick={() => setEditing(value => !value)}>
                            {editing ? <X size={16} /> : <Pencil size={16} />} {editing ? tu("Cancel") : tu("Edit")}
                        </button>
                    </div>
                )}

                <div className={`sh-banner${eta?.is_delayed ? ' is-late' : ''}`}>
                    <div className="sh-tags">
                        <MethodBadge method={pkg.shipping_method} />
                        <PackageStatusBadge status={pkg.current_status} />
                    </div>
                    {eta && (
                        <div className="sh-eta">
                            <span className="sh-eta-label">{eta.is_delayed ? tu("Delayed") : tu("ETA")}</span>
                            <strong>{etaRange(eta.min_date, eta.max_date)}</strong>
                            <button
                                type="button"
                                className="sh-info"
                                aria-label={tu("How this ETA is worked out")}
                                aria-expanded={showTip}
                                onClick={() => setShowTip(value => !value)}
                            >
                                <Info size={15} />
                            </button>
                        </div>
                    )}
                    {eta && showTip && (
                        <div className="sh-tip" role="note">
                            <p>{tu("Predicted:")} {eta.avg_date} ({eta.min_date} – {eta.max_date})</p>
                            <p>
                                {eta.days_in_transit !== null ? tu(":eta_days_in_transit days in transit", { eta_days_in_transit: eta.days_in_transit }) : tu("Not yet departed")}
                                {eta.departed_at ? ` · ${tu("Departed:")} ${new Date(eta.departed_at).toLocaleDateString()}` : ''}
                            </p>
                            <p>{tu("Confidence:")} {eta.confidence}</p>
                            <p>
                                {eta.source === 'historical'
                                    ? `${tu("Based on your last")} ${eta.historical_count} ${eta.method} ${tu("shipments (avg")} ${eta.historical_avg} ${tu("days) — not generic")}`
                                    : tu("Based on industry norms (air 7-12d, sea 45-50d) — will improve as you ship more")}
                            </p>
                            {eta.is_delayed && (
                                <p className="sh-tip-late">{tu("Past max")} {eta.max_date} {tu("— auto alert will be sent")}</p>
                            )}
                        </div>
                    )}
                </div>

                {collected && (
                    <section className="panel sh-collected">
                        <UserCheck size={18} />
                        <div>
                            <strong>{tu("Collected by")} {pkg.collected_by_name}{pkg.collected_by_relation ? ` · ${pkg.collected_by_relation}` : ''}</strong>
                            <span>{pkg.collected_by_phone} · {pkg.collected_at ? new Date(pkg.collected_at).toLocaleString() : '—'}</span>
                        </div>
                    </section>
                )}

                <section className="panel sh-card">
                    <div className="sh-cust">
                        <Avatar name={customer?.name || 'Unidentified'} tone="violet" size="sm" />
                        <div>
                            <strong>{customer?.name || pkg.shipping_mark || tu("Unidentified package")}</strong>
                            <span>
                                {customer
                                    ? [customer.customer_code, customer.phone].filter(Boolean).join(' · ')
                                    : (pkg.shipping_mark ? tu("Shipping mark — not found in system") : tu("Awaiting customer match"))}
                            </span>
                        </div>
                    </div>
                    {(pkg.description || pkg.supplier) && (
                        <p className="sh-desc">{[pkg.description, pkg.supplier].filter(Boolean).join(' · ')}</p>
                    )}
                    <div className="sh-grid">
                        <Fact label={tu("Weight")} value={pkg.actual_weight ? `${pkg.actual_weight} kg` : tu("Not recorded")} />
                        <Fact label={tu("Dimensions")} value={pkg.length_cm ? `${cmValue(pkg.length_cm)} × ${cmValue(pkg.width_cm)} × ${cmValue(pkg.height_cm)} cm` : tu("Not recorded")} />
                        <Fact label={tu("Quantity")} value={`${pkg.received_quantity || pkg.expected_quantity || '—'} ${pkg.quantity_unit || ''}`} />
                        <Fact label={tu("Condition")} value={pkg.condition ? humanStatus(pkg.condition) : tu("Not inspected")} />
                        <Fact label={tu("Location")} value={pkg.warehouse_location || '—'} />
                        <Fact label={tu("Warehouse")} value={pkg.warehouse?.name || tu("Not received")} />
                    </div>
                    <p className="sh-stamp">{tu("Details recorded")}: {detailsStamp(pkg)}</p>
                </section>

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
                                <option value="wet">{tu("Wet")}</option>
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
                        <div><h2>{tu("Reference photos")}</h2><p>{tu("Courier label scans saved at receive — proof and importer notifications")}</p></div>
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

            {platformCost && (
                /* What this parcel costs the platform. Company admins and the
                   platform owner only; folded away so warehouse staff are not
                   looking at money while they receive cartons. */
                <details className="panel sh-acc">
                    <summary>
                        <span>{tu("Platform cost")}</span>
                        <em>{ghs(platformCost.total)}</em>
                    </summary>
                    <div className="sh-acc-body">
                        <p className="sh-acc-note">{tu("What this package costs on the platform: its share of the shipment unit and the messages sent about it.")}</p>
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
                    </div>
                </details>
            )}

            <details className="panel sh-acc">
                <summary>
                    <span>{tu("Status history")}</span>
                    <em>{pkg.histories.length}</em>
                </summary>
                <div className="sh-acc-body">
                    <div className="status-timeline production-timeline">
                        {pkg.histories.map((item, index) => (
                            <div className={index === 0 ? 'current' : ''} key={item.id}>
                                <span className="timeline-node">{index === 0 ? '✓' : ''}</span>
                                <section>
                                    <strong>{humanStatus(item.new_status)}</strong>
                                    <small className="detail-timestamp">{new Date(item.created_at).toLocaleString()}</small>
                                    <em><MapPin size={13} />{item.location || tu("System")}</em>
                                    {item.note && <p>{tu(item.note)}</p>}
                                </section>
                            </div>
                        ))}
                    </div>
                </div>
            </details>

            {collecting && (
                <form className="sh-sheet" onSubmit={recordCollection} aria-label={tu("Record collection")}>
                    <div className="sh-sheet-head">
                        <strong>{tu("Who took the goods?")}</strong>
                        <button type="button" className="sh-close" aria-label={tu("Close")} onClick={() => setCollecting(false)}><X size={18} /></button>
                    </div>
                    {collectionError && <p className="bulk-error" role="alert">{collectionError}</p>}
                    <FormField label={tu("Collected by — name")}>
                        <input value={collector.name} onChange={e => setCollector(c => ({ ...c, name: e.target.value }))} required />
                    </FormField>
                    <FormField label={tu("Phone")}>
                        <input value={collector.phone} onChange={e => setCollector(c => ({ ...c, phone: e.target.value }))} inputMode="tel" required />
                    </FormField>
                    <FormField label={tu("Relation (optional)")}>
                        <input value={collector.relation} onChange={e => setCollector(c => ({ ...c, relation: e.target.value }))} placeholder={tu("Wife, driver, staff…")} />
                    </FormField>
                    <button type="submit" className="btn btn-primary sh-primary"><UserCheck size={17} /> {tu("Record collection")}</button>
                </form>
            )}

            {!collecting && showReceive && (
                <div className="sh-bar">
                    <Link className="btn btn-primary sh-primary" href={route('receive.index', tracking ? { tracking } : {})}>
                        <Package size={18} /> {tu("Receive package")}
                    </Link>
                </div>
            )}

            {!collecting && showCollect && (
                <div className="sh-bar">
                    <button type="button" className="btn btn-primary sh-primary" onClick={() => setCollecting(true)}>
                        <UserCheck size={18} /> {tu("Mark as collected")}
                    </button>
                </div>
            )}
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
