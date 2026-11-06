import { tu } from '@/Hooks/useI18n';
import OperationsLayout from '@/Layouts/OperationsLayout';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { Boxes, Sparkles, Check, AlertTriangle, Package, Calculator, Truck, X, Info } from 'lucide-react';
import Pagination from '@/Components/Pagination';
import { MethodBadge, PageHeading, SecondaryButton, StatusBadge } from '@/Components/ProductUI';
import { useState } from 'react';

const money = (amount, currency) =>
    amount === null || amount === undefined || amount === ''
        ? '—'
        : `${currency} ${Number(amount).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;

export default function Index({ consolidations, filters, unassignedCount = 0, canAssign = false }) {
    const [suggestions, setSuggestions] = useState(null);
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState(null);

    /* Which group's shipments are being chosen, and what came back. The list is
       where groups are actually worked from, so the journey onto a shipment
       happens here now — the owner, 30 September 2026: "I still can't see how to
       add those groups to a batch or shipment. Make it clear and easy to
       navigate." */
    const [shipmentFor, setShipmentFor] = useState(null);
    const [shipmentChoices, setShipmentChoices] = useState(null);
    const [shipmentError, setShipmentError] = useState(null);

    const openShipmentDialog = (consolidation) => {
        setShipmentFor({ row: consolidation, chosen: null });
        setShipmentChoices(null);
        setShipmentError(null);
        fetch(route('consolidations.shipments', consolidation.id), {
            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '' },
        })
            .then(response => { if (!response.ok) throw new Error('failed'); return response.json(); })
            .then(data => setShipmentChoices(data))
            .catch(() => setShipmentError(tu('Could not load the shipments. Try again.')));
    };

    const chosenChoice = () => (shipmentChoices?.choices || []).find(one => String(one.id) === String(shipmentFor?.chosen)) || null;

    const assignGroup = () => {
        const choice = chosenChoice();
        if (!choice) return;

        /* The owner's rule, everywhere the same: the importer's stated method
           leads, and overruling it is asked about first, in words, naming what
           changes afterwards. */
        const insist = choice.agrees === false;
        if (insist) {
            const ship = String(choice.shipping_method || '').toUpperCase();
            const question = `${choice.against_sentence || ''} ${tu('Load the group anyway? Its cartons will be recorded as :ship cargo.', { ship })}`;
            if (!window.confirm(question.trim())) return;
        }

        router.post(route('consolidations.shipment.attach', shipmentFor.row.id),
            insist ? { shipment_batch_id: choice.id, insist: true } : { shipment_batch_id: choice.id },
            { preserveScroll: true, onSuccess: () => setShipmentFor(null) });
    };

    const fetchSuggestions = async () => {
        setLoading(true);
        setError(null);
        try {
            const response = await fetch(route('consolidations.ai-suggest'), {
                headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '' },
            });
            const data = await response.json();
            if (!response.ok) throw new Error(data.message || 'Failed');
            setSuggestions(data);
        } catch (e) {
            setError(e.message);
        } finally {
            setLoading(false);
        }
    };

    const createFromSuggestion = (suggestion) => {
        router.post(route('consolidations.store'), { ids: suggestion.package_ids });
    };

    return (
        <OperationsLayout>
            <Head title={tu("Consolidations")} />
            <PageHeading
                eyebrow={tu("Shared China–Ghana finance")}
                title={tu("Bills & consolidations")}
                actions={
                    <span className="bill-head-actions">
                    <span className="bill-info" title={tu("Group one importer's packages into one bill. China and Ghana teams see the same confirmed charge, paid amount and outstanding balance; authorised Ghana staff and administrators manage reminders.")} aria-label={tu("Group one importer's packages into one bill. China and Ghana teams see the same confirmed charge, paid amount and outstanding balance; authorised Ghana staff and administrators manage reminders.")} tabIndex={0}><Info size={16} /></span>
                    <button type="button" className="btn btn-secondary btn-sm" onClick={fetchSuggestions} disabled={loading} style={{display:'inline-flex', alignItems:'center', gap:6}}>
                        <Sparkles size={14} /> {loading ? tu('Analyzing…') : tu('AI Suggest Groups')}
                    </button>
                    </span>
                }
            />

            {error && <div className="panel" style={{background:'#F7E9E7', border:'1px solid #E3C6C2', padding:12, marginBottom:12, fontSize: 15}}><AlertTriangle size={14} /> {error}</div>}

            {suggestions && (
                <div className="panel" style={{marginBottom:16, border:'1px solid #EDF1F6', background:'#f0f7ff'}}>
                    <div className="panel-head border-head">
                        <div>
                            <h2><Sparkles size={16} /> {tu('AI Consolidation Suggestions')} — {suggestions.count} {tu('importers ready')}</h2>
                            <p>{suggestions.total_packages_ready} {tu('packages ready to consolidate')} · {tu('Grouped by importer + method, CBM calculated')}</p>
                        </div>
                        <button type="button" className="btn btn-secondary btn-sm" onClick={() => setSuggestions(null)}>{tu('Close')}</button>
                    </div>
                    {suggestions.suggestions.length === 0 ? (
                        <div style={{padding:20, textAlign:'center', color:'#6F767D', fontSize: 16}}>
                            <Package size={24} style={{marginBottom:8}} />
                            <div>{tu('No groups ready — need at least 2 packages of same importer in Received status')}</div>
                        </div>
                    ) : (
                        <div style={{display:'flex', flexDirection:'column', gap:10, padding:12}}>
                            {suggestions.suggestions.map((s, idx) => (
                                <div key={idx} style={{border:'1px solid #E4DDD1', borderRadius:10, background:'#fff', padding:12, display:'flex', gap:12, flexWrap:'wrap'}}>
                                    <div style={{flex:1, minWidth:240}}>
                                        <div style={{display:'flex', gap:8, alignItems:'center', flexWrap:'wrap'}}>
                                            <strong>{s.customer_name}</strong>
                                            <span style={{fontSize: 14.5, background:'#F0ECE3', borderRadius:4, padding:'2px 6px'}}>{s.customer_code}</span>
                                            <MethodBadge method={s.shipping_method} />
                                            <span style={{fontSize: 13, padding:'2px 6px', borderRadius:4, background: s.confidence==='high' ? '#dcfce7' : s.confidence==='medium' ? '#fef9c3' : '#F1D9D6', color: s.confidence==='high' ? '#16714F' : '#8A6116'}}>{s.confidence}</span>
                                        </div>
                                        <div style={{fontSize: 14.5, color:'#6F767D', marginTop:6, lineHeight:1.4}}>
                                            <Calculator size={12} /> {s.count}{' '}{tu("packages ·")}{' '}{s.total_cbm}{' '}{tu("CBM ·")}{' '}{s.total_weight} kg<br/>
                                            {s.reason}
                                            {s.ai_explanation && <><br/><em style={{color:'#16324F'}}>{tu("AI:")} {s.ai_explanation}</em></>}
                                        </div>
                                        <div style={{display:'flex', gap:4, flexWrap:'wrap', marginTop:8}}>
                                            {s.tracking_numbers.slice(0,8).map(t => <code key={t} style={{fontSize: 13, background:'#f9fafb', border:'1px solid #E4DDD1', borderRadius:4, padding:'2px 6px'}}>{t}</code>)}
                                            {s.tracking_numbers.length > 8 && <span style={{fontSize: 13, color:'#6F767D'}}>+{s.tracking_numbers.length-8} more</span>}
                                        </div>
                                    </div>
                                    <div style={{display:'flex', flexDirection:'column', gap:6, alignItems:'flex-end', justifyContent:'center'}}>
                                        <button type="button" className="btn btn-primary btn-sm" onClick={() => createFromSuggestion(s)} style={{display:'inline-flex', alignItems:'center', gap:6}}>
                                            <Check size={14} /> {tu('Group as')} {tu("CONS-")}{s.customer_code}
                                        </button>
                                        <small style={{fontSize: 13, color:'#6F767D'}}>{s.package_ids.length} {tu("IDs")}</small>
                                    </div>
                                </div>
                            ))}
                        </div>
                    )}
                </div>
            )}

            {/* The worklist line. "How do I know which groups still need a
                shipment?" was not answerable from this page before; now it is
                the first thing on the list, and pressing it filters to exactly
                those groups. */}
            {/* A white card with an amber edge, not a cream wash on a cream page:
                the mobile audit measures whether a card can still be told from the
                page it sits on (28 September 2026), and a 1.17:1 surface is a card
                that has been lost. */}
            {unassignedCount > 0 && (
                <div className="panel" data-unassigned-strip style={{ display: 'flex', gap: 10, alignItems: 'center', flexWrap: 'wrap', padding: 12, marginBottom: 12, background: '#fff', borderColor: '#E4D3A8', boxShadow: 'inset 4px 0 0 #C08A22' }}>
                    <Truck size={17} style={{ color: '#8A6116' }} />
                    <strong data-unassigned-count>{unassignedCount} {unassignedCount === 1 ? tu("group is not on a shipment yet.") : tu("groups are not on a shipment yet.")}</strong>
                    <button
                        type="button"
                        className="btn btn-secondary btn-sm"
                        data-show-unassigned
                        onClick={() => router.get(route('consolidations.index'), {
                            shipment: filters.shipment === 'unassigned' ? undefined : 'unassigned',
                            status: filters.status || undefined,
                        }, { preserveState: true })}
                    >
                        {filters.shipment === 'unassigned' ? tu("Show every group") : tu("Show only those")}
                    </button>
                </div>
            )}

            <div className="panel list-panel">
                <div className="filter-bar">
                    <div className="bill-pills" role="group" aria-label={tu("Filter by status")}>
                        {[['', tu("All")], ['draft', tu("Draft")], ['confirmed', tu("Confirmed")]].map(([value, label]) => (
                            <button key={value || 'all'} type="button" className={(filters.status || '') === value ? 'on' : ''} aria-pressed={(filters.status || '') === value} onClick={() => router.get(route('consolidations.index'), { status: value || undefined, shipment: filters.shipment || undefined }, { preserveState: true })}>{label}</button>
                        ))}
                    </div>
                    {(filters.status || filters.shipment) && (
                        <button type="button" className="filter-chip" onClick={() => router.get(route('consolidations.index'))}>{tu("Clear filter")}</button>
                    )}
                </div>

                <div className="table-wrap">
                    <div className="bill-grid">
                    {consolidations.data.map((c) => (
                        <article
                            key={c.id}
                            className="bill-card"
                            data-shipment-state={c.shipment_state}
                            role="link"
                            tabIndex={0}
                            onClick={() => router.visit(route('consolidations.show', c.id))}
                            onKeyDown={e => { if (e.key === 'Enter') router.visit(route('consolidations.show', c.id)); }}
                        >
                            <div className="bill-card-top">
                                <strong>{c.reference}</strong>
                                <StatusBadge status={c.status === 'confirmed' ? c.bill_status : 'draft'} />
                            </div>
                            <div className="bill-card-mid">
                                <span>{c.customer?.name || '—'}</span>
                                <small>{c.customer?.customer_code}</small>
                            </div>
                            <div className="bill-card-bot">
                                <span>{c.packages_count} {tu("pkg")}</span>
                                <span>{Number(c.total_cbm).toFixed(3)} CBM</span>
                                <strong>{money(c.charge_amount, c.currency)}</strong>
                            </div>
                            {c.status === 'confirmed' && <small className="bill-card-os">{tu("Outstanding")}: {money(c.outstanding_amount, c.currency)}</small>}
                            <small className="bill-card-ship">
                                {c.shipment_state === 'all' ? tu("On :reference", { reference: c.on_shipments[0].reference }) : c.shipment_state === 'partly' ? tu("Partly loaded — :count carton(s) still to load", { count: c.unchosen_count }) : tu("Not on a shipment yet")}
                            </small>
                        </article>
                    ))}
                    </div>

                    {!consolidations.data.length && (
                        <div className="empty-state">
                            <Boxes size={30} />
                            <h3>{tu("No consolidations yet")}</h3>
                            <p>{tu("On the Packages page, tick several packages of one importer and press “Group as one” or use AI Suggest Groups.")}</p>
                        </div>
                    )}
                </div>

                <Pagination paginator={consolidations} />
            </div>

            {shipmentFor && (
                <GroupShipmentDialog
                    group={shipmentFor.row}
                    choices={shipmentChoices}
                    error={shipmentError}
                    chosen={shipmentFor.chosen}
                    onChoose={(id) => setShipmentFor(current => ({ ...current, chosen: id }))}
                    onAssign={assignGroup}
                    onClose={() => setShipmentFor(null)}
                />
            )}
        </OperationsLayout>
    );
}

/**
 * Put this whole group on a shipment, from the list.
 *
 * The same rule as every other door (BatchCargo on the server): the importer's
 * own method is listed first, a shipment stated otherwise is marked and loads
 * only after the desk insists. The dialog exists so the desk never has to leave
 * the list it is working from, and it says where the group is going in words a
 * warehouse phone can read.
 */
function GroupShipmentDialog({ group, choices, error, chosen, onChoose, onAssign, onClose }) {
    const rows = choices?.choices || [];
    const chosenRow = rows.find(one => String(one.id) === String(chosen)) || null;

    return (
        <div className="modal-layer">
            <div className="modal-scrim" onClick={onClose} />
            <section className="modal" role="dialog" aria-label={tu("Add to shipment")} data-group-shipment-dialog>
                <div className="modal-head">
                    <div>
                        <span className="eyebrow">{group.reference}</span>
                        <h2>{tu("Add this whole group to a shipment")}</h2>
                        <p>
                            {group.customer ? `${group.customer} · ` : ''}
                            {tu(":count carton(s) of this group are not on a shipment yet.", { count: group.unchosen_count })}
                        </p>
                    </div>
                    <button type="button" className="icon-btn" aria-label={tu("Close dialog")} onClick={onClose}><X size={20} /></button>
                </div>

                <div className="modal-body">
                    {!choices && !error && <p className="picker-status">{tu("Loading shipments…")}</p>}
                    {error && <p className="picker-status error" role="alert">{error}</p>}
                    {choices && rows.length === 0 && (
                        <div className="empty-state">
                            <Truck size={26} />
                            <h3>{tu("No shipment can take this group yet.")}</h3>
                            <p>{tu("Create a shipment on the Shipments page, or receive the group's cartons in China first.")}</p>
                        </div>
                    )}
                    {rows.length > 0 && (
                        <ul className="picker-list">
                            {rows.map(choice => (
                                <li
                                    key={choice.id}
                                    className={`${String(choice.id) === String(chosen) ? 'picked' : ''} ${choice.agrees === false ? 'stated-other' : ''}`}
                                    data-shipment-choice={choice.id}
                                    data-agrees={choice.agrees === false ? 'no' : 'yes'}
                                >
                                    <label>
                                        <input
                                            type="radio"
                                            name="group_shipment_choice"
                                            checked={String(choice.id) === String(chosen)}
                                            onChange={() => onChoose(choice.id)}
                                        />
                                        <span className="picker-row">
                                            <span className="picker-row-top">
                                                <code>{choice.reference}</code>
                                                <b>{choice.shipping_method === 'sea' ? tu('Sea') : tu('Air')}</b>
                                            </span>
                                            <span className="picker-row-meta">
                                                <span>{choice.origin} → {choice.destination}</span>
                                                <span>{choice.status.replaceAll('_', ' ')}</span>
                                                {(choice.why_not || []).length > 0 && <span>{choice.why_not.join(' ')}</span>}
                                            </span>
                                            {choice.agrees === false && (
                                                <span className="picker-flag" data-stated-other>
                                                    {tu('Importer says :method', { method: String(choice.declared_method || '').toUpperCase() })}
                                                </span>
                                            )}
                                        </span>
                                    </label>
                                </li>
                            ))}
                        </ul>
                    )}
                    {chosenRow?.agrees === false && (
                        <p className="picker-note" data-will-notice>
                            {tu('Loading it here records the cartons as :ship cargo.', { ship: String(chosenRow.shipping_method || '').toUpperCase() })}
                        </p>
                    )}
                </div>

                <div className="modal-footer picker-footer">
                    <span className="picker-count">
                        {rows.length ? `${rows.length} ${tu("shipment(s) can take this group")}` : ''}
                    </span>
                    <div className="picker-actions">
                        <SecondaryButton onClick={onClose}>{tu("Cancel")}</SecondaryButton>
                        <button type="button" className="btn btn-primary" data-group-assign onClick={onAssign} disabled={!chosenRow}>
                            <Check size={17} /> {tu("Add whole group")}
                        </button>
                    </div>
                </div>
            </section>
        </div>
    );
}
