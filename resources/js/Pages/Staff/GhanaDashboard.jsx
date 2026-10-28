import OperationsLayout from '@/Layouts/OperationsLayout';
import { Head, Link } from '@inertiajs/react';
import { BellRing, CalendarClock, ChevronRight, MapPin, Package, Plane, ShieldCheck, Truck } from 'lucide-react';
import { PackageStatusBadge, PageHeading, StatusBadge } from '@/Components/ProductUI';
import { tu } from '@/Hooks/useI18n';

/* Control-tower home for the Ghana operations desk.
 *
 * Same data, same destinations as the screen it replaces (see the notes in
 * DashboardController): "In customs" opens the port team's worklist, the other
 * tiles open the filtered package list. Nothing here invents a figure — every
 * number comes from the props the controller already sends.
 */

function Kpi({ icon: Icon, label, value, tone, href, hint }) {
    const body = (
        <>
            <div className="ct-kpi-top">
                <span className={`ct-kpi-icon ct-tone-${tone}`}><Icon size={17} /></span>
                <span className="ct-kpi-label">{label}</span>
            </div>
            <strong className="ct-kpi-value">{value}</strong>
            <small className="ct-kpi-hint">{hint}</small>
        </>
    );
    return href
        ? <Link className={`ct-kpi ct-kpi-${tone}`} href={href}>{body}</Link>
        : <div className={`ct-kpi ct-kpi-${tone}`}>{body}</div>;
}

function arrivalLine(a) {
    if (a.days_until === null || a.days_until === undefined) return null;
    if (a.days_until === 0) return tu('Arrives today');
    return `${tu('Arrives in')} ${a.days_until} ${a.days_until === 1 ? tu('day') : tu('days')}`;
}

export default function GhanaDashboard({ metrics, recentPackages = [], activeBatches = [], expectedArrivals = [] }) {
    const prepare = expectedArrivals.filter(a => a.arriving_soon);
    const nextArrival = expectedArrivals.find(a => a.days_until !== null && a.days_until >= 0);

    return <OperationsLayout>
        <Head title={tu("Ghana operations")} />

        <div className="ct-strip">
            <div className="ct-strip-copy">
                <span className="ct-eyebrow"><span className="ct-live-dot" aria-hidden="true" />{tu("Ghana operations")}</span>
                <h1>{tu("Arrival & fulfilment desk")}</h1>
                <p>{tu("Manage arrivals, customs, collection and final delivery.")}</p>
            </div>
            <div className="ct-strip-actions">
                {nextArrival && <span className="ct-next-arrival"><CalendarClock size={15} /> {tu("Next arrival")} <strong>{nextArrival.reference}</strong> · {nextArrival.arrival_date}</span>}
                <Link className="btn btn-primary" href={route('batches.index')}><Plane size={17} /> {tu("Incoming shipments")}</Link>
            </div>
        </div>

        <section className="ct-kpis" aria-label={tu("Summary")}>
            <Kpi icon={Plane} label={tu("Active shipments")} value={activeBatches.length} tone="blue" href={route('batches.index')} hint={tu("Open shipments")} />
            <Kpi icon={MapPin} label={tu("Arrived in Ghana")} value={metrics.arrived_ghana} tone="green" href={route('packages.index', { status: 'arrived_ghana' })} hint={tu("Waiting to be cleared")} />
            <Kpi icon={ShieldCheck} label={tu("In customs")} value={metrics.customs} tone="amber" href={route('clearance.index')} hint={tu("Open customs worklist")} />
            <Kpi icon={Truck} label={tu("Ready for collection")} value={metrics.ready} tone="red" href={route('packages.index', { status: 'ready_for_collection' })} hint={tu("Customers can collect")} />
        </section>

        {prepare.length > 0 && (
            <div className="ct-alert" role="status">
                <span className="ct-alert-icon"><BellRing size={19} /></span>
                <div>
                    <strong>{tu("Prepare to receive — arriving within 2 days")}</strong>
                    <p>
                        {prepare.map(a => `${a.reference} ${a.days_until === 0 ? tu('arrives today') : `${tu('arrives in')} ${a.days_until} ${a.days_until === 1 ? tu('day') : tu('days')}`}${a.arrival_date ? ` (${a.arrival_date})` : ''}`).join(' · ')}
                    </p>
                </div>
            </div>
        )}

        <div className="ct-grid">
            <section className="ct-panel ct-panel-wide">
                <div className="ct-panel-head">
                    <div>
                        <h2>{tu("Expected arrivals")}</h2>
                        <p>{tu("Departures headed to Ghana, with their computed arrival date")}</p>
                    </div>
                    <span className="ct-count">{expectedArrivals.length}</span>
                </div>
                <ul className="ct-list">
                    {expectedArrivals.map(a => (
                        <li key={a.id} className={a.arriving_soon ? 'ct-row-soon' : ''}>
                            <div className="ct-row-main">
                                <strong className="ct-mono">{a.reference}</strong>
                                <small>{a.origin} → {a.destination} · {a.packages_count} {tu("packages")} · {a.cartons_count || 0} {tu("cartons")}</small>
                                {a.arrival_date && <small className="ct-row-eta"><CalendarClock size={13} /> {tu("Arrives")} {a.arrival_date}{arrivalLine(a) ? ` · ${arrivalLine(a)}` : ''}</small>}
                            </div>
                            {a.arriving_soon
                                ? <span className="status status-warning"><span className="status-dot" />{tu("Prepare now")}</span>
                                : <StatusBadge status={a.status} />}
                        </li>
                    ))}
                </ul>
                {!expectedArrivals.length && <div className="empty-state"><Plane size={30} /><p>{tu("No departures are headed to Ghana yet.")}</p></div>}
            </section>

            <section className="ct-panel">
                <div className="ct-panel-head">
                    <div>
                        <h2>{tu("Active shipments")}</h2>
                        <p>{tu("Shipments still moving or open at the port")}</p>
                    </div>
                </div>
                <ul className="ct-list ct-list-compact">
                    {activeBatches.map(b => (
                        <li key={b.id}>
                            <Link href={route('batches.index')} className="ct-row-link">
                                <div className="ct-row-main">
                                    <strong className="ct-mono">{b.reference}</strong>
                                    <small>{b.origin} → {b.destination} · {b.packages_count} {tu("packages")}</small>
                                </div>
                                <ChevronRight size={16} />
                            </Link>
                        </li>
                    ))}
                </ul>
                {!activeBatches.length && <div className="empty-state"><Plane size={26} /><p>{tu("No active shipments.")}</p></div>}
            </section>

            <section className="ct-panel ct-panel-wide">
                <div className="ct-panel-head">
                    <div>
                        <h2>{tu("Recently updated packages")}</h2>
                        <p>{tu("Arrival and customer handover queue")}</p>
                    </div>
                    <Link className="ct-link" href={route('packages.index')}>{tu("All packages")} <ChevronRight size={14} /></Link>
                </div>
                <div className="ct-table-wrap">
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
    </OperationsLayout>;
}
