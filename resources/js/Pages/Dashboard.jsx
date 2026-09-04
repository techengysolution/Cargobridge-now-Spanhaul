import OperationsLayout from '@/Layouts/OperationsLayout';
import { Head, Link } from '@inertiajs/react';
import { AlertTriangle, ArrowRight, ArrowUpRight, Box, CheckCircle2, Clock3, Inbox, MapPin, Package, Plane, ScanLine, Ship, Warehouse } from 'lucide-react';
import { MethodBadge, PageHeading, PrimaryButton, StatusBadge } from '@/Components/ProductUI';

function MetricCard({ label, value, note, icon: Icon, color, href }) {
    return <Link className="metric-card" href={href}><div className={`metric-icon metric-${color}`}><Icon size={20}/></div><div className="metric-copy"><span>{label}</span><strong>{value}</strong><small><ArrowUpRight size={13}/>{note}</small></div></Link>;
}

export default function Dashboard({ metrics, recentPackages = [], activeBatches = [] }) {
    return <OperationsLayout><Head title="Operations overview"/>
        <PageHeading eyebrow="Monday, 17 August" title="Operations overview" description="Monitor today’s movement between China and Ghana." actions={<PrimaryButton icon={ScanLine} onClick={() => window.location.href = route('receive.index')}>Receive package</PrimaryButton>}/>
        <section className="metric-grid">
            <MetricCard label="Packages expected" value={metrics.expected} note="Ready for warehouse matching" icon={Box} color="blue" href={route('packages.index', {status:'package_expected'})}/>
            <MetricCard label="Received today" value={metrics.received_today} note="Physical verification complete" icon={CheckCircle2} color="green" href={route('packages.index')}/>
            <MetricCard label="Awaiting shipment" value={metrics.awaiting_shipment} note="Available for air or sea batch" icon={Clock3} color="amber" href={route('batches.index')}/>
            <MetricCard label="Needs attention" value={metrics.needs_attention} note="Unidentified or discrepancy" icon={AlertTriangle} color="red" href={route('packages.index', {status:'unidentified_package'})}/>
        </section>
        <section className="dashboard-grid dashboard-main-grid">
            <div className="panel journey-panel"><div className="panel-head"><div><h2>Shipment flow</h2><p>Live operational journey</p></div></div><div className="flow-row">
                {[['Expected',metrics.expected,Inbox,true],['China received',metrics.received_today,Warehouse,true],['In transit','—',Plane,true],['Arrived Ghana','—',MapPin,false],['Completed','—',CheckCircle2,false]].map(([label,value,Icon,active], i) => <div className={`flow-stage ${active?'active':''}`} key={label}><div className="flow-stage-top"><span className="flow-icon"><Icon size={18}/></span>{i<4&&<span className="flow-line"><i/></span>}</div><strong>{value}</strong><span>{label}</span></div>)}
            </div><div className="journey-footer"><div><span className="big-rate">Live</span><span className="rate-copy"><strong>Database connected</strong><small>Every operation is now persisted</small></span></div><div className="journey-note">Courier delivery and warehouse verification remain separate.</div></div></div>
            <div className="panel active-batches-panel"><div className="panel-head"><div><h2>Active shipments</h2><p>Air and sea batches</p></div></div><div className="batch-mini-list">{activeBatches.length ? activeBatches.slice(0,3).map(batch => <Link className="batch-mini" href={route('batches.index')} key={batch.id}><span className={`batch-mode ${batch.shipping_method==='air'?'batch-mode-blue':'batch-mode-teal'}`}>{batch.shipping_method==='air'?<Plane size={18}/>:<Ship size={18}/>}</span><span className="batch-mini-copy"><strong>{batch.reference}</strong><small>{batch.origin} → {batch.destination}</small></span><StatusBadge status={batch.status}/><span className="batch-mini-meta"><span>{batch.packages_count} packages</span></span></Link>) : <div className="empty-mini"><Package size={28}/><p>No shipment batches yet.</p><Link href={route('batches.index')}>Create first batch</Link></div>}</div></div>
        </section>
        <section className="panel recent-panel"><div className="panel-head"><div><h2>Recent packages</h2><p>Latest database activity</p></div><Link className="text-button" href={route('packages.index')}>View all <ArrowRight size={15}/></Link></div><div className="table-wrap"><table className="data-table"><thead><tr><th>Package</th><th>Customer</th><th>Description</th><th>Method</th><th>Status</th><th>Updated</th></tr></thead><tbody>{recentPackages.map(pkg => <tr key={pkg.id} onClick={() => window.location.href = route('packages.show', pkg.id)}><td><div className="primary-cell"><strong>{pkg.tracking || pkg.internal_id}</strong><span>{pkg.tracking ? pkg.internal_id : 'No tracking number yet'}</span></div></td><td>{pkg.customer}</td><td>{pkg.description}</td><td><MethodBadge method={pkg.method}/></td><td><StatusBadge status={pkg.status}/></td><td className="muted-cell">{pkg.updated_at}</td></tr>)}</tbody></table>{!recentPackages.length&&<div className="empty-state"><Package size={30}/><h3>No packages yet</h3><p>Register the first expected package to begin.</p></div>}</div></section>
    </OperationsLayout>;
}
