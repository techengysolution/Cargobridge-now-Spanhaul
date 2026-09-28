import OperationsLayout from '@/Layouts/OperationsLayout';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Boxes, Download, Filter, Link2, MoreHorizontal, Pencil, Plane, Plus, Search, UserCheck, X } from 'lucide-react';
import { Avatar, MethodBadge, PackageStatusBadge, packageStatusLabel, PageHeading, StatusBadge } from '@/Components/ProductUI';
import FormField from '@/Components/FormField';
import ImporterPicker from '@/Components/ImporterPicker';
import React, { useEffect, useState } from 'react';

const PACKAGE_STATUSES = [
    'package_expected', 'received_verified_china', 'loaded_for_shipment', 'departed_china',
    'in_transit', 'arrived_ghana', 'customs_clearance', 'ready_for_collection', 'delivered',
];
const EXCEPTION_STATUSES = ['unidentified_package', 'discrepancy_reported', 'damaged_package'];
const BULK_STATUS_OPTIONS = [
    ['received_verified_china', 'Received & verified'],
    ['loaded_for_shipment', 'Loaded'],
    ['departed_china', 'Departed China'],
    ['in_transit', 'In transit / shipped'],
    ['arrived_ghana', 'Arrived Ghana'],
    ['customs_clearance', 'Customs clearance'],
    ['ready_for_collection', 'Ready for collection'],
    /* "Collected" is the screen's word for the delivered status: the goods
       have left the counter. The database keeps `delivered`. */
    ['delivered', 'Collected'],
];
const CHINA_BULK_STATUSES = new Set(['received_verified_china', 'loaded_for_shipment', 'departed_china', 'in_transit']);

const dateOnly = value => (value ? new Date(value).toLocaleDateString() : '—');

export default function Index({ packages, filters, awaitingOwner = 0, tabCounts = {}, customers = [], batches = [] }) {
    const { auth, errors = {} } = usePage().props;
    const role = auth.user?.role;
    const canManage = role === 'company_admin' || role === 'china_warehouse';
    const [search, setSearch] = useState(filters.search || '');
    const [menuId, setMenuId] = useState(null);
    const [menuPos, setMenuPos] = useState({ x: 0, y: 0 });
    const [assignFor, setAssignFor] = useState(null);
    const [detailsFor, setDetailsFor] = useState(null);
    const [selected, setSelected] = useState([]);
    const [bulkStatus, setBulkStatus] = useState('loaded_for_shipment');
    /* Collection records WHO took the goods, because the proof of delivery
       prints it. The fields only exist for the "Collected" option — every
       other status has nobody at the counter. */
    const [collector, setCollector] = useState({ name: '', phone: '', relation: '' });
    const [bulkBatch, setBulkBatch] = useState('');
    const [bulkCustomer, setBulkCustomer] = useState('');
    const [newShipment, setNewShipment] = useState(false);
    const [allMatching, setAllMatching] = useState(false);
    const lastIndex = React.useRef(null);
    const [copied, setCopied] = useState(null);

    // Close the row menu on any outside click / escape.
    useEffect(() => {
        const close = () => setMenuId(null);
        const key = event => { if (event.key === 'Escape') setMenuId(null); };
        window.addEventListener('click', close);
        window.addEventListener('keydown', key);
        return () => { window.removeEventListener('click', close); window.removeEventListener('keydown', key); };
    }, []);

    const submit = event => { event.preventDefault(); router.get(route('packages.index'), { ...filters, search }, { preserveState: true, replace: true }); };

    const openMenu = (event, id) => {
        event.preventDefault(); event.stopPropagation();
        setMenuPos({
            x: Math.min(event.clientX, window.innerWidth - 230),
            y: Math.min(event.clientY + 4, window.innerHeight - 280),
        });
        setMenuId(current => current === id ? null : id);
    };

    const copyLink = pkg => {
        const url = `${route('tracking.home').replace(/\/$/, '')}/?q=${encodeURIComponent(pkg.courier_tracking_number || pkg.internal_package_id)}`;
        const done = () => { setCopied(pkg.id); setTimeout(() => setCopied(null), 1600); setMenuId(null); };
        if (navigator.clipboard?.writeText) navigator.clipboard.writeText(url).then(done).catch(done);
        else done();
    };

    const idsOnPage = packages.data.map(pkg => pkg.id);
    const allOnPage = idsOnPage.length > 0 && idsOnPage.every(id => selected.includes(id));
    const toggle = (id, index, shiftKey) => {
        if (shiftKey && lastIndex.current !== null) {
            const [a, b] = [lastIndex.current, index].sort((x, y) => x - y);
            const range = idsOnPage.slice(a, b + 1);
            setSelected(current => [...new Set([...current, ...range])]);
        } else {
            setSelected(current => current.includes(id) ? current.filter(x => x !== id) : [...current, id]);
        }
        lastIndex.current = index;
        setAllMatching(false);
    };
    const toggleAll = () => setSelected(allOnPage ? selected.filter(id => !idsOnPage.includes(id)) : [...new Set([...selected, ...idsOnPage])]);
    const runBulk = (action, extra = {}) => {
        const payload = allMatching
            ? { all_matching: true, f_search: filters.search || '', f_status: filters.status || '', f_method: filters.method || '', f_awaiting: filters.awaiting_owner ? 1 : 0, action, ...extra }
            : { ids: selected, action, ...extra };
        router.post(route('packages.bulk'), payload, { onSuccess: () => { setSelected([]); setAllMatching(false); } });
    };
    const selectedCount = allMatching ? packages.total : selected.length;
    const collecting = bulkStatus === 'delivered';
    const collectorMissing = collecting && (!collector.name.trim() || !collector.phone.trim());
    const applyStatus = () => runBulk('status', collecting
        ? { status: bulkStatus, collected_by_name: collector.name, collected_by_phone: collector.phone, collected_by_relation: collector.relation }
        : { status: bulkStatus });
    const exportUrl = route('packages.export', {
        search: filters.search || undefined,
        status: filters.status || undefined,
        method: filters.method || undefined,
        awaiting_owner: filters.awaiting_owner ? 1 : undefined,
        from: filters.from || undefined,
        to: filters.to || undefined,
    });

    return (
        <OperationsLayout>
            <Head title={tu("Packages")} />
            <PageHeading
                eyebrow={tu("Inventory")}
                title={tu("Packages")}
                description={tu("Search, filter and manage every registered item.")}
                actions={<a className="btn btn-secondary package-export-desktop" href={exportUrl}><Download size={17} />{tu("Export CSV")}</a>}
            />

            <div className="panel list-panel">
                <div className="list-tabs">
                    <div className="tab-row">
                        <Link className={!filters.status && !filters.awaiting_owner ? 'active' : ''} href={route('packages.index')}>{tu("All packages")}<b>{tabCounts.all ?? 0}</b></Link>
                        <Link className={filters.status === 'package_expected' ? 'active' : ''} href={route('packages.index', { status: 'package_expected' })}>{t('statuses.package_expected', null, 'Expected')}<b>{tabCounts.package_expected ?? 0}</b></Link>
                        <Link className={filters.status === 'received_verified_china' ? 'active' : ''} href={route('packages.index', { status: 'received_verified_china' })}>{t('statuses.received_verified_china', null, 'Received')}<b>{tabCounts.received_verified_china ?? 0}</b></Link>
                        <Link className={filters.status === 'in_transit' ? 'active' : ''} href={route('packages.index', { status: 'in_transit' })}>{t('statuses.in_transit', null, 'In transit')}<b>{tabCounts.in_transit ?? 0}</b></Link>
                        <Link className={filters.status === 'arrived_ghana' ? 'active' : ''} href={route('packages.index', { status: 'arrived_ghana' })}>{t('statuses.arrived_ghana', null, 'Arrived Ghana')}<b>{tabCounts.arrived_ghana ?? 0}</b></Link>
                        <Link className={filters.status === 'delivered' ? 'active' : ''} href={route('packages.index', { status: 'delivered' })}>{packageStatusLabel('delivered')}<b>{tabCounts.delivered ?? 0}</b></Link>
                        <Link className={filters.awaiting_owner ? 'active' : ''} href={route('packages.index', { awaiting_owner: 1 })}>{tu("Awaiting owner")}<b>{awaitingOwner}</b></Link>
                    </div>
                    <div className="list-tools">
                        <form className="table-search" onSubmit={submit} role="search"><Search size={17} /><input aria-label={tu("Search packages")} value={search} onChange={event => setSearch(event.target.value)} placeholder={tu("Search packages")} /></form>
                        <a className="btn btn-secondary package-export-mobile" href={exportUrl} aria-label={tu("Export filtered packages as CSV")} title={tu("Export CSV")}><Download size={17} /><span>{tu("Export CSV")}</span></a>
                    </div>
                </div>

                <form className="filter-bar" onSubmit={event => event.preventDefault()}>
                    <select value={filters.status || ''} aria-label={tu("Filter by status")}
                        onChange={event => router.get(route('packages.index'), { ...filters, status: event.target.value || undefined, page: undefined }, { preserveState: true })}>
                        <option value="">{tu("Every status")}</option>
                        {PACKAGE_STATUSES.map(status => <option key={status} value={status}>{packageStatusLabel(status)}</option>)}
                        {EXCEPTION_STATUSES.map(status => <option key={status} value={status}>{t(`statuses.${status}`, null, status.replaceAll('_', ' '))}</option>)}
                    </select>
                    <select value={filters.method || ''} aria-label={tu("Filter by method")}
                        onChange={event => router.get(route('packages.index'), { ...filters, method: event.target.value || undefined, page: undefined }, { preserveState: true })}>
                        <option value="">{tu("Air and sea")}</option>
                        <option value="air">{tu("Air only")}</option>
                        <option value="sea">{tu("Sea only")}</option>
                    </select>
                    <label className="filter-date">{tu("Registered from")}<input type="date" value={filters.from || ''}
                            onChange={event => router.get(route('packages.index'), { ...filters, from: event.target.value || undefined, page: undefined }, { preserveState: true })} />
                    </label>
                    <label className="filter-date">{tu("to")}<input type="date" value={filters.to || ''}
                            onChange={event => router.get(route('packages.index'), { ...filters, to: event.target.value || undefined, page: undefined }, { preserveState: true })} />
                    </label>
                    {(filters.status || filters.method || filters.from || filters.to) && (
                        <button type="button" className="filter-chip" onClick={() => router.get(route('packages.index'), { search: filters.search || undefined })}>{tu("Clear filters")}</button>
                    )}
                </form>

                <div className="active-filter-line"><span>{packages.total} results</span></div>

                {canManage && selected.length > 0 && (
                    <div className="bulk-bar">
                        <strong>{allMatching ? tu("All :value1 matching", { value1: packages.total }) : tu(":value1 selected", { value1: selected.length })}</strong>
                        {!allMatching && packages.total > idsOnPage.length && <button type="button" className="btn btn-secondary btn-tiny" onClick={() => setAllMatching(true)}>{tu("Select all")} {packages.total} matching</button>}
                        {allMatching && <button type="button" className="btn btn-secondary btn-tiny" onClick={() => setAllMatching(false)}>{tu("Back to ticked only")}</button>}
                        <span className="bulk-sep" />
                        <select value={bulkStatus} onChange={event => setBulkStatus(event.target.value)} aria-label={tu("New status")}>
                            {BULK_STATUS_OPTIONS
                                .filter(([status]) => role !== 'china_warehouse' || CHINA_BULK_STATUSES.has(status))
                                .map(([status, label]) => <option key={status} value={status}>{label}</option>)}
                        </select>
                        <button
                            type="button"
                            className="btn btn-primary btn-tiny"
                            disabled={collectorMissing}
                            title={collectorMissing ? tu("Name and phone of the person collecting are required") : undefined}
                            onClick={applyStatus}
                        >{tu("Apply status")}</button>
                        {collecting && (
                            <>
                                <input
                                    className="bulk-input"
                                    value={collector.name}
                                    onChange={event => setCollector(current => ({ ...current, name: event.target.value }))}
                                    placeholder={tu("Collected by — name")}
                                    aria-label={tu("Collected by — name")}
                                    required
                                />
                                <input
                                    className="bulk-input"
                                    value={collector.phone}
                                    onChange={event => setCollector(current => ({ ...current, phone: event.target.value }))}
                                    placeholder={tu("Phone")}
                                    aria-label={tu("Collector phone")}
                                    inputMode="tel"
                                    required
                                />
                                <input
                                    className="bulk-input"
                                    value={collector.relation}
                                    onChange={event => setCollector(current => ({ ...current, relation: event.target.value }))}
                                    placeholder={tu("Relation (optional)")}
                                    aria-label={tu("Relation to the importer")}
                                />
                            </>
                        )}
                        <span className="bulk-sep" />
                        <select value={bulkBatch} onChange={event => setBulkBatch(event.target.value)} aria-label={tu("Shipment")}>
                            <option value="">{tu("Add to shipment…")}</option>
                            {batches.map(b => <option key={b.id} value={b.id}>{b.reference}</option>)}
                        </select>
                        <button type="button" className="btn btn-secondary btn-tiny" disabled={!bulkBatch} onClick={() => runBulk('assign_batch', { shipment_batch_id: bulkBatch })}>{tu("Add selected")}</button>
                        <span className="bulk-sep" />
                        <div style={{minWidth: 240, flex: '1 1 240px'}}>
                            <ImporterPicker
                                id="bulk-importer"
                                importers={customers}
                                value={bulkCustomer}
                                onChange={setBulkCustomer}
                                placeholder={tu("Assign to importer…")}
                            />
                        </div>
                        <button type="button" className="btn btn-secondary btn-tiny" disabled={!bulkCustomer} onClick={() => runBulk('assign_customer', { customer_id: bulkCustomer })}>{tu("Assign selected")}</button>
                        <button type="button" className="btn btn-secondary btn-tiny" onClick={() => setNewShipment(true)}><Plane size={14} />{tu("New shipment from selected")}</button>
                        <button type="button" className="btn btn-secondary btn-tiny" title={tu("Group one importer’s packages into a single CBM charge")} onClick={() => router.post(route('consolidations.store'), { ids: selected })}><Boxes size={14} />{tu("Group as one")}</button>
                        <button type="button" className="btn btn-secondary btn-tiny" onClick={() => setSelected([])}>{tu("Clear")}</button>
                    </div>
                )}
                {(errors.ids || errors.shipment_batch_id || errors.shipping_method || errors.collected_by_name || errors.collected_by_phone) && (
                    <p className="bulk-error" role="alert">{errors.ids || errors.shipment_batch_id || errors.shipping_method || errors.collected_by_name || errors.collected_by_phone}</p>
                )}

                <div className="table-wrap">
                    <table className="data-table package-table">
                        <thead><tr>{canManage && <th className="sel-col"><input type="checkbox" aria-label={tu("Select all on page")} checked={allOnPage} onChange={toggleAll} /></th>}<th>{tu("Package")}</th><th>{tu("Customer")}</th><th>{tu("Description")}</th><th>{tu("Method")}</th><th>{tu("Status")}</th><th>{tu("Registered")}</th><th>{tu("Received")}</th><th>{tu("Weight")}</th><th>{tu("Location")}</th><th /></tr></thead>
                        <tbody>
                            {packages.data.map((pkg, i) => (
                                <tr key={pkg.id} onContextMenu={event => openMenu(event, pkg.id)} className={selected.includes(pkg.id) ? 'row-selected' : ''}>
                                    {canManage && <td className="sel-col"><input type="checkbox" aria-label={tu("Select :value1", { value1: pkg.internal_package_id })} checked={allMatching || selected.includes(pkg.id)} onChange={event => toggle(pkg.id, i, event.nativeEvent.shiftKey)} /></td>}
                                    <td><div className="primary-cell"><strong>{pkg.courier_tracking_number || pkg.internal_package_id}</strong><span>{pkg.courier_tracking_number ? pkg.internal_package_id : tu("No tracking number yet")}</span></div></td>
                                    <td>
                                        <div className="person-cell">
                                            <Avatar name={pkg.customer?.name || pkg.shipping_mark || 'Unidentified'} tone={i % 2 ? 'blue' : 'violet'} size="sm" />
                                            <span>
                                                <strong>{pkg.customer?.name || pkg.shipping_mark || tu("Unidentified")}</strong>
                                                <small>{pkg.customer ? `${pkg.current_shipping_mark || pkg.customer.shipping_mark || pkg.customer.customer_code} · ${pkg.customer.customer_code}` : (pkg.shipping_mark ? tu("Shipping mark — not in system") : tu("No mark"))}</small>
                                            </span>
                                            {!pkg.customer && <span className={`needs-owner${pkg.shipping_mark ? ' not-in-system' : ''}`}>{pkg.shipping_mark ? tu("Not in system") : tu("Needs owner")}</span>}
                                        </div>
                                    </td>
                                    <td>{pkg.description || '—'}</td>
                                    <td><MethodBadge method={pkg.shipping_method} /></td>
                                    <td><PackageStatusBadge status={pkg.current_status} /></td>
                                    <td className="muted-cell">{dateOnly(pkg.created_at)}</td>
                                    <td className="muted-cell">{dateOnly(pkg.received_at)}</td>
                                    <td>{pkg.actual_weight ? `${pkg.actual_weight} kg` : '—'}</td>
                                    <td className="muted-cell">{pkg.warehouse_location || pkg.warehouse?.name || '—'}</td>
                                    <td>
                                        <div className="row-menu-wrap">
                                            <button type="button" className="icon-btn" aria-label={tu("Package actions")} onClick={event => openMenu(event, pkg.id)}><MoreHorizontal size={17} /></button>
                                            {menuId === pkg.id && (
                                                <div className="row-menu" style={{ top: menuPos.y, left: menuPos.x }} onClick={event => event.stopPropagation()}>
                                                    {canManage && <button type="button" onClick={() => { setAssignFor(pkg); setMenuId(null); }}><UserCheck size={15} />{pkg.customer ? tu("Change importer") : tu("Match to importer")}</button>}
                                                    {canManage && <button type="button" onClick={() => { setDetailsFor(pkg); setMenuId(null); }}><Pencil size={15} />{tu("Record details & note")}</button>}
                                                    <button type="button" onClick={() => copyLink(pkg)}><Link2 size={15} />{copied === pkg.id ? tu("Link copied") : tu("Copy tracking link")}</button>
                                                    <button type="button" onClick={() => router.visit(route('packages.show', pkg.id))}><MoreHorizontal size={15} />{tu("Full page")}</button>
                                                </div>
                                            )}
                                        </div>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                    {!packages.data.length && <div className="empty-state"><Search size={30} /><h3>{tu("No packages found")}</h3><p>{tu("Register a package or try another search.")}</p></div>}
                </div>

                <div className="mobile-card-list" style={{ gap: 6 }}>
                    {packages.data.map((pkg, i) => (
                        <div key={pkg.id} className={`mobile-card ${selected.includes(pkg.id) ? 'row-selected' : ''}`} style={{ borderColor: selected.includes(pkg.id) ? '#16324F' : '#E4DDD1', padding: '8px 10px', gap: 4, borderRadius: 10 }} onClick={() => router.visit(route('packages.show', pkg.id))}>
                            <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 6 }}>
                                <div style={{ display: 'flex', gap: 6, alignItems: 'center', flex: 1, minWidth: 0 }}>
                                    {canManage && <input type="checkbox" aria-label={tu("Select :value1", { value1: pkg.internal_package_id })} checked={allMatching || selected.includes(pkg.id)} onChange={event => { event.stopPropagation(); toggle(pkg.id, i, event.nativeEvent.shiftKey); }} onClick={e => e.stopPropagation()} style={{ width: 16, height: 16, accentColor: '#16324F', flex: '0 0 16px' }} />}
                                    <strong style={{ fontSize: 15, color: '#16212A', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap', lineHeight: 1 }}>{pkg.courier_tracking_number || pkg.internal_package_id}</strong>
                                    <span style={{ fontSize: 13, color: '#8B9299', whiteSpace: 'nowrap' }}>{pkg.actual_weight ? `${pkg.actual_weight}kg` : ''}</span>
                                </div>
                                <div style={{ display: 'flex', alignItems: 'center', gap: 4, flexShrink: 0 }}>
                                    <MethodBadge method={pkg.shipping_method} />
                                    <PackageStatusBadge status={pkg.current_status} />
                                </div>
                            </div>
                            <div style={{ display: 'flex', alignItems: 'center', gap: 6, minWidth: 0 }}>
                                <Avatar name={pkg.customer?.name || pkg.shipping_mark || 'Unidentified'} tone={i % 2 ? 'blue' : 'violet'} size="sm" />
                                <div style={{ minWidth: 0, flex: 1, display: 'flex', gap: 4, alignItems: 'baseline', overflow: 'hidden' }}>
                                    <strong style={{ fontSize: 14.5, color: '#16212A', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{pkg.customer?.name || pkg.shipping_mark || tu("Unidentified")}</strong>
                                    <small style={{ fontSize: 12, color: '#8B9299', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{pkg.customer?.shipping_mark || pkg.shipping_mark || ''} {pkg.customer?.customer_code ? `· ${pkg.customer.customer_code}` : ''}</small>
                                </div>
                                <small style={{ fontSize: 12, color: '#8B9299', whiteSpace: 'nowrap' }}>{dateOnly(pkg.created_at)}</small>
                            </div>
                            {(pkg.description || pkg.warehouse_location) && (
                                <div style={{ fontSize: 13, color: '#6F767D', whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis', lineHeight: 1.2 }}>
                                    {pkg.description ? pkg.description.slice(0, 60) : ''}{pkg.description && pkg.warehouse_location ? ' · ' : ''}{pkg.warehouse_location || pkg.warehouse?.name || ''}
                                </div>
                            )}
                        </div>
                    ))}
                    {!packages.data.length && <div className="empty-state"><Search size={30} /><h3>{tu("No packages found")}</h3><p>{tu("Register a package or try another search.")}</p></div>}
                </div>

                <div className="pagination"><span>{tu("Showing")} {packages.from || 0}–{packages.to || 0} of {packages.total}</span><div>{packages.links.map((link, i) => <button key={i} disabled={!link.url} className={link.active ? 'active' : ''} onClick={() => link.url && router.get(link.url)} dangerouslySetInnerHTML={{ __html: link.label }} />)}</div></div>
            </div>

            {assignFor && <AssignModal pkg={assignFor} customers={customers} onClose={() => setAssignFor(null)} />}
            {detailsFor && <DetailsModal pkg={detailsFor} onClose={() => setDetailsFor(null)} />}
            {newShipment && <NewShipmentModal ids={selected} onDone={() => { setNewShipment(false); setSelected([]); }} onClose={() => setNewShipment(false)} />}
        </OperationsLayout>
    );
}

function AssignModal({ pkg, customers, onClose }) {
    const form = useForm({ customer_id: '', shipping_mark: pkg.shipping_mark || '' });

    const enteredMark = form.data.shipping_mark.trim().toLowerCase();
    const suggested = customers.find(c =>
        [c.shipping_mark, c.customer_code, c.name].some(value => value && value.toLowerCase() === enteredMark)
    );

    const submit = event => {
        event.preventDefault();
        if (suggested && !form.data.customer_id) form.setData('customer_id', String(suggested.id));
        form.post(route('packages.assign', pkg.id), { onSuccess: onClose });
    };

    return (
        <div className="modal-layer">
            <div className="modal-scrim" onClick={onClose} />
            <form className="modal" onSubmit={submit}>
                <div className="modal-head">
                    <div>
                        <span className="eyebrow">{pkg.internal_package_id}</span>
                        <h2>{pkg.customer ? tu("Change importer") : tu("Match to importer")}</h2>
                        <p>{tu("Attach this package to the importer it belongs to. They'll be notified it was received.")}</p>
                    </div>
                    <button type="button" className="icon-btn" aria-label={tu("Close dialog")} onClick={onClose}><X size={20} /></button>
                </div>
                <div className="modal-body">
                    <div className="form-grid">
                        <FormField label={tu("Shipping mark")} error={form.errors.shipping_mark}>
                            <input value={form.data.shipping_mark} onChange={event => form.setData('shipping_mark', event.target.value)} placeholder={tu("e.g. C-0042 or the name on the carton")} />
                        </FormField>
                        <FormField label={tu("Importer")} required error={form.errors.customer_id}>
                            <ImporterPicker
                                id={`assign-${pkg.id}`}
                                importers={customers}
                                value={form.data.customer_id}
                                onChange={id => form.setData('customer_id', id)}
                                autoFocus
                            />
                        </FormField>
                    </div>
                    {suggested && (
                        <div className="assign-suggestion">
                            <UserCheck size={16} />
                            <span>{tu("Mark matches")} <strong>{suggested.name}</strong>.</span>
                            <button type="button" className="btn btn-secondary btn-tiny" onClick={() => form.setData('customer_id', String(suggested.id))}>{tu("Use")} {suggested.name}</button>
                        </div>
                    )}
                </div>
                <div className="modal-footer">
                    <button type="button" className="btn btn-secondary" onClick={onClose}>{tu("Cancel")}</button>
                    <button type="submit" className="btn btn-primary" disabled={form.processing || !form.data.customer_id}><UserCheck size={17} />{tu("Assign & notify")}</button>
                </div>
            </form>
        </div>
    );
}

function DetailsModal({ pkg, onClose }) {
    const form = useForm({
        actual_weight: pkg.actual_weight || '', received_quantity: pkg.received_quantity || '',
        length_cm: pkg.length_cm || '', width_cm: pkg.width_cm || '', height_cm: pkg.height_cm || '',
        condition: pkg.condition || 'unverified', warehouse_location: pkg.warehouse_location || '',
        internal_notes: pkg.internal_notes || '',
    });
    const submit = event => { event.preventDefault(); form.put(route('packages.update', pkg.id), { onSuccess: onClose }); };

    return (
        <div className="modal-layer">
            <div className="modal-scrim" onClick={onClose} />
            <form className="modal" onSubmit={submit}>
                <div className="modal-head">
                    <div><span className="eyebrow">{pkg.internal_package_id}</span><h2>{tu("Record details & note")}</h2><p>{tu("Physical details added after receipt. Status is not changed.")}</p></div>
                    <button type="button" className="icon-btn" aria-label={tu("Close dialog")} onClick={onClose}><X size={20} /></button>
                </div>
                <div className="modal-body">
                    <div className="form-grid">
                        <FormField label={tu("Actual weight (kg)")} error={form.errors.actual_weight}><input type="number" step="0.01" value={form.data.actual_weight} onChange={e => form.setData('actual_weight', e.target.value)} /></FormField>
                        <FormField label={tu("Quantity received")} error={form.errors.received_quantity}><input type="number" min="1" value={form.data.received_quantity} onChange={e => form.setData('received_quantity', e.target.value)} /></FormField>
                        <FormField label={tu("Length (cm)")}><input type="number" step="0.1" value={form.data.length_cm} onChange={e => form.setData('length_cm', e.target.value)} /></FormField>
                        <FormField label={tu("Width (cm)")}><input type="number" step="0.1" value={form.data.width_cm} onChange={e => form.setData('width_cm', e.target.value)} /></FormField>
                        <FormField label={tu("Height (cm)")}><input type="number" step="0.1" value={form.data.height_cm} onChange={e => form.setData('height_cm', e.target.value)} /></FormField>
                        <FormField label={tu("Condition")} error={form.errors.condition}>
                            <select value={form.data.condition} onChange={e => form.setData('condition', e.target.value)}>
                                <option value="unverified">{tu("Not inspected")}</option><option value="good">{tu("Good")}</option>
                                <option value="damaged">{tu("Damaged")}</option><option value="incomplete">{tu("Incomplete")}</option>
                                <option value="prohibited_hold">{tu("Prohibited / hold")}</option>
                            </select>
                        </FormField>
                        <FormField label={tu("Storage location")} error={form.errors.warehouse_location} className="span-2"><input value={form.data.warehouse_location} onChange={e => form.setData('warehouse_location', e.target.value)} placeholder={tu("e.g. A-04")} /></FormField>
                        <FormField label={tu("Internal note")} className="span-2"><textarea value={form.data.internal_notes} onChange={e => form.setData('internal_notes', e.target.value)} /></FormField>
                    </div>
                </div>
                <div className="modal-footer"><button type="button" className="btn btn-secondary" onClick={onClose}>{tu("Cancel")}</button><button type="submit" className="btn btn-primary" disabled={form.processing}>{tu("Save details")}</button></div>
            </form>
        </div>
    );
}

function NewShipmentModal({ ids, onDone, onClose }) {
    const form = useForm({
        ids,
        reference: 'AIR-' + new Date().toISOString().slice(2, 10).replaceAll('-', '') + '-01',
        shipping_method: 'air', origin: 'Guangzhou, China', destination: 'Accra, Ghana',
        estimated_loading_at: '', estimated_departure_at: '', estimated_arrival_at: '',
    });
    const submit = event => {
        event.preventDefault();
        form.post(route('batches.storeFrom'), { onSuccess: onDone });
    };
    return (
        <div className="modal-layer">
            <div className="modal-scrim" onClick={onClose} />
            <form className="modal batch-modal" onSubmit={submit}>
                <div className="modal-head"><div><span className="eyebrow">{ids.length}{' '}{tu("received package(s)")}</span><h2>{tu("New shipment from selected")}</h2><p>{tu("The ticked packages are placed on this shipment as you create it.")}</p></div><button type="button" className="icon-btn" aria-label={tu("Close dialog")} onClick={onClose}><X size={20} /></button></div>
                <div className="modal-body">
                    <div className="method-options">
                        <button type="button" className={form.data.shipping_method === 'air' ? 'selected' : ''} onClick={() => form.setData('shipping_method', 'air')}><Plane size={21} /><span><strong>{tu("Air freight")}</strong><small>{tu("Fast consignments")}</small></span></button>
                        <button type="button" className={form.data.shipping_method === 'sea' ? 'selected' : ''} onClick={() => form.setData('shipping_method', 'sea')}><ShipIcon /><span><strong>{tu("Sea freight")}</strong><small>{tu("Container loads")}</small></span></button>
                    </div>
                    <div className="form-grid">
                        <FormField label={tu("Batch reference")} required error={form.errors.reference || form.errors.ids || form.errors.shipping_method}><input value={form.data.reference} onChange={e => form.setData('reference', e.target.value)} /></FormField>
                        <FormField label={tu("Origin")} required><input value={form.data.origin} onChange={e => form.setData('origin', e.target.value)} /></FormField>
                        <FormField label={tu("Destination")} required><input value={form.data.destination} onChange={e => form.setData('destination', e.target.value)} /></FormField>
                        <FormField label={tu("Est. arrival")}><input type="datetime-local" value={form.data.estimated_arrival_at} onChange={e => form.setData('estimated_arrival_at', e.target.value)} /></FormField>
                    </div>
                </div>
                <div className="modal-footer"><button type="button" className="btn btn-secondary" onClick={onClose}>{tu("Cancel")}</button><button type="submit" className="btn btn-primary" disabled={form.processing}>{tu("Create shipment")}</button></div>
            </form>
        </div>
    );
}
import { Ship as ShipIcon } from 'lucide-react';
import { t, tu } from '@/Hooks/useI18n';
