import { tu } from '@/Hooks/useI18n';
import OperationsLayout from '@/Layouts/OperationsLayout';
import { Head, Link, router } from '@inertiajs/react';
import { Bell, Mail, MessageCircle, RefreshCw, Smartphone, Zap, Eye, Globe } from 'lucide-react';
import { humanStatus, PageHeading, StatusBadge } from '@/Components/ProductUI';
import { useState } from 'react';

export default function Index({ notifications, health, isSimulation }) {
    const rate = health.sent ? Math.round((health.delivered / Math.max(1, health.sent)) * 100) : 100;
    const [expanded, setExpanded] = useState(null);

    return (
        <OperationsLayout>
            <Head title={tu("Notification log")} />
            <PageHeading eyebrow={tu("Messages")} title={tu("Customer messages")} description={tu("See what messages were sent to importers when packages move.")} />

            {isSimulation && (
                <div className="notification-health panel" style={{ borderLeft: '4px solid #C08A22' }}>
                    <div className="health-copy"><span className="health-icon" style={{ background: '#F8F0DD' }}><Zap size={20} color="#A5761B" /></span><div><strong>{tu("Test mode - no real SMS sent")}</strong><p>{tu("Messages are saved but not sent. Owner can turn on real SMS after setup.")}</p></div></div>
                    <div className="health-metrics"><div><strong>{health.sent}</strong><span>{tu("Sent")}</span></div><div><strong>{rate}%</strong><span>{tu("Delivered")}</span></div><div><strong>{health.failed}</strong><span>{tu("Need retry")}</span></div></div>
                </div>
            )}

            {!isSimulation && (
                <div className="notification-health panel" style={{ borderLeft: '4px solid #1E8A63' }}>
                    <div className="health-copy"><span className="health-icon" style={{ background: '#E6F1EB' }}><Zap size={20} color="#059669" /></span><div><strong>{tu("Live - real messages sending")}</strong><p>{tu("SMS and WhatsApp are sending to customers. If a message fails, you can retry it below.")}</p></div></div>
                    <div className="health-metrics"><div><strong>{health.sent}</strong><span>{tu("Sent")}</span></div><div><strong>{rate}%</strong><span>{tu("Delivered")}</span></div><div><strong>{health.failed}</strong><span>{tu("Need retry")}</span></div></div>
                </div>
            )}

            <div className="panel list-panel">
                <div className="list-tabs simple-tools"><div><h2>{tu("Recent messages")}</h2><p>{tu("Messages sent when packages are received, shipped, or ready.")}</p></div></div>
                <div className="table-wrap">
                    <table className="data-table notification-table">
                        <thead><tr><th>{tu("Customer")}</th><th>{tu("What happened")}</th><th>{tu("How sent")}</th><th>{tu("Message")}</th><th>{tu("Package")}</th><th>{tu("When")}</th><th>{tu("Status")}</th><th /></tr></thead>
                        <tbody>
                            {notifications.data.map(item => (
                                <tr key={item.id} className={item.delivery_status === 'failed' ? 'row-failed' : ''}>
                                    <td><strong>{item.customer?.name}</strong><br/><small className="muted-cell">{item.recipient?.slice(0, 20)}</small></td>
                                    <td>{humanStatus(item.event_type)}</td>
                                    <td><span className={`channel-icon ${item.channel}`}>{item.channel === 'whatsapp' ? <MessageCircle size={15} /> : item.channel === 'sms' ? <Smartphone size={15} /> : <Bell size={15} />} {item.channel}</span></td>
                                    <td style={{ maxWidth: 320 }}>
                                        <button onClick={() => setExpanded(expanded === item.id ? null : item.id)} className="link-id" style={{ display: 'flex', alignItems: 'center', gap: 4 }}><Eye size={13} /> {expanded === item.id ? tu("Hide") : tu("View")}</button>
                                        {expanded === item.id && <div style={{ marginTop: 6, padding: 8, background: '#FAF8F4', borderRadius: 6, fontSize: 15, whiteSpace: 'pre-wrap', wordBreak: 'break-word' }}>{item.rendered_message}</div>}
                                        {expanded !== item.id && <small className="muted-cell" style={{ display: 'block', maxWidth: 280, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{item.rendered_message?.slice(0, 80)}</small>}
                                    </td>
                                    <td>{item.package ? <Link className="link-id" href={route('packages.show', item.package.id)}>{item.package.internal_package_id}<br/><small>{item.package.courier_tracking_number}</small></Link> : '—'}</td>
                                    <td className="muted-cell">{new Date(item.created_at).toLocaleString()}</td>
                                    <td><StatusBadge status={item.delivery_status} /></td>
                                    <td>{item.delivery_status === 'failed' && <button className="retry-button" onClick={() => router.post(route('notifications.retry', item.id))}><RefreshCw size={14} />{tu("Retry")}</button>}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                    <div className="mobile-card-list">
                        {notifications.data.map(item => (
                            <div key={item.id} className="mobile-card">
                                <div className="mobile-card-top"><div><strong>{item.customer?.name}</strong><small style={{display:'block'}}>{humanStatus(item.event_type)}</small></div><StatusBadge status={item.delivery_status} /></div>
                                <div style={{fontSize: 15, background:'#FAF8F4', padding:8, borderRadius:6}}>{item.rendered_message?.slice(0,120)}</div>
                                <div className="mobile-card-meta"><span>{item.channel}</span><small>{new Date(item.created_at).toLocaleDateString()}</small>{item.delivery_status === 'failed' && <button className="btn btn-secondary" style={{marginLeft:'auto', height:32}} onClick={() => router.post(route('notifications.retry', item.id))}>{tu("Retry")}</button>}</div>
                            </div>
                        ))}
                    </div>
                    {!notifications.data.length && <div className="empty-state"><Bell size={30} /><h3>{tu("No messages yet")}</h3><p>{tu("Messages will appear after you receive or ship packages.")}</p></div>}
                </div>
                {notifications.links && (
                    <div style={{ padding: '12px 16px', display: 'flex', gap: 8, flexWrap: 'wrap' }}>
                        {notifications.links.map((link, i) => (
                            <Link key={i} href={link.url || '#'} preserveScroll dangerouslySetInnerHTML={{ __html: link.label }} className={link.active ? 'pagination-active' : 'pagination-link'} />
                        ))}
                    </div>
                )}
            </div>

            <div className="panel" style={{ marginTop: 16, padding: 16 }}>
                <h3 style={{ fontSize: 16, fontWeight: 600, marginBottom: 8 }}>{tu("How messages work - simple")}</h3>
                <ul style={{ fontSize: 16, lineHeight: 1.6, color: '#4A5560', margin: 0, paddingLeft: 18 }}>
                    <li><strong>{tu("When we send:")}</strong> {tu("Expected → Received in China → Shipped → Arrived Ghana → Ready for collection → Collected. Customer gets SMS in their language.")}</li>
                    <li><strong>{tu("If one fails:")}</strong> {tu("Tap Retry. System will send again. No duplicate if you tap twice.")}</li>
                    <li><strong>{tu("Bulk receive:")}</strong> {tu("Paste many tracking numbers at once. Each customer gets one message with all their packages.")}</li>
                    <li><strong>{tu("Sea takes 45-50 days, air 5-9 days.")}</strong> {tu("AI learns from your real shipments and shows average time.")}</li>
                </ul>
            </div>
        </OperationsLayout>
    );
}
