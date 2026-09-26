import OperationsLayout from '@/Layouts/OperationsLayout';
import { Head, Link } from '@inertiajs/react';
import { BellRing, CalendarClock, MapPin, Package, Plane, ShieldCheck, Truck } from 'lucide-react';
import { PackageStatusBadge, PageHeading, StatusBadge } from '@/Components/ProductUI';
import { tu } from '@/Hooks/useI18n';

function Tile({ icon: Icon, label, value, color }) {
    return <div className="metric-card"><div className={`metric-icon metric-${color}`}><Icon size={20} /></div><div className="metric-copy"><span>{label}</span><strong>{value}</strong><small>{tu("Ghana operations")}</small></div></div>;
}

export default function GhanaDashboard({ metrics, recentPackages, activeBatches, expectedArrivals = [] }) {
    const prepare = expectedArrivals.filter(a => a.arriving_soon);

    return <OperationsLayout>
        <Head title={tu("Ghana operations")} />
        <PageHeading eyebrow={tu("Ghana operations")} title={tu("Arrival & fulfilment desk")}
            description={tu("Manage arrivals, customs, collection and final delivery.")}
            actions={<Link className="btn btn-primary" href={route('batches.index')}><Plane size={17} /> {tu("Incoming shipments")}</Link>} />

        <section className="metric-grid">
            <Tile icon={Plane} label={tu("Active shipments")} value={activeBatches.length} color="blue" />
            <Tile icon={MapPin} label={tu("Arrived in Ghana")} value={metrics.arrived_ghana} color="green" />
            <Tile icon={ShieldCheck} label={tu("In customs")} value={metrics.customs} color="amber" />
            <Tile icon={Truck} label={tu("Ready for collection")} value={metrics.ready} color="red" />
        </section>

        {prepare.length > 0 && (
            <div className="warehouse-action-banner" style={{ borderColor: '#f0d9a8', background: '#fff7e6' }}>
                <span style={{ color: 'var(--amber)', background: '#fff' }}><BellRing size={20} /></span>
                <div>
                    <strong>{tu("Prepare to receive — arriving within 2 days")}</strong>
                    <p>
                        {prepare.map(a => `${a.reference} arrives ${a.days_until === 0 ? 'today' : `in ${a.days_until} day(s)`}${a.arrival_date ? ` (${a.arrival_date})` : ''}`).join(' · ')}
                    </p>
                </div>
            </div>
        )}

        <div className="ghana-focus-grid">
            <section className="panel">
                <div className="panel-head"><div><h2>{tu("Expected arrivals")}</h2><p>{tu("Departures headed to Ghana, with their computed arrival date")}</p></div></div>
                <div className="company-recent-list">
                    {expectedArrivals.map(a => (
                        <div key={a.id}>
                            <span>
                                <strong>{a.reference}</strong>
                                <small>{a.origin} → {a.destination} · {a.packages_count} packages · {a.cartons_count || 0} cartons</small>
                                {a.arrival_date && <small style={{ display: 'block' }}><CalendarClock size={13} style={{ verticalAlign: '-2px', marginRight: 4 }} />{tu("Arrives")} {a.arrival_date}{a.days_until !== null && a.days_until >= 0 ? ` (${a.days_until === 0 ? 'today' : `in ${a.days_until} day(s)`})` : ''}</small>}
                            </span>
                            {a.arriving_soon
                                ? <span className="status status-warning"><span className="status-dot" />{tu("Prepare now")}</span>
                                : <StatusBadge status={a.status} />}
                        </div>
                    ))}
                    {!expectedArrivals.length && <div className="empty-state"><Plane size={30} /><p>{tu("No departures are headed to Ghana yet.")}</p></div>}
                </div>
            </section>

            <section className="panel">
                <div className="panel-head"><div><h2>{tu("Recently updated packages")}</h2><p>{tu("Arrival and customer handover queue")}</p></div></div>
                <div className="company-recent-list">
                    {recentPackages.slice(0, 6).map(pkg => (
                        <div key={pkg.id}>
                            <span><strong>{pkg.internal_id}</strong><small>{pkg.customer} · {pkg.description}</small></span>
                            <PackageStatusBadge status={pkg.status} />
                        </div>
                    ))}
                    {!recentPackages.length && <div className="empty-state"><Package size={30} /><p>{tu("No package activity.")}</p></div>}
                </div>
            </section>
        </div>
    </OperationsLayout>;
}
