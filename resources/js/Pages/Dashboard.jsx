import OperationsLayout from '@/Layouts/OperationsLayout';
import { Head, Link } from '@inertiajs/react';
import { AlertTriangle, ArrowRight, ArrowUpRight, Box, CheckCircle2, Clock3, Inbox, Landmark, MapPin, Package, Plane, ScanLine, Ship, Warehouse, Timer, TrendingUp, BarChart3 } from 'lucide-react';
import { MethodBadge, PackageStatusBadge, PageHeading, PrimaryButton, StatusBadge } from '@/Components/ProductUI';
import WarningStrip from '@/Components/WarningStrip';
import { i18nState, tu } from '@/Hooks/useI18n';
import { useEffect, useState } from 'react';

function MetricCard({ label, value, note, icon: Icon, color, href }) {
    return <Link className="metric-card" href={href}><div className={`metric-icon metric-${color}`}><Icon size={20}/></div><div className="metric-copy"><span>{label}</span><strong>{value}</strong><small><ArrowUpRight size={13}/>{note}</small></div></Link>;
}

function EtaStatsWidget({ etaStats = [] }) {
    if (!etaStats || !etaStats.length) return null;
    return (
        <section className="panel" style={{ padding: 16, marginBottom: 16 }}>
            <div className="panel-head border-head" style={{ marginBottom: 12 }}>
                <div>
                    <h2 style={{ display: 'flex', alignItems: 'center', gap: 8 }}><BarChart3 size={18} /> {tu("AI ETA — learned from your shipments")}</h2>
                    <p>{tu("Average transit based on real departed → arrived history. Shows learned vs default.")}</p>
                </div>
            </div>
            <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(220px, 1fr))', gap: 12 }}>
                {etaStats.map(stat => (
                    <div key={stat.method} style={{ border: '1px solid #E4DDD1', borderRadius: 8, padding: 12 }}>
                        <div style={{ display: 'flex', alignItems: 'center', gap: 8, marginBottom: 6 }}>
                            {stat.method === 'air' ? <Plane size={16} /> : <Ship size={16} />}
                            <strong>{stat.method.toUpperCase()} freight</strong>
                            <span style={{ fontSize: 13, padding: '2px 6px', borderRadius: 999, background: stat.source === 'historical' ? '#E6F1EB' : '#F0ECE3', color: stat.source === 'historical' ? '#16714F' : '#6F767D' }}>
                                {stat.source === 'historical' ? tu("learned from :stat_count", { stat_count: stat.count }) : tu("industry default")}
                            </span>
                        </div>
                        <div style={{ fontSize: 16, lineHeight: 1.5 }}>
                            <div>{tu("Avg:")} <strong>{stat.avg} days</strong> {stat.source==='historical' && <small>{tu("· median")}{' '}{stat.median} · p90 {stat.p90}</small>}</div>
                            <div>{tu("Range:")} {stat.min} – {stat.max} days</div>
                            {stat.count > 0 && <div style={{ fontSize: 14.5, color: '#6F767D' }}>{stat.count}{' '}{tu("historical shipments")}</div>}
                        </div>
                    </div>
                ))}
            </div>
        </section>
    );
}

export default function Dashboard({ metrics, recentPackages = [], activeBatches = [], etaStats = [], warnings = [] }) {
    const { locale } = i18nState();
    const today = new Date().toLocaleDateString(locale === 'zh' ? 'zh-CN' : 'en-GB', { weekday: 'long', day: 'numeric', month: 'long' });
    return <OperationsLayout><Head title={tu("Operations overview")}/>
        <PageHeading eyebrow={today} title={tu("Operations overview")} description={tu("Monitor today’s movement between China and Ghana.")} actions={<PrimaryButton icon={ScanLine} onClick={() => window.location.href = route('receive.index')}>{tu("Receive package")}</PrimaryButton>}/>

            {/* Money safety first: if text updates are about to stop, that is
                more urgent than any count on this page. */}
            <WarningStrip warnings={warnings} title={tu("Before it costs you")} />
        <section className="metric-grid">
            <MetricCard label={tu("Packages expected")} value={metrics.expected} note={tu("Ready for warehouse matching")} icon={Box} color="blue" href={route('packages.index', {status:'package_expected'})}/>
            <MetricCard label={tu("Received today")} value={metrics.received_today} note={tu("Physical verification complete")} icon={CheckCircle2} color="green" href={route('packages.index')}/>
            <MetricCard label={tu("Awaiting shipment")} value={metrics.awaiting_shipment} note={tu("Available for air or sea batch")} icon={Clock3} color="amber" href={route('batches.index')}/>
            <MetricCard label={tu("Needs attention")} value={metrics.needs_attention} note={tu("Unidentified or discrepancy")} icon={AlertTriangle} color="red" href={route('packages.index', {status:'unidentified_package'})}/>
        </section>
        {/* ── The customs desk belongs to the company administrator too ─────
            The owner, 26 September 2026: *"company admin should be able to
            record the customs process. They should have that access if they can
            grant that access."*

            An administrator is the person who hands a consignment to a
            clearing agent and who creates the agent's login, so the recording
            desk itself is theirs as well: the same screen the Ghana team uses,
            with the stage form on it. Nothing on the server ever stopped them —
            this page is where they land, and it pointed nowhere near it.

            The counts are the same ones the metric row above uses, so the two
            can never disagree. */}
        <section className="panel customs-panel" style={{ padding: 16, marginBottom: 16 }}>
            <div className="panel-head border-head" style={{ marginBottom: 12 }}>
                <div>
                    <h2 style={{ display: 'flex', alignItems: 'center', gap: 8 }}><Landmark size={18} /> {tu("Customs clearance")}</h2>
                    <p>{tu("What is at the port. Record a stage yourself, or hand it to an agent.")}</p>
                </div>
                <Link className="text-button" href={route('clearance.index')}>{tu("Open the desk")} <ArrowRight size={15} /></Link>
            </div>
            <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(220px, 1fr))', gap: 12 }}>
                <Link href={route('clearance.index')} style={{ border: '1px solid #E4DDD1', borderRadius: 8, padding: 12, display: 'block' }}>
                    <span style={{ color: '#6F767D', fontSize: 13 }}>{tu("In customs")}</span>
                    <strong style={{ display: 'block', fontSize: 24, margin: '2px 0' }}>{metrics.customs}</strong>
                    <small style={{ color: '#6F767D' }}>{tu("Being cleared at the port")}</small>
                </Link>
                <Link href={route('packages.index', { status: 'ready_for_collection' })} style={{ border: '1px solid #E4DDD1', borderRadius: 8, padding: 12, display: 'block' }}>
                    <span style={{ color: '#6F767D', fontSize: 13 }}>{tu("Ready for collection")}</span>
                    <strong style={{ display: 'block', fontSize: 24, margin: '2px 0' }}>{metrics.ready}</strong>
                    <small style={{ color: '#6F767D' }}>{tu("Cleared, importer notified")}</small>
                </Link>
                <Link href={route('packages.index', { status: 'arrived_ghana' })} style={{ border: '1px solid #E4DDD1', borderRadius: 8, padding: 12, display: 'block' }}>
                    <span style={{ color: '#6F767D', fontSize: 13 }}>{tu("Arrived in Ghana")}</span>
                    <strong style={{ display: 'block', fontSize: 24, margin: '2px 0' }}>{metrics.arrived_ghana}</strong>
                    <small style={{ color: '#6F767D' }}>{tu("Not in clearing yet")}</small>
                </Link>
            </div>
        </section>
        <section className="dashboard-grid dashboard-main-grid">
            <div className="panel journey-panel"><div className="panel-head"><div><h2>{tu("Shipment flow")}</h2><p>{tu("Live operational journey")}</p></div></div><div className="flow-row">
                {[[tu('Expected'),metrics.expected,Inbox,true],[tu('China received'),metrics.received_today,Warehouse,true],[tu('In transit'),'—',Plane,true],[tu('Arrived Ghana'),'—',MapPin,false],[tu('Completed'),'—',CheckCircle2,false]].map(([label,value,Icon,active], i) => <div className={`flow-stage ${active?'active':''}`} key={label}><div className="flow-stage-top"><span className="flow-icon"><Icon size={18}/></span>{i<4&&<span className="flow-line"><i/></span>}</div><strong>{value}</strong><span>{label}</span></div>)}
            </div></div>
            <div className="panel active-batches-panel"><div className="panel-head"><div><h2>{tu("Active shipments")}</h2><p>{tu("Air and sea batches")}</p></div></div><div className="batch-mini-list">{activeBatches.length ? activeBatches.slice(0,3).map(batch => <Link className="batch-mini" href={route('batches.index')} key={batch.id}><span className={`batch-mode ${batch.shipping_method==='air'?'batch-mode-blue':'batch-mode-teal'}`}>{batch.shipping_method==='air'?<Plane size={18}/>:<Ship size={18}/>}</span><span className="batch-mini-copy"><strong>{batch.reference}</strong><small>{batch.origin} → {batch.destination}</small></span><StatusBadge status={batch.status}/><span className="batch-mini-meta"><span>{batch.packages_count} {tu("packages")}</span><span>{batch.cartons_count || 0} {tu("cartons")}</span></span></Link>) : <div className="empty-mini"><Package size={28}/><p>{tu("No shipment batches yet.")}</p><Link href={route('batches.index')}>{tu("Create first batch")}</Link></div>}</div></div>
        </section>
        <EtaStatsWidget etaStats={etaStats} />
        <section className="panel recent-panel"><div className="panel-head"><div><h2>{tu("Recent packages")}</h2><p>{tu("Latest database activity")}</p></div><Link className="text-button" href={route('packages.index')}>{tu("View all")} <ArrowRight size={15}/></Link></div><div className="table-wrap"><table className="data-table"><thead><tr><th>{tu("Package")}</th><th>{tu("Customer")}</th><th>{tu("Description")}</th><th>{tu("Method")}</th><th>{tu("Status")}</th><th>{tu("Updated")}</th></tr></thead><tbody>{recentPackages.map(pkg => <tr key={pkg.id} onClick={() => window.location.href = route('packages.show', pkg.id)}><td><div className="primary-cell"><strong>{pkg.tracking || pkg.internal_id}</strong><span>{pkg.tracking ? pkg.internal_id : tu("No tracking number yet")}</span></div></td><td>{pkg.customer}</td><td>{pkg.description}</td><td><MethodBadge method={pkg.method}/></td><td><PackageStatusBadge status={pkg.status}/></td><td className="muted-cell">{pkg.updated_at}</td></tr>)}</tbody></table><div className="mobile-card-list">{recentPackages.map(pkg => <div key={pkg.id} className="mobile-card" onClick={() => window.location.href = route('packages.show', pkg.id)}><div className="mobile-card-top"><div><strong>{pkg.tracking || pkg.internal_id}</strong><small style={{display:'block'}}>{pkg.customer} · {pkg.description?.slice(0,40)}</small></div><PackageStatusBadge status={pkg.status}/></div><div className="mobile-card-meta"><MethodBadge method={pkg.method}/><small>{pkg.updated_at}</small></div></div>)}</div>{!recentPackages.length&&<div className="empty-state"><Package size={30}/><h3>{tu("No packages yet")}</h3><p>{tu("Register the first expected package to begin.")}</p></div>}</div></section>
    </OperationsLayout>;
}
