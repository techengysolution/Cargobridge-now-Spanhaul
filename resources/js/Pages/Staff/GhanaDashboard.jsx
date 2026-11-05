import OperationsLayout from '@/Layouts/OperationsLayout';
import { Head, Link, router } from '@inertiajs/react';
import { CalendarClock, ChevronRight, MapPin, Package, Plane, Scale, ShieldCheck, Truck, Check, AlertTriangle } from 'lucide-react';
import { PackageStatusBadge } from '@/Components/ProductUI';
import { tu } from '@/Hooks/useI18n';

/* Ghana operations desk, as a bento grid.
 *
 * Order on a phone is the order of priority: what needs a person now, then
 * the shipments in progress, then the figures, then the recent packages.
 * On a laptop the same tiles sit in four columns. Every number comes from the
 * props the controller sends; nothing is estimated here.
 *
 * Colour carries meaning only: red = delayed, green = on time, amber = prepare,
 * blue = in transit. Indigo is the one clickable accent.
 */

const STAGES = [
    { key: 'departed_china', label: 'Departed China' },
    { key: 'in_transit', label: 'In transit' },
    { key: 'arrived_ghana', label: 'Arrived Ghana' },
    { key: 'customs_clearance', label: 'Customs' },
    { key: 'released', label: 'Released' },
];

const BENTO_CSS = `
.gh-bento { --bg:#F7F9FC; --card:#FFFFFF; --line:#E2E8F0; --ink:#111827; --muted:#6B7280; --accent:#3B82F6; --ok:#15803D; --warn:#B45309; --late:#B91C1C; --transit:#1D4ED8; background: var(--bg); color: var(--ink); padding: 16px; border-radius: 16px; margin: -4px; }
.gh-grid { display: grid; grid-template-columns: 1fr; gap: 16px; }
.gh-tile { background: var(--card); border: 1px solid var(--line); border-radius: 16px; padding: 20px; min-width: 0; box-shadow: 0 2px 4px rgba(0,0,0,.02); }
.gh-tile h3 { margin: 0 0 6px; font-size: 13px; font-weight: 600; color: var(--muted); }
.gh-big { font-size: 28px; font-weight: 700; letter-spacing: -.02em; font-variant-numeric: tabular-nums; line-height: 1.15; }
.gh-sub { font-size: 13px; color: var(--muted); margin: 2px 0 0; }
.gh-head { display: flex; justify-content: space-between; align-items: center; gap: 8px; margin-bottom: 10px; }
.gh-head h3 { margin: 0; }
.gh-action { border-color: #C7D2FE; background: #EEF2FF; }
.gh-action h3 { color: #3730A3; }
.gh-btn { appearance: none; border: 0; background: var(--accent); color: #fff; font: inherit; font-weight: 600; min-height: 44px; padding: 0 16px; border-radius: 10px; cursor: pointer; display: inline-flex; align-items: center; justify-content: center; gap: 6px; white-space: nowrap; }
.gh-btn:hover { filter: brightness(.95); }
.gh-badge { display: inline-block; font-size: 12px; font-weight: 600; padding: 2px 9px; border-radius: 999px; border: 1px solid currentColor; white-space: nowrap; }
.gh-ok { color: var(--ok); } .gh-late { color: var(--late); } .gh-warn { color: var(--warn); } .gh-transit { color: var(--transit); }
.gh-row { border-top: 1px solid var(--line); padding: 12px 0; display: grid; gap: 8px; }
.gh-row .gh-btn { justify-self: start; }
.gh-row:first-of-type { border-top: 0; padding-top: 0; }
.gh-ref { font-weight: 700; font-variant-numeric: tabular-nums; }
.gh-stages { display: grid; grid-template-columns: repeat(5, 1fr); gap: 4px; margin-top: 4px; }
.gh-stages i { height: 6px; border-radius: 4px; background: var(--line); display: block; }
.gh-stages i.done { background: var(--ok); }
.gh-stages i.now { background: var(--transit); }
.gh-stage-labels { display: grid; grid-template-columns: repeat(5, 1fr); gap: 4px; font-size: 11px; color: var(--muted); margin-top: 4px; }
.gh-stage-labels span.now { color: var(--ink); font-weight: 600; }
.gh-kpis { display: grid; grid-template-columns: repeat(2, 1fr); gap: 12px; }
.gh-kpi { display: block; color: inherit; text-decoration: none; }
.gh-kpi .gh-big { font-size: 24px; }
.gh-kpi-note { font-size: 12px; color: var(--muted); margin-top: 4px; }
.gh-empty { color: var(--muted); font-size: 14px; margin: 6px 0 0; }
.gh-table-wrap { overflow-x: auto; }
@media (min-width: 680px) {
  .gh-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  .gh-span-4 { grid-column: 1 / -1; }
}
@media (min-width: 760px) {
  .gh-grid { grid-template-columns: repeat(4, minmax(0, 1fr)); }
  .gh-span-2 { grid-column: span 2; }
  .gh-span-4 { grid-column: span 4; }
  .gh-tall { grid-row: span 2; }
  .gh-kpis { grid-template-columns: repeat(2, 1fr); }
  .gh-stage-labels { font-size: 12px; }
}
`;

function stageIndex(status) {
    const i = STAGES.findIndex(s => s.key === status);
    return i === -1 ? 0 : i;
}

function StageBar({ status }) {
    const now = stageIndex(status);
    return (
        <>
            <div className="gh-stages" aria-hidden="true">
                {STAGES.map((s, i) => <i key={s.key} className={i < now ? 'done' : i === now ? 'now' : ''} />)}
            </div>
            <div className="gh-stage-labels">
                {STAGES.map((s, i) => <span key={s.key} className={i === now ? 'now' : ''}>{tu(s.label)}</span>)}
            </div>
        </>
    );
}

function etaText(a) {
    if (a.delayed) return tu('Overdue');
    if (a.days_until === null || a.days_until === undefined) return null;
    if (a.days_until === 0) return tu('Arrives today');
    return `${tu('Arrives in')} ${a.days_until} ${a.days_until === 1 ? tu('day') : tu('days')}`;
}

function markArrived(batch) {
    const message = tu('Mark :value1 as arrived in Ghana? Customers on this shipment will be notified.', { value1: batch.reference });
    if (!window.confirm(message)) return;
    router.post(route('batches.setStatus', batch.id), { status: 'arrived_ghana' }, { preserveScroll: true });
}

export default function GhanaDashboard({ metrics, bento = {}, recentPackages = [], activeBatches = [], expectedArrivals = [] }) {
    const toAct = expectedArrivals.filter(a => a.can_mark_arrived);
    const delayed = expectedArrivals.filter(a => a.delayed);
    const prepare = expectedArrivals.filter(a => a.arriving_soon && !a.delayed);
    const nextArrival = expectedArrivals.find(a => a.days_until !== null && a.days_until >= 0);

    return <OperationsLayout>
        <Head title={tu("Ghana operations")} />

        <div className="gh-bento">
            <style>{BENTO_CSS}</style>

            <div className="gh-grid">

                {/* 1. Needs you now: the first thing on a phone */}
                <article className="gh-tile gh-action gh-span-2" aria-label={tu("Needs you now")}>
                    <div className="gh-head">
                        <h3>{tu("Needs you now")}</h3>
                        {nextArrival && <span className="gh-sub"><CalendarClock size={14} /> {tu("Next arrival")} <strong>{nextArrival.reference}</strong></span>}
                    </div>
                    {toAct.map(b => (
                        <div className="gh-row" key={b.id}>
                            <div>
                                <div className="gh-ref">{tu("Batch")} {b.reference} {tu("has departed China")}</div>
                                <div className="gh-sub">{b.packages_count} {tu("packages")} · {b.cartons_count || 0} {tu("cartons")} · {b.arrival_date ? `${tu("expected")} ${b.arrival_date}` : ''}</div>
                            </div>
                            <button type="button" className="gh-btn" onClick={() => markArrived(b)}><Check size={16} /> {tu("Mark as arrived")}</button>
                        </div>
                    ))}
                    {delayed.map(a => (
                        <div className="gh-row" key={`late-${a.id}`}>
                            <div>
                                <div className="gh-ref"><AlertTriangle size={14} /> {a.reference} {tu("is past its expected arrival")}</div>
                                <div className="gh-sub">{tu("Expected")} {a.arrival_date} · {a.packages_count} {tu("packages")}</div>
                            </div>
                        </div>
                    ))}
                    {prepare.map(a => (
                        <div className="gh-row" key={`prep-${a.id}`}>
                            <div>
                                <div className="gh-ref"><CalendarClock size={14} /> {tu("Prepare to receive")} {a.reference}</div>
                                <div className="gh-sub">{etaText(a)} · {a.arrival_date}</div>
                            </div>
                        </div>
                    ))}
                    {!toAct.length && !delayed.length && !prepare.length && <p className="gh-empty">{tu("Nothing needs you right now.")}</p>}
                </article>

                {/* 2. Shipments in progress: the progress tile replaces the map (no GPS is stored) */}
                <article className="gh-tile gh-span-2 gh-tall" aria-label={tu("Shipments in progress")}>
                    <div className="gh-head">
                        <h3>{tu("Shipments in progress")}</h3>
                        <Link className="gh-sub" href={route('batches.index')}>{tu("All shipments")} <ChevronRight size={14} /></Link>
                    </div>
                    {expectedArrivals.map(a => (
                        <div className="gh-row" key={a.id}>
                            <div className="gh-head" style={{ marginBottom: 0 }}>
                                <div>
                                    <div className="gh-ref">{a.reference}</div>
                                    <div className="gh-sub">{a.origin} → {a.destination} · {a.packages_count} {tu("packages")}</div>
                                </div>
                                {a.delayed
                                    ? <span className="gh-badge gh-late">{tu("Delayed")}</span>
                                    : <span className="gh-badge gh-ok">{tu("On time")}</span>}
                            </div>
                            <StageBar status={a.status} />
                            {a.arrival_date && <div className="gh-sub"><CalendarClock size={13} /> {tu("Expected")} {a.arrival_date}{etaText(a) ? ` · ${etaText(a)}` : ''}</div>}
                        </div>
                    ))}
                    {!expectedArrivals.length && <p className="gh-empty">{tu("No departures are headed to Ghana yet.")}</p>}
                </article>

                {/* 3. Figures: small tiles, each one a link to the list behind it */}
                <div className="gh-kpis gh-span-2">
                    <Link className="gh-tile gh-kpi metric-card" href={route('packages.index', { status: 'arrived_ghana' })}>
                        <span className="gh-sub"><MapPin size={14} /> {tu("Arrived in Ghana")}</span>
                        <div className="gh-big">{metrics.arrived_ghana}</div>
                        <div className="gh-kpi-note">{tu("Waiting to be cleared")}</div>
                    </Link>
                    <Link className="gh-tile gh-kpi metric-card" href={route('clearance.index')}>
                        <span className="gh-sub"><ShieldCheck size={14} /> {tu("In customs")}</span>
                        <div className="gh-big">{metrics.customs}</div>
                        <div className="gh-kpi-note">{tu("Open customs worklist")}</div>
                    </Link>
                    <Link className="gh-tile gh-kpi metric-card" href={route('packages.index', { status: 'ready_for_collection' })}>
                        <span className="gh-sub"><Truck size={14} /> {tu("Ready for collection")}</span>
                        <div className="gh-big">{metrics.ready}</div>
                        <div className="gh-kpi-note">{tu("Customers can collect")}</div>
                    </Link>
                    <div className="gh-tile gh-kpi">
                        <span className="gh-sub"><Scale size={14} /> {tu("Weight in transit")}</span>
                        <div className="gh-big">{Number(bento.in_transit_weight_kg || 0).toFixed(1)} <small style={{ fontSize: 14 }}>kg</small></div>
                        <div className="gh-kpi-note">{tu("On departed and moving shipments")}</div>
                    </div>
                    <div className="gh-tile gh-kpi">
                        <span className="gh-sub"><Plane size={14} /> {tu("Loaded today")}</span>
                        <div className="gh-big">{bento.loaded_today ?? 0}</div>
                        <div className="gh-kpi-note">{tu("Packages marked loaded")}</div>
                    </div>
                    <div className="gh-tile gh-kpi">
                        <span className="gh-sub"><AlertTriangle size={14} /> {tu("Awaiting action")}</span>
                        <div className="gh-big">{bento.awaiting_action ?? 0}</div>
                        <div className="gh-kpi-note">{tu("Unidentified or damaged")}</div>
                    </div>
                </div>

                {/* 4. Recent packages: the table stays, in a tile of its own */}
                <section className="gh-tile gh-span-4" aria-label={tu("Recently updated packages")}>
                    <div className="gh-head">
                        <h3>{tu("Recently updated packages")}</h3>
                        <Link className="gh-sub" href={route('packages.index')}>{tu("All packages")} <ChevronRight size={14} /></Link>
                    </div>
                    <div className="gh-table-wrap">
                        <table className="ct-table">
                            <thead>
                                <tr><th>{tu("Package")}</th><th>{tu("Customer")}</th><th>{tu("Status")}</th><th className="ct-num">{tu("Updated")}</th></tr>
                            </thead>
                            <tbody>
                                {recentPackages.slice(0, 6).map(pkg => (
                                    <tr key={pkg.id}>
                                        <td><strong className="ct-mono">{pkg.internal_id}</strong><small>{pkg.description}</small></td>
                                        <td>{pkg.customer}</td>
                                        <td><PackageStatusBadge status={pkg.status} /></td>
                                        <td className="ct-num ct-muted">{pkg.updated_at}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                    {!recentPackages.length && <div className="empty-state"><Package size={30} /><p>{tu("No package activity.")}</p></div>}
                </section>
            </div>
        </div>
    </OperationsLayout>;
}
