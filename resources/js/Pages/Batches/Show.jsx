import OperationsLayout from '@/Layouts/OperationsLayout';
import { Head, router, usePage } from '@inertiajs/react';
import { AlertTriangle, ArrowLeft, Boxes, ChevronDown, FileDown, FileText, Layers, Package, PackageMinus, Plane, Ship, Trash2 } from 'lucide-react';
import { MethodBadge, PackageStatusBadge, PageHeading, SecondaryButton, StatusBadge } from '@/Components/ProductUI';
import { Link } from '@inertiajs/react';
import { t, tu } from '@/Hooks/useI18n';
import { useEffect, useState } from 'react';

/**
 * One shipment, opened.
 *
 * The owner, 29 September 2026: *"When I press on a shipment batch it should be
 * able to open that batch and give me items of that batch."* And, in the same
 * message, how those items are to be read:
 *
 *   *"The consolidate group simply is a group of packages that belongs to one
 *    owner … both the single item and the consolidated item will be in the same
 *    shipment batch … A shipment batch may have multiple consolidated carton of
 *    goods from different importers."*
 *
 * So the page reads importer by importer. Inside an importer, a consolidated
 * group is ONE unit with its own line of figures and its cartons underneath it;
 * that importer's loose cartons sit beside it as Singles. A carton can be taken
 * off on its own, and a whole group can be taken off at once — the owner chose
 * both on 29 September, because "a mistake must be reversible".
 *
 * The figures lead with the measure the cargo is charged on — CBM for a sea
 * shipment, kilograms for an air one (CargoMeasure) — the same rule as the
 * shipment list and the printed documents.
 */
function LoadFigures({ cbm, weight, leadMeasure }) {
    const volume = { key: 'cbm', text: `${Number(cbm || 0).toFixed(3)} CBM` };
    const mass = { key: 'weight', text: `${Number(weight || 0).toFixed(2)} kg` };
    const pair = leadMeasure === 'cbm' ? [volume, mass] : [mass, volume];

    return (
        <span className="batch-card-figures" style={{ display: 'inline-flex', flexWrap: 'wrap', gap: '4px 14px' }}>
            <span><b>{pair[0].text}</b></span>
            <span style={{ color: '#6F767D' }}>{pair[1].text}</span>
        </span>
    );
}

function CartonRow({ pkg, canManage, onRemove, removing }) {
    return (
        <tr>
            <td>
                <strong>{pkg.internal_id}</strong>
                <small style={{ display: 'block', color: '#6F767D' }}>{pkg.tracking}</small>
            </td>
            <td>{pkg.mark || '—'}</td>
            <td>{pkg.description || '—'}</td>
            <td className="num">{pkg.cartons}</td>
            <td className="num">{pkg.weight !== null ? `${Number(pkg.weight).toFixed(2)} kg` : '—'}</td>
            <td className="num">{Number(pkg.cbm || 0).toFixed(3)}</td>
            <td><PackageStatusBadge status={pkg.status} /></td>
            {canManage && (
                <td className="num">
                    <button
                        type="button"
                        className="icon-btn"
                        aria-label={`${tu('Take off shipment')}: ${pkg.internal_id}`}
                        title={tu('Take off shipment')}
                        disabled={removing}
                        onClick={() => onRemove(pkg)}
                    >
                        <PackageMinus size={16} />
                    </button>
                </td>
            )}
        </tr>
    );
}

function GroupCard({ group, canManage, onRemoveGroup, onRemoveCarton, removing }) {
    return (
        <div className="panel" style={{ marginTop: 10 }} data-cargo-group={group.reference}>
            <div className="panel-head border-head">
                <div>
                    <h3 style={{ display: 'flex', alignItems: 'center', gap: 8, flexWrap: 'wrap' }}>
                        <Layers size={16} /> {group.reference || tu('Group')}
                        {group.status && <StatusBadge status={group.status} />}
                    </h3>
                    <p>
                        {group.packages_count} {tu('packages')} · {group.cartons} {tu('cartons')} ·{' '}
                        {Number(group.cbm || 0).toFixed(3)} CBM · {Number(group.weight || 0).toFixed(2)} kg
                    </p>
                </div>
                {canManage && (
                    <button
                        type="button"
                        className="btn btn-secondary btn-sm"
                        disabled={removing}
                        onClick={() => onRemoveGroup(group)}
                    >
                        <Trash2 size={14} /> {tu('Take group off')}
                    </button>
                )}
            </div>
            <div className="table-wrap">
                <table className="data-table" data-cargo-table="group">
                    <thead>
                        <tr>
                            <th>{tu('Carton')}</th>
                            <th>{tu('Mark')}</th>
                            <th>{tu('Description')}</th>
                            <th className="num">{tu('Ctns')}</th>
                            <th className="num">{tu('Weight')}</th>
                            <th className="num">{tu('CBM')}</th>
                            <th>{tu('Status')}</th>
                            {canManage && <th />}
                        </tr>
                    </thead>
                    <tbody>
                        {group.packages.map(pkg => (
                            <CartonRow key={pkg.id} pkg={pkg} canManage={canManage} removing={removing} onRemove={onRemoveCarton} />
                        ))}
                    </tbody>
                </table>
            </div>
        </div>
    );
}

/* One door for the manifest: print or PDF, instead of two big buttons. */
function PrintMenu({ documents }) {
    return (
        <details className="batch-print-menu" style={{ position: 'relative' }}>
            <summary className="btn btn-secondary" style={{ listStyle: 'none', cursor: 'pointer', minHeight: 44, display: 'inline-flex', alignItems: 'center', gap: 6 }}>
                <FileText size={16} /> {tu('Print manifest')} <ChevronDown size={14} />
            </summary>
            <div style={{ position: 'absolute', right: 0, top: '100%', marginTop: 4, background: '#fff', border: '1px solid #e5e0d6', borderRadius: 10, boxShadow: '0 8px 24px rgba(0,0,0,.12)', zIndex: 40, minWidth: 200, padding: 6 }}>
                <a href={documents.manifest} target="_blank" rel="noopener noreferrer" style={{ display: 'flex', gap: 8, padding: '12px 10px', color: '#1f2a37', textDecoration: 'none', minHeight: 44, alignItems: 'center' }}><FileText size={15} /> {tu('Print')}</a>
                <a href={documents.manifest_pdf} style={{ display: 'flex', gap: 8, padding: '12px 10px', color: '#1f2a37', textDecoration: 'none', minHeight: 44, alignItems: 'center' }}><FileDown size={15} /> {tu('Download PDF')}</a>
            </div>
        </details>
    );
}

const CARGO_STATUSES = ['open_for_assignment', 'scheduled', 'loading'];
const PAGE = 20;

function packageMatches(pkg, q) {
    if (!q) return true;
    return [pkg.tracking, pkg.internal_id, pkg.mark, pkg.description]
        .filter(Boolean).join(' ').toLowerCase().includes(q);
}

export default function BatchShow({ batch, cargo, leadMeasure, canManage, addableGroups = [], documents }) {
    const { flash } = usePage().props;
    const [busy, setBusy] = useState(false);
    const [groupsOpen, setGroupsOpen] = useState(() => typeof window !== 'undefined' && window.location.hash === '#add-groups' && addableGroups.length > 0);
    const [noGroupsNote, setNoGroupsNote] = useState(false);
    const [query, setQuery] = useState('');
    const [tab, setTab] = useState('all');
    const [openImporters, setOpenImporters] = useState({});
    const [shownPer, setShownPer] = useState({});
    const [picked, setPicked] = useState([]);

    /* The row menu's "Add a group" opens this page with #add-groups. Inertia
       renders after the browser has already looked for that anchor, so the jump
       is made here — once, when the page arrives. */
    useEffect(() => {
        if (window.location.hash !== '#add-groups') return;
        const target = document.getElementById('add-groups');
        if (target) target.scrollIntoView({ block: 'start' });
    }, []);

    if (!batch) return null;
    const canAddCargo = CARGO_STATUSES.includes(batch.status);
    const q = query.trim().toLowerCase();

    const totals = cargo?.totals || { packages: 0, cartons: 0, weight: 0, cbm: 0 };

    const takeOffCarton = pkg => {
        if (!window.confirm(`${tu('Take')} ${pkg.internal_id} ${tu('off this shipment? It stays in the warehouse and can be added again.')}`)) return;
        setBusy(true);
        router.delete(route('batches.packages.detach', [batch.id, pkg.id]), { preserveScroll: true, onFinish: () => setBusy(false) });
    };

    const takeOffGroup = group => {
        if (!window.confirm(`${tu('Take group')} ${group.reference} ${tu('off this shipment? All its cartons stay in the warehouse and can be added again.')}`)) return;
        setBusy(true);
        router.delete(route('batches.groups.detach', [batch.id, group.id]), { preserveScroll: true, onFinish: () => setBusy(false) });
    };

    const togglePick = id => setPicked(p => (p.includes(id) ? p.filter(x => x !== id) : [...p, id]));

    const takeOffPicked = () => {
        if (picked.length === 0) return;
        if (!window.confirm(`${tu('Take off')} ${picked.length} ${tu('packages from this shipment? They stay in the warehouse and can be added again.')}`)) return;
        setBusy(true);
        router.post(route('batches.packages.detachMany', batch.id), { ids: picked }, {
            preserveScroll: true,
            onSuccess: () => setPicked([]),
            onFinish: () => setBusy(false),
        });
    };

    /* A whole group whose cartons the importer said travel differently. The
       owner, 30 September 2026, asked whether the same prompt-and-allow covers a
       group and answered "Yes": the desk is warned, names it, and if it insists
       the group loads and its cartons' records follow the shipment. */
    const addGroup = group => {
        const insist = group.agrees === false;
        if (insist) {
            const question = `${group.against_sentence || ''} ${tu('Load this whole group anyway? Every carton in it will be recorded as :ship cargo.', { ship: String(batch.shipping_method || '').toUpperCase() })}`;
            if (!window.confirm(question.trim())) return;
        }
        setBusy(true);
        router.post(route('batches.groups.attach', [batch.id, group.id]), insist ? { insist: true } : {}, { preserveScroll: true, onFinish: () => setBusy(false) });
    };

    return (
        <OperationsLayout>
            <Head title={`${tu('Shipment')} ${batch.reference}`} />
            <style>{`
                .batch-phone-only{display:none}
                .batch-advance-bar{display:none}
                .batch-singles-cards{display:none}
                @media (max-width:720px){
                    .batch-desktop-only{display:none !important}
                    .batch-phone-only{display:block}
                    .batch-singles-table{display:none}
                    .batch-singles-cards{display:block}
                    .batch-page{padding-bottom:160px}
                    .batch-advance-bar{display:flex;position:fixed;left:0;right:0;bottom:64px;padding:10px 12px;background:#fff;border-top:1px solid #e5e0d6;z-index:30;gap:8px}
                    .batch-phone-head{position:sticky;top:0;z-index:20;background:#f6f3ec;padding:10px 0 10px;border-bottom:1px solid #e5e0d6;margin-bottom:10px}
                }
            `}</style>
            <div className="batch-page">
            {/* Spec: Route & Progress hero, then Manifest Summary. */}
            <style>{`
                .bh-grid { display: grid; grid-template-columns: 1fr; gap: 16px; margin: 0 0 16px; }
                .bh-tile { background: #fff; border: 1px solid #E2E8F0; border-radius: 16px; padding: 20px; box-shadow: 0 2px 4px rgba(0,0,0,.02); min-width: 0; }
                .bh-title { margin: 0 0 12px; font-size: 11px; font-weight: 600; letter-spacing: .05em; text-transform: uppercase; color: #64748B; }
                .bh-route { font-size: 24px; font-weight: 700; color: #0F172A; line-height: 1.2; overflow-wrap: anywhere; }
                .bh-steps { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 8px; margin-top: 18px; }
                .bh-step { font-size: 12px; color: #64748B; line-height: 1.3; }
                .bh-step i { display: block; height: 6px; border-radius: 4px; background: #E2E8F0; margin-bottom: 6px; }
                .bh-step.done i { background: #10B981; }
                .bh-step.now i { background: #3B82F6; }
                .bh-step.now { color: #0F172A; font-weight: 600; }
                .bh-figs { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 14px; }
                .bh-fig { background: #F7F9FC; border-radius: 12px; padding: 12px; }
                .bh-fig strong { display: block; font-size: 20px; color: #0F172A; }
                .bh-fig span { font-size: 12px; color: #64748B; }
                @media (min-width: 900px) { .bh-grid { grid-template-columns: 2fr 1fr; } }
            `}</style>
            <div className="bh-grid">
                <section className="bh-tile">
                    <h2 className="bh-title">{tu('Route & progress')}</h2>
                    <div className="bh-route">{batch.origin} → {batch.destination}</div>
                    <div className="bh-steps">
                        {[['departed_china', tu('Departed China')], ['in_transit', tu('In transit')], ['arrived_ghana', tu('Arrived Ghana')], ['customs_clearance', tu('Customs')]].map(([key, label], i, all) => {
                            const reached = batch.status === 'closed' ? all.length : all.findIndex(([k]) => k === batch.status);
                            const cls = i < reached ? 'done' : i === reached ? 'now' : '';
                            return <div key={key} className={`bh-step ${cls}`}><i />{label}</div>;
                        })}
                    </div>
                </section>
                <section className="bh-tile">
                    <h2 className="bh-title">{tu('Manifest summary')}</h2>
                    <div className="bh-figs">
                        <div className="bh-fig"><strong>{totals.packages}</strong><span>{tu('Packages')}</span></div>
                        <div className="bh-fig"><strong>{Number(totals.weight).toFixed(2)} kg</strong><span>{tu('Total weight')}</span></div>
                        <div className="bh-fig"><strong>{Number(totals.cbm).toFixed(3)}</strong><span>{tu('Total CBM')}</span></div>
                        <div className="bh-fig"><strong>{totals.cartons}</strong><span>{tu('Cartons')}</span></div>
                    </div>
                    <PrintMenu documents={documents} />
                </section>
            </div>
            <div className="batch-phone-only batch-phone-head">
                <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'flex-start', gap: 10 }}>
                    <div style={{ minWidth: 0 }}>
                        <div style={{ fontSize: 12.5, color: '#6F767D' }}>{batch.reference}</div>
                        <div style={{ fontSize: 17, fontWeight: 700, lineHeight: 1.25 }}>{batch.origin} → {batch.destination}</div>
                    </div>
                    <StatusBadge status={batch.status} />
                </div>
                <div style={{ fontSize: 13, color: '#4d5b70', marginTop: 4 }}>
                    {totals.packages} {tu('pkg')} • {totals.cartons} {tu('ctns')} • {Number(totals.cbm).toFixed(3)} CBM • {Number(totals.weight).toFixed(2)} kg
                </div>
                <div style={{ display: 'flex', gap: 8, marginTop: 8, flexWrap: 'wrap' }}>
                    {canManage && canAddCargo && (
                        <Link className="btn btn-secondary btn-sm" href={route('batches.index', { add: batch.id })} style={{ minHeight: 44, display: 'inline-flex', alignItems: 'center' }}>
                            <Package size={15} /> {tu('Add packages')}
                        </Link>
                    )}
                    <PrintMenu documents={documents} />
                </div>
            </div>

            {noGroupsNote && (
                <div role="dialog" aria-modal="true" onClick={() => setNoGroupsNote(false)} style={{ position: 'fixed', inset: 0, background: 'rgba(15,23,42,.45)', zIndex: 60, display: 'flex', alignItems: 'center', justifyContent: 'center', padding: 20 }}>
                    <div onClick={e => e.stopPropagation()} style={{ background: '#fff', borderRadius: 14, padding: 20, maxWidth: 360, width: '100%' }}>
                        <h3 style={{ margin: '0 0 8px' }}>{tu('No group is eligible')}</h3>
                        <p style={{ margin: '0 0 16px', color: '#4d5b70' }}>
                            {batch.status === 'closed' ? tu('This shipment is closed, so it can take no more cargo.') : tu('No groups are currently eligible for this shipment.')}
                        </p>
                        <button type="button" className="btn btn-primary" style={{ width: '100%', minHeight: 44 }} onClick={() => setNoGroupsNote(false)}>{tu('OK')}</button>
                    </div>
                </div>
            )}
            <div className="batch-desktop-only">
            <PageHeading
                eyebrow={tu('Shipment operations')}
                title={batch.reference}
                description={`${batch.origin} → ${batch.destination}`}
                actions={
                    <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
                        {canManage && canAddCargo && (
                            <button
                                type="button"
                                className="btn btn-primary"
                                data-jump-to-groups
                                onClick={() => {
                                    if (addableGroups.length === 0) { setNoGroupsNote(true); return; }
                                    setGroupsOpen(true);
                                    setTimeout(() => document.getElementById('add-groups')?.scrollIntoView({ behavior: 'smooth', block: 'start' }), 0);
                                }}
                            >
                                <Boxes size={17} /> {tu('Add consolidated group')}
                            </button>
                        )}
                        <PrintMenu documents={documents} />
                    </div>
                }
            />
            </div>

            {flash?.success && <div className="flash" role="status">{flash.success}</div>}
            {flash?.error && <div className="flash flash-error" role="alert">{flash.error}</div>}

            <div className="summary-row batch-desktop-only">
                <div className="summary-tile">
                    <span className="batch-mode batch-mode-blue"><MethodBadge method={batch.shipping_method} /></span>
                    <span><small>{tu('Mode')}</small><strong>{batch.shipping_method === 'sea' ? tu('Sea') : tu('Air')}</strong></span>
                </div>
                <div className="summary-tile">
                    <span className="batch-mode batch-mode-teal"><Package size={19} /></span>
                    <span><small>{tu('Cartons')}</small><strong>{totals.cartons}</strong></span>
                </div>
                <div className="summary-tile">
                    <span className="batch-mode batch-mode-amber"><Boxes size={19} /></span>
                    <span>
                        <small>{leadMeasure === 'cbm' ? tu('Volume (charged on)') : tu('Weight (charged on)')}</small>
                        <strong>{leadMeasure === 'cbm' ? `${Number(totals.cbm).toFixed(3)} CBM` : `${Number(totals.weight).toFixed(2)} kg`}</strong>
                        <small style={{ display: 'block' }}>
                            {leadMeasure === 'cbm' ? `${Number(totals.weight).toFixed(2)} kg` : `${Number(totals.cbm).toFixed(3)} CBM`}
                        </small>
                    </span>
                </div>
                <div className="summary-tile">
                    <span className="batch-mode"><StatusBadge status={batch.status} /></span>
                    <span><small>{tu('Status')}</small><strong>{totals.packages} {tu('packages')}</strong></span>
                </div>
            </div>

            <div className="panel">
                <div className="panel-head border-head">
                    <div>
                        <h2>{tu('What is on this shipment')}</h2>
                        <p>{tu('Read importer by importer. A consolidated group is one unit; loose cartons sit beside it.')}</p>
                    </div>
                    <Link className="btn btn-secondary btn-sm" href={route('batches.index')}>
                        <ArrowLeft size={14} /> {tu('All shipments')}
                    </Link>
                </div>

                {totals.packages === 0 && (
                    <div className="empty-state">
                        <Plane size={28} />
                        <h3>{tu('Nothing is on this shipment yet')}</h3>
                        <p>{tu('Add loose cartons from the picker on the shipments list, or a whole group below.')}</p>
                    </div>
                )}

                <div className="batch-cargo-tools" style={{ marginTop: 12, display: 'grid', gap: 8 }}>
                    <input
                        type="search"
                        value={query}
                        onChange={e => setQuery(e.target.value)}
                        placeholder={tu('Search tracking no., importer or mark')}
                        aria-label={tu('Search this shipment')}
                        style={{ width: '100%', minHeight: 44, padding: '10px 12px', border: '1px solid #d9d3c7', borderRadius: 10, fontSize: 15, background: '#fff', boxSizing: 'border-box' }}
                    />
                    <div role="tablist" aria-label={tu('Show')} style={{ display: 'flex', gap: 6, flexWrap: 'wrap' }}>
                        {[['all', tu('All')], ['singles', tu('Singles')], ['groups', tu('Consolidated groups')]].map(([key, label]) => (
                            <button
                                key={key}
                                type="button"
                                role="tab"
                                aria-selected={tab === key}
                                onClick={() => setTab(key)}
                                style={{ minHeight: 40, padding: '8px 14px', borderRadius: 999, border: '1px solid #d9d3c7', background: tab === key ? '#16324f' : '#fff', color: tab === key ? '#fff' : '#1f2a37', fontSize: 14, cursor: 'pointer' }}
                            >
                                {label}
                            </button>
                        ))}
                    </div>
                </div>

                {cargo?.importers?.map(entry => {
                    const importerKey = entry.customer.id;
                    const importerMatch = !q || `${entry.customer.name} ${entry.customer.code || ''}`.toLowerCase().includes(q);
                    const singles = (tab === 'groups' ? [] : entry.singles).filter(pkg => importerMatch || packageMatches(pkg, q));
                    const groups = tab === 'singles' ? [] : entry.groups.filter(group => importerMatch || String(group.reference || '').toLowerCase().includes(q));
                    if (singles.length + groups.length === 0 && (q || tab !== 'all')) return null;

                    const isOpen = !!openImporters[importerKey] || !!q;
                    const shown = shownPer[importerKey] || PAGE;

                    return (
                        <section
                            key={importerKey}
                            className="cargo-importer"
                            data-cargo-importer={entry.customer.code || entry.customer.name}
                            style={{ marginTop: 14, border: '1px solid #e5e0d6', borderRadius: 12, background: '#fff', overflow: 'hidden' }}
                        >
                            <button
                                type="button"
                                aria-expanded={isOpen}
                                onClick={() => setOpenImporters(o => ({ ...o, [importerKey]: !isOpen }))}
                                style={{ width: '100%', display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 10, padding: '14px', minHeight: 56, background: 'none', border: 0, textAlign: 'left', cursor: 'pointer', color: '#1f2a37' }}
                            >
                                <span style={{ minWidth: 0 }}>
                                    <strong style={{ display: 'block', fontSize: 16 }}>
                                        {entry.customer.name}{entry.customer.code ? ` (${entry.customer.code})` : ''}
                                    </strong>
                                    <span style={{ fontSize: 13, color: '#6F767D' }}>
                                        {entry.packages_count} {tu('packages')} · {entry.cartons} {tu('cartons')}
                                    </span>
                                </span>
                                <ChevronDown size={18} style={{ flexShrink: 0, transform: isOpen ? 'rotate(180deg)' : 'none', transition: 'transform .15s' }} />
                            </button>

                            {isOpen && (
                                <div style={{ borderTop: '1px solid #e5e0d6', padding: 10 }}>
                                    {groups.map(group => (
                                        <GroupCard
                                            key={group.id}
                                            group={group}
                                            canManage={canManage}
                                            removing={busy}
                                            onRemoveGroup={takeOffGroup}
                                            onRemoveCarton={takeOffCarton}
                                        />
                                    ))}

                                    {singles.length > 0 && (
                                        <>
                                            <div style={{ fontSize: 12, textTransform: 'uppercase', letterSpacing: 0.4, color: '#6F767D', margin: '6px 2px' }}>
                                                {tu('Singles')} · {singles.length}
                                            </div>
                                            <ul style={{ listStyle: 'none', margin: 0, padding: 0 }} data-singles-cards>
                                                {singles.slice(0, shown).map(pkg => (
                                                    <li key={pkg.id} style={{ display: 'flex', gap: 10, alignItems: 'flex-start', border: '1px solid #e5e0d6', borderRadius: 12, padding: 12, marginBottom: 8, background: '#fff' }}>
                                                        {canManage && (
                                                            <input
                                                                type="checkbox"
                                                                checked={picked.includes(pkg.id)}
                                                                onChange={() => togglePick(pkg.id)}
                                                                aria-label={`${tu('Select')} ${pkg.tracking || pkg.internal_id}`}
                                                                style={{ width: 22, height: 22, marginTop: 2, flexShrink: 0 }}
                                                            />
                                                        )}
                                                        <div style={{ minWidth: 0, flex: 1 }}>
                                                            <div style={{ display: 'flex', justifyContent: 'space-between', gap: 8 }}>
                                                                <strong style={{ wordBreak: 'break-all' }}>{pkg.tracking || pkg.internal_id}</strong>
                                                                <span style={{ fontSize: 12, color: '#6F767D', whiteSpace: 'nowrap' }}>{pkg.cartons} {tu('ctn')}</span>
                                                            </div>
                                                            <div style={{ fontSize: 13, color: '#4d5b70', marginTop: 4 }}>
                                                                {pkg.mark || '—'} • {pkg.description || '—'}
                                                            </div>
                                                            <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', marginTop: 6, fontSize: 12.5, color: '#6F767D', gap: 8 }}>
                                                                <span>{Number(pkg.weight || 0).toFixed(2)} kg • {Number(pkg.cbm || 0).toFixed(3)} CBM</span>
                                                                {canManage && (
                                                                    <button type="button" className="btn btn-secondary btn-sm" disabled={busy} onClick={() => takeOffCarton(pkg)} style={{ minHeight: 40 }}>
                                                                        {tu('Take off')}
                                                                    </button>
                                                                )}
                                                            </div>
                                                        </div>
                                                    </li>
                                                ))}
                                            </ul>
                                            {singles.length > shown && (
                                                <button
                                                    type="button"
                                                    className="btn btn-secondary"
                                                    onClick={() => setShownPer(s => ({ ...s, [importerKey]: shown + PAGE }))}
                                                    style={{ width: '100%', minHeight: 44, marginTop: 6 }}
                                                >
                                                    {tu('Load more packages')} ({singles.length - shown} {tu('left')})
                                                </button>
                                            )}
                                        </>
                                    )}
                                </div>
                            )}
                        </section>
                    );
                })}

                {canManage && picked.length > 0 && (
                    <div
                        className="batch-bulk-bar"
                        role="region"
                        aria-label={tu('Selected packages')}
                        style={{ position: 'fixed', left: 12, right: 12, bottom: 128, zIndex: 35, background: '#16324f', color: '#fff', borderRadius: 14, padding: '10px 12px', display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 10, boxShadow: '0 8px 24px rgba(0,0,0,.25)' }}
                    >
                        <strong>{picked.length} {tu('selected')}</strong>
                        <div style={{ display: 'flex', gap: 8 }}>
                            <button type="button" onClick={() => setPicked([])} style={{ background: 'transparent', color: '#fff', border: '1px solid rgba(255,255,255,.4)', borderRadius: 10, minHeight: 44, padding: '0 12px' }}>
                                {tu('Clear')}
                            </button>
                            <button type="button" disabled={busy} onClick={takeOffPicked} style={{ background: '#fff', color: '#b42318', border: 0, borderRadius: 10, minHeight: 44, padding: '0 14px', fontWeight: 600 }}>
                                {tu('Take off selected packages')}
                            </button>
                        </div>
                    </div>
                )}

                {cargo?.unclaimed?.length > 0 && (
                    <section style={{ marginTop: 14 }} data-cargo-importer="unclaimed">
                        <div className="panel-head"><div><h3 style={{ margin: 0 }}>{tu('Unclaimed')}</h3><p>{tu('Cartons on this shipment with no importer attached yet.')}</p></div></div>
                        {cargo.unclaimed.map(entry => (
                            <div key="unclaimed" className="panel" style={{ marginTop: 10 }}>
                                <div className="table-wrap">
                                    <table className="data-table">
                                        <thead>
                                            <tr><th>{tu('Carton')}</th><th>{tu('Mark')}</th><th>{tu('Description')}</th><th className="num">{tu('Ctns')}</th></tr>
                                        </thead>
                                        <tbody>
                                            {entry.singles.map(pkg => (
                                                <tr key={pkg.id}>
                                                    <td><strong>{pkg.internal_id}</strong><small style={{ display: 'block', color: '#6F767D' }}>{pkg.tracking}</small></td>
                                                    <td>{pkg.mark || '—'}</td>
                                                    <td>{pkg.description || '—'}</td>
                                                    <td className="num">{pkg.cartons}</td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        ))}
                    </section>
                )}
            </div>

            {canManage && canAddCargo && (
                <div className="panel" data-add-groups id="add-groups" style={{ scrollMarginTop: 12 }}>
                    <div className="panel-head border-head" style={{ alignItems: 'center' }}>
                        <h2 style={{ margin: 0 }}>{tu('Consolidated groups')}</h2>
                        {batch.status !== 'closed' && (
                            <button
                                type="button"
                                className="btn btn-primary btn-sm"
                                data-add-group-button
                                onClick={() => (addableGroups.length ? setGroupsOpen(o => !o) : setNoGroupsNote(true))}
                                style={{ minHeight: 40 }}
                            >
                                <Boxes size={14} /> {tu('Add consolidated group')}
                            </button>
                        )}
                    </div>
                    {groupsOpen && addableGroups.length > 0 && (
                    <div className="table-wrap">
                        <table className="data-table">
                            <thead>
                                <tr>
                                    <th>{tu('Group')}</th>
                                    <th>{tu('Importer')}</th>
                                    <th className="num">{tu('Packages')}</th>
                                    <th className="num">{tu('Cartons')}</th>
                                    <th className="num">{tu('CBM')}</th>
                                    <th className="num">{tu('Weight')}</th>
                                    <th>{tu('Stated method')}</th>
                                    <th />
                                </tr>
                            </thead>
                            <tbody>
                                {addableGroups.map(group => (
                                    <tr key={group.id} data-group-agrees={group.agrees === false ? 'no' : 'yes'}>
                                        <td><strong>{group.reference}</strong></td>
                                        <td>{group.customer}{group.customer_code ? ` (${group.customer_code})` : ''}</td>
                                        <td className="num">{group.packages_count}</td>
                                        <td className="num">{group.cartons}</td>
                                        <td className="num">{Number(group.cbm || 0).toFixed(3)}</td>
                                        <td className="num">{Number(group.weight || 0).toFixed(2)}</td>
                                        <td>
                                            {group.agrees === false
                                                ? <span className="picker-flag" data-stated-other>{tu('Importer says :method', { method: String(group.declared_method || '').toUpperCase() })}</span>
                                                : <span className="muted-cell">{String(group.declared_method || '').toUpperCase()}</span>}
                                        </td>
                                        <td className="num">
                                            <button type="button" className="btn btn-secondary btn-sm" disabled={busy} onClick={() => addGroup(group)}>
                                                {group.agrees === false ? tu('Load anyway') : tu('Add to shipment')}
                                            </button>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                    )}
                </div>
            )}

            {batch.shipping_method === 'sea' ? null : <span style={{ display: 'none' }}><Ship size={0} /></span>}
            {canManage && batch.status !== 'closed' && (
                <div className="batch-advance-bar">
                    <button type="button" className="btn btn-primary" style={{ flex: 1, minHeight: 48 }} disabled={busy}
                        onClick={() => router.post(route('batches.advance', batch.id), {}, { preserveScroll: true })}>
                        {tu('Advance stage')}
                    </button>
                </div>
            )}
            </div>
        </OperationsLayout>
    );
}
