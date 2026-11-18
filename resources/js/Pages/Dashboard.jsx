import OperationsLayout from '@/Layouts/OperationsLayout';
import { Head, Link } from '@inertiajs/react';
import { AlertTriangle, ArrowRight, BarChart3, Box, Clock3, Landmark, Package, Plane, Plus, ScanLine, Ship } from 'lucide-react';
import { MethodBadge, PackageStatusBadge, PageHeading, PrimaryButton, StatusBadge } from '@/Components/ProductUI';
import WarningStrip from '@/Components/WarningStrip';
import { BENTO_CSS, BentoStat, BentoTile } from '@/Components/Bento';
import { i18nState, tu } from '@/Hooks/useI18n';

/* Company administrator's overview, as a bento grid (spec: Staff dashboard).
   Order on a phone: money-safety warnings (always first), what needs you,
   quick actions, today's numbers, the pipeline, shipments, ETAs, activity.
   Every figure is a stored count, or a learned average from real history. */

function EtaTile({ etaStats = [] }) {
    if (!etaStats || !etaStats.length) return null;
    return (
        <BentoTile title={<><BarChart3 size={14} className="bn-icon" />{tu("AI ETA — learned from your shipments")}</>} span={2}>
            {etaStats.map(stat => (
                <div className="bn-row" key={stat.method}>
                    <span className="bn-icon">{stat.method === 'air' ? <Plane size={16} /> : <Ship size={16} />}</span>
                    <div className="bn-row-main">
                        <strong>{stat.method.toUpperCase()} {tu("freight")}</strong>
                        <span>
                            {tu("Avg:")} {stat.avg} {tu("days")}
                            {stat.source === 'historical'
                                ? ` · ${tu("learned from :stat_count", { stat_count: stat.count })}`
                                : ` · ${tu("industry default")}`}
                        </span>
                    </div>
                </div>
            ))}
        </BentoTile>
    );
}

function money(amount, currency) {
    return new Intl.NumberFormat('en-GB', { style: 'currency', currency, minimumFractionDigits: 2 }).format(amount);
}

export default function Dashboard({ metrics, recentPackages = [], activeBatches = [], etaStats = [], warnings = [], outstanding = null }) {
    const { locale } = i18nState();
    const today = new Date().toLocaleDateString(locale === 'zh' ? 'zh-CN' : 'en-GB', { weekday: 'long', day: 'numeric', month: 'long' });
    const needs = metrics.needs_attention ?? 0;
    const tone = needs > 0 ? 'amber' : '';

    return (
        <OperationsLayout>
            <Head title={tu("Operations overview")} />
            <PageHeading
                eyebrow={today}
                title={tu("Operations overview")}
                description={tu("Monitor today’s movement between China and Ghana.")}
                actions={<PrimaryButton icon={ScanLine} onClick={() => window.location.href = route('receive.index')}>{tu("Receive package")}</PrimaryButton>}
            />

            {/* Money safety first: if text updates are about to stop, that is
                more urgent than any count on this page. */}
            <WarningStrip warnings={warnings} title={tu("Before it costs you")} />

            <style>{BENTO_CSS}</style>

            <div className="bn-grid">
                {/* 1. Needs you now. */}
                <BentoTile title={tu("Needs you now")} tone={tone} span={2}>
                    {needs > 0 ? (
                        <div className="bn-row">
                            <span className="bn-dot bn-dot-amber" />
                            <span className="bn-row-main"><strong>{needs}</strong> {tu("package(s) need attention")}</span>
                            <Link className="bn-btn bn-btn-secondary bn-btn-small" href={route('packages.index', { status: 'unidentified_package' })}>{tu("Review")}</Link>
                        </div>
                    ) : (
                        <div className="bn-row">
                            <span className="bn-dot bn-dot-green" />
                            <span>{tu("Nothing needs you right now.")}</span>
                        </div>
                    )}
                    {metrics.customs > 0 && (
                        <div className="bn-row">
                            <span className="bn-dot bn-dot-blue" />
                            <span className="bn-row-main"><strong>{metrics.customs}</strong> {tu("in customs clearance")}</span>
                            <Link className="bn-link" href={route('clearance.index')}>{tu("Open the desk")}</Link>
                        </div>
                    )}
                </BentoTile>

                {/* 1b. Money still owed (company administrators only). Same figure as Reports. */}
                {outstanding !== null && (
                    <BentoTile title={tu("Outstanding balance")} tone={outstanding.length ? 'amber' : ''} span={2}>
                        {outstanding.length ? outstanding.map(row => (
                            <div className="bn-row" key={row.currency}>
                                <span className="bn-dot bn-dot-amber" />
                                <span className="bn-row-main"><strong>{money(row.amount, row.currency)}</strong> {tu(":count importer(s) owe you", { count: row.importers })}</span>
                            </div>
                        )) : (
                            <div className="bn-row">
                                <span className="bn-dot bn-dot-green" />
                                <span>{tu("Nothing owed right now.")}</span>
                            </div>
                        )}
                        <Link className="bn-link" href={route('reports.index')}>{tu("Open reports")}</Link>
                    </BentoTile>
                )}

                {/* 2. Quick actions. */}
                <BentoTile title={tu("Quick actions")} span={2}>
                    <div className="bn-actions">
                        <Link className="bn-btn bn-btn-primary" href={route('receive.index')}>
                            <ScanLine size={18} /> {tu("Scan package")}
                        </Link>
                        <Link className="bn-btn bn-btn-secondary" href={route('clearance.index')}>
                            <Landmark size={18} /> {tu("Customs desk")}
                        </Link>
                        <Link className="bn-btn bn-btn-secondary" href={route('batches.index')}>
                            <Plus size={18} /> {tu("Create batch")}
                        </Link>
                    </div>
                </BentoTile>

                {/* 3. Today's numbers, as a 2x2 grid. */}
                <BentoTile title={tu("Today's stats")} span={2}>
                    <div className="bn-stats">
                        <Link href={route('packages.index')} style={{ textDecoration: 'none' }}>
                            <BentoStat value={metrics.received_today ?? 0} label={tu("Received today")} />
                        </Link>
                        <Link href={route('batches.index')} style={{ textDecoration: 'none' }}>
                            <BentoStat value={metrics.awaiting_shipment ?? 0} label={tu("Awaiting shipment")} />
                        </Link>
                        <Link href={route('clearance.index')} style={{ textDecoration: 'none' }}>
                            <BentoStat value={metrics.customs ?? 0} label={tu("In customs")} />
                        </Link>
                        <Link href={route('packages.index', { status: 'ready_for_collection' })} style={{ textDecoration: 'none' }}>
                            <BentoStat value={metrics.ready ?? 0} label={tu("Ready for collection")} />
                        </Link>
                    </div>
                </BentoTile>

                {/* 4. Pipeline: where packages sit right now. */}
                <BentoTile title={tu("Pipeline")} span={2}>
                    <div className="bn-pipe"><span><Box size={15} className="bn-icon" />{tu("Packages expected")}</span><b>{metrics.expected ?? 0}</b></div>
                    <div className="bn-pipe"><span><Clock3 size={15} className="bn-icon" />{tu("Awaiting shipment")}</span><b>{metrics.awaiting_shipment ?? 0}</b></div>
                    <div className="bn-pipe"><span><AlertTriangle size={15} className="bn-icon" />{tu("Needs attention")}</span><b>{needs}</b></div>
                    <div className="bn-pipe"><span><Plane size={15} className="bn-icon" />{tu("Arrived in Ghana")}</span><b>{metrics.arrived_ghana ?? 0}</b></div>
                </BentoTile>

                {/* 5. Active shipments. */}
                <BentoTile title={tu("Active shipments")} span={2}>
                    {activeBatches.length ? activeBatches.slice(0, 3).map(batch => (
                        <Link className="bn-row" href={route('batches.index')} key={batch.id} style={{ textDecoration: 'none', color: 'inherit' }}>
                            <span className="bn-icon">{batch.shipping_method === 'air' ? <Plane size={18} /> : <Ship size={18} />}</span>
                            <span className="bn-row-main">
                                <strong>{batch.reference}</strong>
                                <span>{batch.origin} → {batch.destination} · {batch.packages_count} {tu("packages")}</span>
                            </span>
                            <StatusBadge status={batch.status} />
                        </Link>
                    )) : (
                        <div className="bn-empty">
                            <Package size={18} className="bn-icon" />{tu("No shipment batches yet.")}{' '}
                            <Link className="bn-link" href={route('batches.index')}>{tu("Create first batch")}</Link>
                        </div>
                    )}
                </BentoTile>

                {/* 6. ETA learned from real history. */}
                <EtaTile etaStats={etaStats} />

                {/* 7. Latest activity: the five most recent packages. */}
                <BentoTile title={tu("Recent packages")} span={4}>
                    {recentPackages.slice(0, 5).map(pkg => (
                        <Link className="bn-row" key={pkg.id} href={route('packages.show', pkg.id)} style={{ textDecoration: 'none', color: 'inherit' }}>
                            <span className="bn-row-main">
                                <strong>{pkg.tracking || pkg.internal_id} · {pkg.customer}</strong>
                                <span>{pkg.updated_at}</span>
                            </span>
                            <MethodBadge method={pkg.method} />
                            <PackageStatusBadge status={pkg.status} />
                        </Link>
                    ))}
                    {!recentPackages.length && <div className="bn-empty">{tu("No package activity yet.")}</div>}
                    <div style={{ marginTop: 12 }}>
                        <Link className="bn-link" href={route('packages.index')}>{tu("View all")} <ArrowRight size={14} /></Link>
                    </div>
                </BentoTile>
            </div>
        </OperationsLayout>
    );
}
