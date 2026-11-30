import OwnerLayout from '@/Layouts/OwnerLayout';
import { Head, Link, router } from '@inertiajs/react';
import { AlertTriangle, Bell, Mail, MessageCircle, RefreshCw, Smartphone } from 'lucide-react';
import { useState } from 'react';
import { PageHeading, StatusBadge } from '@/Components/ProductUI';
import Pagination from '@/Components/Pagination';
import { tu } from '@/Hooks/useI18n';

export default function Index({ notifications, filters, companies, totals }) {
    const [expanded, setExpanded] = useState(null);

    const applyFilter = (key, value) => {
        router.get(route('owner.notifications.index'), { ...filters, [key]: value || undefined }, { preserveState: true });
    };

    const retryFiltered = () => {
        if (!window.confirm(`Retry up to 20 ${filters.status || 'failed'} notifications${filters.company ? ' for this company' : ' platform-wide'}?`)) return;
        router.post(route('owner.notifications.retry'), { company_id: filters.company || null, status: filters.status || 'failed', limit: 20 });
    };

    return (
        <OwnerLayout>
            <Head title={tu("Platform notifications")} />
            <PageHeading eyebrow={tu("Communication center")} title={tu("Platform notifications")} description={tu("All importer messages platform-wide — SMS, WhatsApp, in-app. Filter by company, status, channel. Retry failures.")} actions={<button className="btn btn-primary" onClick={retryFiltered}><RefreshCw size={16} />{' '}{tu("Retry filtered (")}{totals.failed}{' '}{tu("failed)")}</button>} />

            <div style={{ background: '#F5EBD9', border: '1px solid #C08A22', padding: '8px 12px', borderRadius: 8, marginBottom: 12, fontSize: 15, display: 'flex', gap: 8, alignItems: 'center' }}>
                <AlertTriangle size={16} style={{ flexShrink: 0 }} /> <span><strong>{tu("Privacy:")}</strong>{' '}{tu("Messages may contain login codes (OTP) and tracking links. Do not share screenshots externally. Only platform owner can see full message content.")}</span>
            </div>

            <section className="metric-grid owner-metric-grid" style={{ gridTemplateColumns: 'repeat(auto-fit, minmax(150px, 1fr))' }}>
                <div className="metric-card owner-metric"><div className="metric-icon metric-blue"><Bell size={18} /></div><div className="metric-copy"><span>{tu("Total")}</span><strong>{totals.all}</strong><small>{tu("All time")}</small></div></div>
                <div className="metric-card owner-metric"><div className="metric-icon metric-red"><Bell size={18} /></div><div className="metric-copy"><span>{tu("Failed")}</span><strong>{totals.failed}</strong><small>{tu("Need retry")}</small></div></div>
                <div className="metric-card owner-metric"><div className="metric-icon metric-amber"><Bell size={18} /></div><div className="metric-copy"><span>{tu("Queued")}</span><strong>{totals.queued}</strong><small>{tu("Awaiting send")}</small></div></div>
                <div className="metric-card owner-metric"><div className="metric-icon metric-green"><Bell size={18} /></div><div className="metric-copy"><span>{tu("Delivered 24h")}</span><strong>{totals.delivered_24h}</strong><small>{tu("Last day")}</small></div></div>
            </section>

            <div className="panel list-panel">
                <div className="list-tabs simple-tools owner-msg-tools" style={{ display: 'flex', gap: 12, flexWrap: 'wrap', alignItems: 'center' }}>
                    <div style={{ flex: '1 1 auto', minWidth: 0 }}><h2>{tu("Delivery log")}</h2><p>{tu("Platform-wide, filterable by tenant. Click View to see full message.")}</p></div>
                    <select value={filters.company || ''} onChange={e => applyFilter('company', e.target.value)}><option value="">{tu("All companies")}</option>{companies.map(c => <option key={c.id} value={c.id}>{c.name}</option>)}</select>
                    <select value={filters.status || ''} onChange={e => applyFilter('status', e.target.value)}><option value="">{tu("All statuses")}</option><option value="failed">{tu("Failed")}</option><option value="queued">{tu("Queued")}</option><option value="delivered">{tu("Delivered")}</option><option value="read">{tu("Read")}</option><option value="sent">{tu("Sent")}</option></select>
                    <select value={filters.channel || ''} onChange={e => applyFilter('channel', e.target.value)}><option value="">{tu("All channels")}</option><option value="sms">SMS</option><option value="whatsapp">WhatsApp</option><option value="app">{tu("App")}</option></select>
                    {(filters.company || filters.status || filters.channel) && <button className="filter-chip" onClick={() => router.get(route('owner.notifications.index'))}>{tu("Clear")}</button>}
                </div>

                <div className="table-wrap">
                    <table className="data-table">
                        <thead><tr><th>{tu("Company")}</th><th>{tu("Recipient")}</th><th>{tu("Event")}</th><th>{tu("Channel")}</th><th>{tu("Message")}</th><th>{tu("Package")}</th><th>{tu("Created")}</th><th>{tu("Status")}</th><th /></tr></thead>
                        <tbody>
                            {notifications.data.map(item => (
                                <tr key={item.id} style={item.delivery_status==='failed'?{ background:'#F7E9E7' }:undefined}>
                                    <td><strong>{item.company?.name}</strong></td>
                                    <td>{item.customer?.name}<br/><small>{item.recipient?.slice(0,18)}</small></td>
                                    <td>{item.event_type}<br/><small>{item.rendered_locale}</small></td>
                                    <td><span className={`channel-icon ${item.channel}`}>{item.channel === 'whatsapp' ? <MessageCircle size={13}/> : item.channel === 'sms' ? <Smartphone size={13}/> : item.channel === 'app' ? <Bell size={13}/> : <Mail size={13}/>} {item.channel}</span></td>
                                    <td style={{ maxWidth: 300 }}>
                                        <button onClick={() => setExpanded(expanded===item.id?null:item.id)} className="text-button" style={{ fontSize: 14.5 }}>{expanded===item.id?tu("Hide"):tu("View")}</button>
                                        {expanded===item.id ? <div style={{ fontSize: 14.5, whiteSpace: 'pre-wrap', background: '#FAF8F4', padding: 6, borderRadius: 4, marginTop: 4 }}>{item.rendered_message}</div> : <small style={{ display: 'block', maxWidth: 260, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{item.rendered_message?.slice(0,70)}</small>}
                                    </td>
                                    <td>{item.package ? <span>{item.package.internal_package_id}<br/><small>{item.package.courier_tracking_number}</small></span> : '—'}</td>
                                    <td><small>{new Date(item.created_at).toLocaleString()}</small>{item.read_at && <><br/><small>{tu("Read")} {new Date(item.read_at).toLocaleDateString()}</small></>}</td>
                                    <td><StatusBadge status={item.delivery_status} />{item.error_message && <small style={{ display: 'block', color: '#A33A32', maxWidth: 120 }}>{item.error_message.slice(0,60)}</small>}</td>
                                    <td>
                                        {(item.delivery_status==='failed' || item.delivery_status==='queued') && (
                                            <button className="preview-account" onClick={() => { if(window.confirm(tu("Retry notification #:item_id?", { item_id: item.id }))) router.post(route('owner.notifications.retry-one', item.id)); }}><RefreshCw size={12} />{tu("Retry")}</button>
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                    {!notifications.data.length && <div className="empty-state"><Bell size={28} /><h3>{tu("No notifications")}</h3><p>{tu("No messages match filters.")}</p></div>}
                </div>
                <Pagination paginator={notifications} />
            </div>
        </OwnerLayout>
    );
}
