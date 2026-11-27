import OperationsLayout from '@/Layouts/OperationsLayout';
import FormField from '@/Components/FormField';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { createPortal } from 'react-dom';
import { Boxes, Check, FileDown, FileText, History, MoreHorizontal, Package, PackagePlus, Pencil, Plane, Plus, RefreshCw, Ship, Trash2, WalletCards, X } from 'lucide-react';
import { MethodBadge, PageHeading, PrimaryButton, SecondaryButton, StatusBadge } from '@/Components/ProductUI';
import { t, tu } from '@/Hooks/useI18n';
import { useEffect, useLayoutEffect, useRef, useState } from 'react';

/**
 * "Is this a phone?" — asked defensively.
 *
 * `window.matchMedia` is not universal: the project's own render harness runs
 * the page in an environment without it, and the first version of the card
 * layout threw there and took the whole screen down. A page must render
 * wherever it is opened; when the question cannot be answered, the table is
 * the answer, because the table is what prints and what the desk uses.
 */
function phoneViewport() {
    if (typeof window === 'undefined' || typeof window.matchMedia !== 'function') return null;
    try {
        return window.matchMedia('(max-width: 700px)');
    } catch {
        return null;
    }
}

const ALL_BATCH_STATUSES = ['draft', 'open_for_assignment', 'scheduled', 'loading', 'loaded', 'departed_china', 'in_transit', 'arrived_ghana', 'customs_clearance', 'released', 'closed'];
const CHINA_BATCH_STATUSES = ['draft', 'open_for_assignment', 'scheduled', 'loading', 'loaded', 'departed_china', 'in_transit'];
const GHANA_BATCH_STATUSES = ['in_transit', 'arrived_ghana', 'customs_clearance', 'released', 'closed'];
const CARGO_STATUSES = ['open_for_assignment', 'scheduled', 'loading'];

export default function Index({ batches, platformCosts = {} }) {
    const ghs = v => `GHS ${Number(v || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
    /* The rebate shown here is the one every package in these batches was
       costed at — monthly volume, provisional until the month closes. */
    const pageCost = (() => {
        const rows = Object.values(platformCosts);
        if (!rows.length) return null;
        return {
            total: rows.reduce((n, r) => n + Number(r.total || 0), 0),
            saved_by_rebate: rows.reduce((n, r) => n + Number(r.saved_by_rebate || 0), 0),
            saved_by_shipment: rows.reduce((n, r) => n + Number(r.saved_by_shipment || 0), 0),
            rebate_percent: rows[0].rate?.rebate_percent || 0,
        };
    })();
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
    const [statusFor, setStatusFor] = useState(null);
    const [targetStatus, setTargetStatus] = useState('loaded');
    const [correctionReason, setCorrectionReason] = useState('');
    const [trailFor, setTrailFor] = useState(null);

    /* The package picker. The owner, looking at this page on his phone: "I
       should be able to assign packages to this batch directly from this page…
       give me a list of the packages with no batches yet then I can select
       which packages I want to assign to the batch." */
    /* The owner photographed this page on his phone: the batch table is 991px
       wide inside a 330px slot, so he was reading three columns at a time and
       the date column was cut. Under 700px the same records render as cards —
       what a person needs to recognise the shipment, and the action they came
       for, without a sideways swipe. */
    const [isPhone, setIsPhone] = useState(() => phoneViewport()?.matches ?? false);

    const [pickerFor, setPickerFor] = useState(null);
    const [pickerRows, setPickerRows] = useState([]);
    const [pickerOther, setPickerOther] = useState(0);
    const [pickerTotal, setPickerTotal] = useState(0);
    const [pickerQuery, setPickerQuery] = useState('');
    const [pickerSelected, setPickerSelected] = useState([]);
    const [pickerLoading, setPickerLoading] = useState(false);
    const [pickerError, setPickerError] = useState(null);

    useEffect(() => {
        const media = phoneViewport();
        if (!media) return;
        const apply = () => setIsPhone(media.matches);
        /* addEventListener on a MediaQueryList is modern-only; the older
           addListener is still what some embedded webviews offer. */
        if (media.addEventListener) media.addEventListener('change', apply);
        else if (media.addListener) media.addListener(apply);
        return () => {
            if (media.removeEventListener) media.removeEventListener('change', apply);
            else if (media.removeListener) media.removeListener(apply);
        };
    }, []);

    useEffect(() => {
        const close = () => setMenuId(null);
        const key = e => { if (e.key === 'Escape') { setMenuId(null); } };
        window.addEventListener('click', close);
        window.addEventListener('keydown', key);
        return () => { window.removeEventListener('click', close); window.removeEventListener('keydown', key); };
    }, []);

    /* Load the packages this shipment could take. Asked afresh on every open
       and on every search, so two operators working the same afternoon cannot
       both be shown the same free carton. */
    const loadCandidates = (batch, query = '') => {
        setPickerLoading(true);
        setPickerError(null);
        const url = route('batches.candidates', batch.id) + (query ? `?q=${encodeURIComponent(query)}` : '');
        fetch(url, { headers: { Accept: 'application/json' } })
            .then(response => {
                if (!response.ok) throw new Error('failed');
                return response.json();
            })
            .then(data => {
                setPickerRows(data.packages || []);
                setPickerTotal(data.total_waiting || 0);
                setPickerOther(data.total_other_method || 0);
                // Anything that has since been taken off the list drops out of the selection.
                setPickerSelected(current => current.filter(id => (data.packages || []).some(row => row.id === id)));
            })
            .catch(() => setPickerError(tu('Could not load the list. Try again.')))
            .finally(() => setPickerLoading(false));
    };

    const openPicker = batch => {
        setPickerFor(batch);
        setPickerQuery('');
        setPickerSelected([]);
        setMenuId(null);
        loadCandidates(batch, '');
    };

    useEffect(() => {
        if (!pickerFor) return;
        const handle = setTimeout(() => loadCandidates(pickerFor, pickerQuery.trim()), pickerQuery ? 280 : 0);
        return () => clearTimeout(handle);
    }, [pickerQuery]);

    const togglePicked = id => setPickerSelected(current => current.includes(id) ? current.filter(one => one !== id) : [...current, id]);
    const allPicked = pickerRows.length > 0 && pickerSelected.length === pickerRows.length;

    /* Which of the ticks the importer said travel differently. The list marks
       them and the server refuses them without the insistence, so the prompt is
       the same decision on both sides — the desk is never surprised. */
    const pickedAgainst = pickerRows.filter(row => pickerSelected.includes(row.id) && row.agrees === false);

    const submitPicker = () => {
        if (!pickerSelected.length) return;

        /* The owner, 30 September 2026: prompt first, and allow it when the
           warehouse insists. The prompt names the cartons and says what the
           records will say afterwards — the carton follows the shipment — so the
           insistence is informed, not a shrug. */
        const insist = pickedAgainst.length > 0;
        if (insist) {
            const names = pickedAgainst.map(row => row.tracking).join(', ');
            const own = String(pickedAgainst[0].declared_method || '').toUpperCase();
            const ship = String(pickerFor.shipping_method || '').toUpperCase();
            const question = tu("Load them anyway? :count carton(s) are stated as :own cargo and this shipment is :ship. Their records will change to :ship.", {
                count: pickedAgainst.length, own, ship,
            });
            if (!window.confirm(`${question}\n\n${names}`)) return;
        }

        router.post(route('batches.attach', pickerFor.id), insist ? { ids: pickerSelected, insist: true } : { ids: pickerSelected }, {
            preserveScroll: true,
            onSuccess: () => { setPickerFor(null); setPickerSelected([]); },
        });
    };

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

    const remove = batch => { if (window.confirm(`${tu("Delete batch")} ${batch.reference}? ${tu("This cannot be undone.")}`)) router.delete(route('batches.destroy', batch.id)); };
    const canChangeBatchStatus = batch => role === 'company_admin'
        || (role === 'china_warehouse' && CHINA_BATCH_STATUSES.includes(batch.status))
        || (role === 'ghana_operations' && GHANA_BATCH_STATUSES.includes(batch.status));
    const canAdvanceBatch = batch => batch.status !== 'closed' && canChangeBatchStatus(batch);
    const statusMovesBackward = statusFor && ALL_BATCH_STATUSES.indexOf(targetStatus) < ALL_BATCH_STATUSES.indexOf(statusFor.status);
    const submitExactStatus = e => {
        e.preventDefault();
        if (statusMovesBackward && !window.confirm(tu("Move the shipment backward? This correction also moves its packages backward and notifies customers."))) return;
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

    useEffect(() => {
        const params = new URLSearchParams(window.location.search);
        const id = params.get('add');
        if (!id || !canManage) return;
        const target = batches.data.find(b => String(b.id) === id);
        window.history.replaceState({}, '', window.location.pathname);
        if (target && CARGO_STATUSES.includes(target.status)) openPicker(target);
    }, []);

    const openMenu = (e, id) => { e.preventDefault(); e.stopPropagation(); setMenuId(c => c === id ? null : id); };

    return (
        <OperationsLayout>
            <Head title={tu("Shipments")} />
            <style>{`.batch-phone-strip{display:flex;flex-wrap:wrap;gap:4px 12px;font-size:13px;color:#4d5b70;margin:0 0 10px}.batch-phone-strip b{color:#1f2a37;font-size:14px}`}</style>
            <PageHeading eyebrow={tu("Shipment operations")} title={tu("Air & sea batches")} description={tu("Plan consignments and update every affected customer in one action.")} actions={canManage ? <PrimaryButton icon={Plus} onClick={() => setOpen(true)}>{tu("Create batch")}</PrimaryButton> : null} />

            {isPhone ? (
                <div className="batch-phone-strip" data-batch-strip>
                    <span><b>{batches.data.filter(b => b.shipping_method === 'air').length}</b> {tu("air")}</span>
                    <span><b>{batches.data.filter(b => b.shipping_method === 'sea').length}</b> {tu("sea")}</span>
                    <span><b>{batches.data.reduce((n, b) => n + b.packages_count, 0)}</b> {tu("pkgs")}</span>
                    {pageCost && <span><b>{ghs(pageCost.total)}</b> {tu("platform cost")}</span>}
                </div>
            ) : (
            <div className="batch-summary-grid">
                <div className="summary-tile"><span className="batch-mode batch-mode-blue"><Plane size={19} /></span><span><small>{tu("Air batches")}</small><strong>{batches.data.filter(b => b.shipping_method === 'air').length}</strong></span></div>
                <div className="summary-tile"><span className="batch-mode batch-mode-teal"><Ship size={19} /></span><span><small>{tu("Sea batches")}</small><strong>{batches.data.filter(b => b.shipping_method === 'sea').length}</strong></span></div>
                <div className="summary-tile"><span className="batch-mode batch-mode-amber"><Package size={19} /></span><span><small>{tu("Total assigned")}</small><strong>{batches.data.reduce((n, b) => n + b.packages_count, 0)}</strong><small style={{ display: 'block' }}>{batches.data.reduce((n, b) => n + (b.cartons_count || 0), 0)} {tu("cartons")}</small></span></div>
                {pageCost && (
                    <div className="summary-tile"><span className="batch-mode batch-mode-blue"><WalletCards size={19} /></span><span><small>{tu("Platform cost, this page")}</small><strong>{ghs(pageCost.total)}</strong><small style={{ display: 'block' }}>{pageCost.rebate_percent > 0 ? tu("Volume rebate −:value1% applied to every package", { value1: pageCost.rebate_percent }) : tu("at GHS 1.00 per unit")}{pageCost.saved_by_shipment > 0 ? ` · ${tu("shipped together")} −${ghs(pageCost.saved_by_shipment)}` : ''}</small></span></div>
                )}
            </div>

            )}

            <div className="panel list-panel">
                <div className="panel-head border-head"><div><h2>{tu("Shipment batches")}</h2><p>{batches.total} {batches.total === 1 ? tu("total record") : tu("total records")}</p></div></div>

                {(
                    <ul className="batch-cards">
                        {batches.data.map(batch => (
                            <li
                                key={batch.id}
                                className="batch-card"
                                style={{ cursor: 'pointer' }}
                                onClick={e => { if (!e.target.closest('button,a,.row-menu')) router.visit(route('batches.show', batch.id)); }}
                            >
                                <div className="batch-card-top">
                                    <Link
                                        href={route('batches.show', batch.id)}
                                        style={{ color: '#6F767D', textDecoration: 'none', fontSize: 12.5 }}
                                        aria-label={`${tu('Open shipment')} ${batch.reference}`}
                                    >
                                        {batch.reference}
                                    </Link>
                                    <span className="batch-card-status"><StatusBadge status={batch.status} /></span>
                                    <BatchRowMenu
                                        batch={batch}
                                        open={menuId === batch.id}
                                        onToggle={e => openMenu(e, batch.id)}
                                        close={() => setMenuId(null)}
                                        openPicker={openPicker}
                                        openEdit={openEdit}
                                        setTrailFor={setTrailFor}
                                        setStatusFor={setStatusFor}
                                        setTargetStatus={setTargetStatus}
                                        setCorrectionReason={setCorrectionReason}
                                        remove={remove}
                                        canManage={canManage}
                                        canChangeBatchStatus={canChangeBatchStatus}
                                        canAdvanceBatch={canAdvanceBatch}
                                        className="batch-card-menu"
                                    />
                                </div>
                                <div className="batch-card-route" style={{ alignItems: 'center' }}>
                                    <MethodBadge method={batch.shipping_method} />
                                    <strong style={{ fontSize: 17, lineHeight: 1.25 }}>{batch.origin} → {batch.destination}</strong>
                                </div>
                                <div className="batch-card-figures" style={{ display: 'flex', flexWrap: 'wrap', gap: 4, fontSize: 13 }}>
                                    <span><b>{batch.packages_count}</b> {tu("pkg")}</span>
                                    <span aria-hidden="true">•</span>
                                    <span><b>{batch.cartons_count || 0}</b> {tu("ctns")}</span>
                                    <span aria-hidden="true">•</span>
                                    {(() => {
                                        const { first, second } = loadFigures(batch);
                                        return (
                                            <>
                                                <span data-load-first><b>{first.text}</b></span>
                                                <span aria-hidden="true">•</span>
                                                <span data-load-second style={{ color: '#6F767D' }}>{second.text}</span>
                                            </>
                                        );
                                    })()}
                                </div>
                                {platformCosts[batch.id] && (
                                    <div style={{ display: 'flex', flexWrap: 'wrap', gap: 6, alignItems: 'baseline', fontSize: 12.5, color: '#4d5b70' }}>
                                        <span><strong style={{ fontSize: 14 }}>{ghs(platformCosts[batch.id].total)}</strong> {tu("platform cost")}</span>
                                        <span>· {ghs(platformCosts[batch.id].average_per_package)}{tu("/package")}</span>
                                        {platformCosts[batch.id].saved_by_rebate > 0 && (
                                            <span style={{ color: '#0c8058' }}>· {tu("rebate saved")} {ghs(platformCosts[batch.id].saved_by_rebate)}</span>
                                        )}
                                        {platformCosts[batch.id].saved_by_shipment > 0 && (
                                            <span style={{ color: '#0c8058' }}>· {tu("shipped together")} −{ghs(platformCosts[batch.id].saved_by_shipment)}</span>
                                        )}
                                    </div>
                                )}
                                <div className="batch-card-actions" style={{ alignItems: 'center' }}>
                                    {canAdvanceBatch(batch) && (
                                        <button
                                            type="button"
                                            className="btn btn-primary btn-sm"
                                            onClick={() => router.post(route('batches.advance', batch.id))}
                                            style={{ flex: 1, minHeight: 44 }}
                                        >
                                            {tu("Advance stage")}
                                        </button>
                                    )}
                                </div>
                                {batch.estimated_arrival_at && (
                                    <small className="batch-card-eta">{tu("Estimated arrival")}: {new Date(batch.estimated_arrival_at).toLocaleDateString()}</small>
                                )}
                            </li>
                        ))}
                    </ul>
                )}

                {false && (
                <div className="table-wrap">
                    <table className="data-table">
                        <thead><tr><th>{tu("Batch")}</th><th>{tu("Method")}</th><th>{tu("Route")}</th><th>{tu("Packages")}</th><th>{tu("Load")}</th><th>{tu("Platform cost")}</th><th>{tu("Estimated arrival")}</th><th>{tu("Status")}</th><th /></tr></thead>
                        <tbody>
                            {batches.data.map(batch => (
                                <tr key={batch.id} onContextMenu={e => openMenu(e, batch.id)}>
                                    <td>
                                        <Link
                                            href={route('batches.show', batch.id)}
                                            style={{ color: 'inherit', textDecoration: 'none' }}
                                            aria-label={`${tu('Open shipment')} ${batch.reference}`}
                                        >
                                            <strong>{batch.reference}</strong>
                                        </Link>
                                    </td>
                                    <td><MethodBadge method={batch.shipping_method} /></td>
                                    <td>{batch.origin} → {batch.destination}</td>
                                    <td><strong>{batch.packages_count}</strong> <small style={{ display: 'block', color: '#6F767D' }}>{batch.cartons_count || 0} {tu("cartons")}</small></td>
                                    <td>
                                        {(() => {
                                            const { first, second } = loadFigures(batch);
                                            return <><strong data-load-first>{first.text}</strong><small data-load-second style={{ display: 'block', color: '#6F767D' }}>{second.text}</small></>;
                                        })()}
                                    </td>
                                    <td>
                                        {platformCosts[batch.id]
                                            ? <><strong>{ghs(platformCosts[batch.id].total)}</strong><small style={{ display: 'block', color: '#6F767D' }}>{tu("units")} {ghs(platformCosts[batch.id].unit_amount)}{platformCosts[batch.id].saved_by_rebate > 0 ? ` · ${tu("rebate")} −${ghs(platformCosts[batch.id].saved_by_rebate)}` : ''}{platformCosts[batch.id].saved_by_shipment > 0 ? ` · ${tu("shipped together")} −${ghs(platformCosts[batch.id].saved_by_shipment)}` : ''}</small></>
                                            : '—'}
                                    </td>
                                    <td>{batch.estimated_arrival_at ? new Date(batch.estimated_arrival_at).toLocaleDateString() : '—'}</td>
                                    <td><StatusBadge status={batch.status} /></td>
                                    <td>
                                        <BatchRowMenu
                                            batch={batch}
                                            open={menuId === batch.id}
                                            onToggle={e => openMenu(e, batch.id)}
                                            close={() => setMenuId(null)}
                                            openPicker={openPicker}
                                            openEdit={openEdit}
                                            setTrailFor={setTrailFor}
                                            setStatusFor={setStatusFor}
                                            setTargetStatus={setTargetStatus}
                                            setCorrectionReason={setCorrectionReason}
                                            remove={remove}
                                            canManage={canManage}
                                            canChangeBatchStatus={canChangeBatchStatus}
                                            canAdvanceBatch={canAdvanceBatch}
                                        />
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                )}
                {!batches.data.length && <div className="empty-state"><Plane size={30} /><h3>{tu("No shipment batches")}</h3><p>{canManage ? tu("Create the first air or sea batch.") : tu("A company administrator or China warehouse operator can create the first batch.")}</p></div>}
            </div>

            {open && <BatchModal title={tu("Create shipment batch")} form={form} onSubmit={submitCreate} onClose={() => setOpen(false)} submitLabel={tu("Create batch")} />}
            {editing && <BatchModal title={`${tu("Edit")} ${editing.reference}`} form={form} onSubmit={submitEdit} onClose={() => setEditing(null)} submitLabel={tu("Save changes")} />}
            {statusFor && (
                <div className="modal-layer">
                    <div className="modal-scrim" onClick={() => setStatusFor(null)} />
                    <form className="modal" onSubmit={submitExactStatus}>
                        <div className="modal-head"><div><span className="eyebrow">{statusFor.reference}</span><h2>{tu("Set exact status")}</h2><p>{tu("Moves the shipment to the chosen stage and updates its packages + notifications.")}</p></div><button type="button" className="icon-btn" aria-label={tu("Close dialog")} onClick={() => setStatusFor(null)}><X size={20} /></button></div>
                        <div className="modal-body">
                            <FormField label={tu("Status")} required error={errors.status}>
                                <select value={targetStatus} onChange={e => setTargetStatus(e.target.value)}>
                                    {allowedBatchStatuses.map(status => <option key={status} value={status}>{t(`statuses.${status}`, null, status.replaceAll('_', ' '))}</option>)}
                                </select>
                            </FormField>
                            {statusMovesBackward && <>
                                <p className="form-error" role="alert">{tu("This is a backward correction. The shipment’s packages will also move backward and customers will be notified.")}</p>
                                <FormField label={tu("Reason for the correction")} required error={errors.correction_reason}>
                                    <textarea value={correctionReason} onChange={e => setCorrectionReason(e.target.value)} placeholder={tu("Explain what was entered incorrectly and why this stage is correct.")} />
                                </FormField>
                            </>}
                        </div>
                        <div className="modal-footer"><button type="button" className="btn btn-secondary" onClick={() => setStatusFor(null)}>{tu("Cancel")}</button><button type="submit" className="btn btn-primary" disabled={targetStatus === statusFor.status || (statusMovesBackward && correctionReason.trim().length < 10)}>{tu("Set status")}</button></div>
                    </form>
                </div>
            )}
            {pickerFor && (
                <BatchPicker
                    batch={pickerFor}
                    rows={pickerRows}
                    total={pickerTotal}
                    other={pickerOther}
                    query={pickerQuery}
                    setQuery={setPickerQuery}
                    loading={pickerLoading}
                    error={pickerError}
                    selected={pickerSelected}
                    toggle={togglePicked}
                    allPicked={allPicked}
                    selectAll={() => setPickerSelected(allPicked ? [] : pickerRows.map(row => row.id))}
                    onSubmit={submitPicker}
                    onClose={() => { setPickerFor(null); setPickerSelected([]); }}
                    submitError={errors.ids}
                />
            )}
            {trailFor && (
                <div className="modal-layer">
                    <div className="modal-scrim" onClick={() => setTrailFor(null)} />
                    <section className="modal shipment-audit-modal">
                        <div className="modal-head"><div><span className="eyebrow">{trailFor.reference}</span><h2>{tu("Shipment audit trail")}</h2><p>{tu("Every recorded stage change, operator and correction reason.")}</p></div><button type="button" className="icon-btn" aria-label={tu("Close dialog")} onClick={() => setTrailFor(null)}><X size={20} /></button></div>
                        <div className="modal-body shipment-audit-list">
                            {(trailFor.histories || []).map(history => (
                                <article key={history.id} className={history.source === 'backward_correction' ? 'correction' : ''}>
                                    <span className="audit-dot" />
                                    <div>
                                        <strong>{history.previous_status ? t(`statuses.${history.previous_status}`, null, history.previous_status.replaceAll('_', ' ')) : tu("Created")} → {t(`statuses.${history.new_status}`, null, history.new_status.replaceAll('_', ' '))}</strong>
                                        <p>{history.note || (history.source === 'stage_advance' ? tu("Advanced through the normal workflow.") : tu("Exact stage selected by an authorised operator."))}</p>
                                        <small>{history.changed_by?.name || tu("System")} · {new Date(history.created_at).toLocaleString()}</small>
                                    </div>
                                    {history.source === 'backward_correction' && <span className="audit-correction-badge">{tu("Correction")}</span>}
                                </article>
                            ))}
                            {!trailFor.histories?.length && <div className="empty-state"><History size={28} /><p>{tu("No shipment status changes have been recorded yet.")}</p></div>}
                        </div>
                        <div className="modal-footer"><button type="button" className="btn btn-secondary" onClick={() => setTrailFor(null)}>{tu("Close")}</button></div>
                    </section>
                </div>
            )}
        </OperationsLayout>
    );
}

/**
 * One batch's action menu, shared by the table row and the phone card so the
 * two can never drift apart — the owner asked for more options behind the
 * "…" button, and there must be exactly one answer to what those are.
 */
/**
 * The measure this shipment is read by.
 *
 * The owner, 29 September 2026, looking at a sea shipment's card that showed
 * "10.00 kg": *"prioritize cbm if the package is sea, and prioritize weight of
 * the package is air, also in the documents."* Sea freight is bought by volume
 * and air freight by weight, so the figure that matters is shown first and
 * plainly; the other follows, because it is still true and sometimes asked for.
 */
function loadFigures(batch) {
    const cbm = Number(batch.packages_sum_cbm || 0);
    const weight = Number(batch.packages_sum_actual_weight || 0);
    /* Three decimals for volume and two for weight, the same as the manifest,
       the waybill and the bill print them — the owner reads the card against
       the paper, and a card that rounded 1.137 to "1.14" would look like a
       different number from the manifest's own. */
    const volume = { key: 'cbm', text: `${cbm.toFixed(3)} CBM` };
    const mass = { key: 'weight', text: `${weight.toFixed(2)} kg` };
    return String(batch.shipping_method).toLowerCase() === 'sea'
        ? { first: volume, second: mass }
        : { first: mass, second: volume };
}

function BatchRowMenu({ batch, open, onToggle, close, openPicker, openEdit, setTrailFor, setStatusFor, setTargetStatus, setCorrectionReason, remove, canManage, canChangeBatchStatus, canAdvanceBatch, className = '' }) {
    const buttonRef = useRef(null);
    const menuRef = useRef(null);
    const [placed, setPlaced] = useState(null);

    /**
     * Where the menu goes.
     * ────────────────────────────────────────────────────────────────────────
     * The owner photographed this menu twice on 29 September 2026: on a desktop
     * it "hides itself completely until you zoom in", and on a phone the "…"
     * "doesn't do anything at all".
     *
     * Both were the same defect. The menu is `position: fixed` and nobody ever
     * gave it coordinates — there was even an unused `menuPos` state left where
     * somebody had started. A fixed element with no coordinates sits at its
     * STATIC position, which is inside the row's cell: on the batches table the
     * actions cell is at the far right of a table wider than the window, so the
     * menu landed beyond the visible edge (zoom changed the layout enough to
     * bring it back — exactly what he saw); on a phone the row is near the bottom
     * of a 390px screen, so a 200px menu opening from the right edge falls off
     * it. A menu that opens off-screen is a menu that "does nothing".
     *
     * So it is now placed deliberately, from the button's own rectangle, and
     * clamped inside the window — flipped above the button when there is no room
     * below. It is rendered into <body> through a portal, so no table wrapper,
     * card or scrolled container can move it, and the coordinates are the ones
     * the person's screen actually uses.
     */
    useLayoutEffect(() => {
        if (!open) { setPlaced(null); return; }
        const button = buttonRef.current;
        const menu = menuRef.current;
        if (!button || !menu) return;

        const place = () => {
            const b = button.getBoundingClientRect();
            const m = menu.getBoundingClientRect();
            const gap = 6;
            const edge = 8;
            const width = m.width || 220;
            const height = m.height || 240;

            const left = Math.round(Math.min(
                Math.max(edge, b.right - width),
                Math.max(edge, window.innerWidth - width - edge),
            ));
            let top = Math.round(b.bottom + gap);
            if (top + height > window.innerHeight - edge) {
                const above = Math.round(b.top - height - gap);
                top = above >= edge ? above : Math.round(Math.max(edge, window.innerHeight - height - edge));
            }
            setPlaced({ left, top });
        };

        place();
        /* Rotating the phone, or the address bar collapsing, moves the button
           under the menu; the menu follows rather than floating somewhere else. */
        window.addEventListener('resize', place);
        window.addEventListener('scroll', close, true);
        return () => {
            window.removeEventListener('resize', place);
            window.removeEventListener('scroll', close, true);
        };
    }, [open]);

    return (
        <div className={`row-menu-wrap ${className}`.trim()}>
            <button
                ref={buttonRef}
                type="button"
                className="icon-btn"
                aria-label={`${tu("Actions")}: ${batch.reference}`}
                aria-haspopup="menu"
                aria-expanded={open}
                onClick={onToggle}
            ><MoreHorizontal size={17} /></button>
            {open && createPortal((
                <div
                    ref={menuRef}
                    className="row-menu"
                    role="menu"
                    /* Hidden until it has been measured and placed: it must never
                       flash at the wrong edge of the screen. */
                    style={placed ? { left: placed.left, top: placed.top } : { visibility: 'hidden', left: 0, top: 0 }}
                    onClick={e => e.stopPropagation()}
                >
                    <Link href={route('batches.show', batch.id)} onClick={close}><Package size={15} />{tu("Open shipment")}</Link>
                    {canManage && CARGO_STATUSES.includes(batch.status) && <button type="button" onClick={() => openPicker(batch)}><PackagePlus size={15} />{tu("Add packages")}</button>}
                    {canManage && <button type="button" onClick={() => openEdit(batch)}><Pencil size={15} />{tu("Edit shipment")}</button>}
                    {canManage && CARGO_STATUSES.includes(batch.status) && (
                        <Link href={`${route('batches.show', batch.id)}#add-groups`} onClick={close}><Boxes size={15} />{tu("Add a group")}</Link>
                    )}
                    <div role="separator" style={{ height: 1, background: '#e8e3d9', margin: '6px 0' }} />
                    <a href={route('documents.manifest', batch.id)} target="_blank" rel="noopener noreferrer" onClick={close}><FileText size={15} />{tu("Print load manifest")}</a>
                    <a href={route('documents.manifest.pdf', batch.id)} rel="noopener noreferrer" onClick={close}><FileDown size={15} />{tu("Download manifest PDF")}</a>
                    <div role="separator" style={{ height: 1, background: '#e8e3d9', margin: '6px 0' }} />
                    <button type="button" onClick={() => { setTrailFor(batch); close(); }}><History size={15} />{tu("View audit trail")}</button>
                    {canChangeBatchStatus(batch) && <button type="button" onClick={() => { setStatusFor(batch); setTargetStatus(batch.status); setCorrectionReason(''); close(); }}><RefreshCw size={15} />{tu("Set exact status")}</button>}
                    <div role="separator" style={{ height: 1, background: '#e8e3d9', margin: '6px 0' }} />
                    {canManage && <button type="button" className="danger-ghost" style={{ color: '#b42318' }} disabled={batch.packages_count > 0} onClick={() => remove(batch)}><Trash2 size={15} />{tu("Delete")}</button>}
                </div>
            ), document.body)}
        </div>
    );
}

/**
 * The packages waiting for one shipment, and a way to tick the ones going on it.
 *
 * Deliberately a sheet of rows rather than a table: it is used one-handed on a
 * phone at the warehouse, so every row is a full-width tap target showing the
 * number, the mark, the importer, the cartons and the weight — what a person
 * needs to recognise a carton in front of them — and the count of what is
 * ticked stays pinned at the bottom where the thumb is.
 */
function BatchPicker({ batch, rows, total, other = 0, query, setQuery, loading, error, selected, toggle, allPicked, selectAll, onSubmit, onClose, submitError }) {
    return (
        <div className="modal-layer">
            <div className="modal-scrim" onClick={onClose} />
            <section className="modal picker-modal" role="dialog" aria-label={tu("Add packages")}>
                <div className="modal-head">
                    <div>
                        <span className="eyebrow">{batch.reference}</span>
                        <h2>{tu("Add packages")}</h2>
                        <p>{tu("Received packages with no shipment can be added. The importer's own :method cargo is listed first; anything stated otherwise is marked and needs your insist.", {
                            method: String(batch.shipping_method || '').toUpperCase(),
                        })}</p>
                    </div>
                    <button type="button" className="icon-btn" aria-label={tu("Close dialog")} onClick={onClose}><X size={20} /></button>
                </div>

                <div className="picker-search">
                    <input
                        value={query}
                        onChange={e => setQuery(e.target.value)}
                        placeholder={tu("Search tracking, mark or importer")}
                        inputMode="search"
                        aria-label={tu("Search tracking, mark or importer")}
                    />
                    <button type="button" className="text-button" onClick={selectAll} disabled={!rows.length}>
                        {allPicked ? tu("Clear selection") : tu("Select all")}
                    </button>
                </div>

                <div className="modal-body picker-body">
                    {!loading && !error && other > 0 && (
                        <p className="picker-note" data-picker-note>
                            {tu(":count of these were stated as the other method and are listed last.", { count: other })}
                        </p>
                    )}
                    {loading && <div className="picker-status">{tu("Loading packages…")}</div>}
                    {!loading && error && <div className="picker-status error" role="alert">{error}</div>}
                    {!loading && !error && !rows.length && (
                        <div className="empty-state picker-empty">
                            <Package size={28} />
                            <h3>{query ? tu("No packages match that search.") : tu("Nothing is waiting for this shipment.")}</h3>
                            <p>{query ? tu("Try another number, mark or name.") : tu("Receive packages at the receiving desk first, then add them here.")}</p>
                        </div>
                    )}
                    {!loading && !error && rows.length > 0 && (
                        <ul className="picker-list">
                            {rows.map(row => (
                                <li key={row.id} className={`${selected.includes(row.id) ? 'picked' : ''} ${row.agrees === false ? 'stated-other' : ''}`} data-agrees={row.agrees === false ? 'no' : 'yes'}>
                                    <label>
                                        <input
                                            type="checkbox"
                                            checked={selected.includes(row.id)}
                                            onChange={() => toggle(row.id)}
                                        />
                                        <span className="picker-row">
                                            <span className="picker-row-top">
                                                <code>{row.tracking}</code>
                                                {row.cartons > 0 && <b>{row.cartons} {row.cartons === 1 ? tu("carton") : tu("cartons")}</b>}
                                            </span>
                                            <span className="picker-row-meta">
                                                <span>{row.mark || '—'}</span>
                                                <span>{row.customer || tu("No importer yet")}</span>
                                                {row.weight ? <span>{row.weight} kg</span> : null}
                                            </span>
                                            {row.agrees === false && (
                                                <span className="picker-flag" data-stated-other>
                                                    {tu("Importer says :method", { method: String(row.declared_method || '').toUpperCase() })}
                                                </span>
                                            )}
                                        </span>
                                    </label>
                                </li>
                            ))}
                        </ul>
                    )}
                </div>

                <div className="modal-footer picker-footer">
                    {submitError && <p className="form-error" role="alert">{submitError}</p>}
                    <span className="picker-count">
                        {selected.length
                            ? <>{selected.length} {tu("selected")} · {total} {tu("waiting")}</>
                            : <>{total} {tu("waiting")}</>}
                    </span>
                    <div className="picker-actions">
                        <SecondaryButton onClick={onClose}>{tu("Cancel")}</SecondaryButton>
                        <PrimaryButton icon={Check} onClick={onSubmit} disabled={!selected.length}>
                            {tu("Add :count packages", { count: selected.length })}
                        </PrimaryButton>
                    </div>
                </div>
            </section>
        </div>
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
                <div className="modal-head"><div><span className="eyebrow">{tu("Shipment planning")}</span><h2>{title}</h2><p>{tu("Group eligible packages for one operational journey.")}</p></div><button type="button" className="icon-btn" aria-label={tu("Close dialog")} onClick={onClose}><X size={20} /></button></div>
                <div className="modal-body">
                    <div className="method-options">
                        <button type="button" className={form.data.shipping_method === 'air' ? 'selected' : ''} onClick={() => form.setData('shipping_method', 'air')}><Plane size={21} /><span><strong>{tu("Air freight")}</strong><small>{tu("Guangzhou → Accra")}</small></span></button>
                        <button type="button" className={form.data.shipping_method === 'sea' ? 'selected' : ''} onClick={() => form.setData('shipping_method', 'sea')}><Ship size={21} /><span><strong>{tu("Sea freight")}</strong><small>{tu("Shenzhen → Tema")}</small></span></button>
                    </div>
                    <div className="form-grid">
                        <FormField label={tu("Batch reference")} required error={form.errors.reference}><input value={form.data.reference} onChange={e => form.setData('reference', e.target.value)} /></FormField>
                        <FormField label={tu("Origin")} required><input value={form.data.origin} onChange={e => form.setData('origin', e.target.value)} /></FormField>
                        <FormField label={tu("Destination")} required><input value={form.data.destination} onChange={e => form.setData('destination', e.target.value)} /></FormField>
                        <FormField label={tu("Est. loading")}><input type="datetime-local" value={form.data.estimated_loading_at} onChange={e => form.setData('estimated_loading_at', e.target.value)} /></FormField>
                        <FormField label={tu("Est. departure")}><input type="datetime-local" value={form.data.estimated_departure_at} onChange={e => form.setData('estimated_departure_at', e.target.value)} /></FormField>
                        <FormField label={tu("Days in transit")}><input type="number" min="1" max="365" inputMode="numeric" value={form.data.transit_days} onChange={e => form.setData('transit_days', e.target.value)} placeholder="e.g. 45" /></FormField>
                        <FormField label={tu("Est. arrival")}><input type="datetime-local" value={form.data.estimated_arrival_at} onChange={e => form.setData('estimated_arrival_at', e.target.value)} />
                            {arrivalHint && <span style={{ color: '#0b6b52', fontSize: '8.5px', fontWeight: 650, marginTop: 2 }}>{tu("Auto-calculated from departure plus transit days:")} {arrivalHint}</span>}
                        </FormField>
                        <FormField label={tu("Notes")} className="span-2"><textarea value={form.data.notes} onChange={e => form.setData('notes', e.target.value)} /></FormField>
                    </div>
                </div>
                <div className="modal-footer"><SecondaryButton onClick={onClose}>{tu("Cancel")}</SecondaryButton><PrimaryButton type="submit" icon={Check}>{submitLabel}</PrimaryButton></div>
            </form>
        </div>
    );
}
