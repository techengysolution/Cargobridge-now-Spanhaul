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
            <PageHeading eyebrow={tu("Communication center")} title={tu("Notification log")} description={tu("Monitor SMS, WhatsApp and in-app delivery — every importer message in their own language, with duplicate prevention.")} />

            {isSimulation && (
                <div className="notification-health panel" style={{ borderLeft: '4px solid #f59e0b' }}>
                    <div className="health-copy"><span className="health-icon" style={{ background: '#fef3c7' }}><Zap size={20} color="#d97706" /></span><div><strong>{tu("Notification service is in simulation mode")}</strong><p>{tu("Messages are marked delivered without calling SMS/WhatsApp. Provider connections can be enabled after template approval in owner portal.")}</p></div></div>
                    <div className="health-metrics"><div><strong>{health.sent}</strong><span>{tu("Sent")}</span></div><div><strong>{rate}%</strong><span>{tu("Delivered")}</span></div><div><strong>{health.failed}</strong><span>{tu("Need retry")}</span></div><div><strong>{health.queued || 0}</strong><span>Queued</span></div></div>
                </div>
            )}

            {!isSimulation && (
                <div className="notification-health panel" style={{ borderLeft: '4px solid #10b981' }}>
                    <div className="health-copy"><span className="health-icon" style={{ background: '#d1fae5' }}><Zap size={20} color="#059669" /></span><div><strong>Live delivery active</strong><p>SMS via Arkesel and WhatsApp Cloud are sending real messages. Failed messages can be retried below.</p></div></div>
                    <div className="health-metrics"><div><strong>{health.sent}</strong><span>{tu("Sent")}</span></div><div><strong>{rate}%</strong><span>{tu("Delivered")}</span></div><div><strong>{health.failed}</strong><span>{tu("Need retry")}</span></div><div><strong>{health.queued || 0}</strong><span>Queued</span></div></div>
                </div>
            )}

            <div className="panel list-panel">
                <div className="list-tabs simple-tools"><div><h2>{tu("Delivery activity")}</h2><p>Every status-triggered customer message — batch, receipt, bill, ETA alerts. Hover message icon to preview.</p></div></div>
                <div className="table-wrap">
                    <table className="data-table notification-table">
                        <thead><tr><th>{tu("Recipient")}</th><th>{tu("Event")}</th><th>{tu("Channel")}</th><th>Message</th><th>{tu("Related item")}</th><th>{tu("Created")}</th><th>{tu("Status")}</th><th /></tr></thead>
                        <tbody>
                            {notifications.data.map(item => (
                                <tr key={item.id} className={item.delivery_status === 'failed' ? 'row-failed' : ''}>
                                    <td><strong>{item.customer?.name}</strong><br/><small className="muted-cell">{item.recipient?.slice(0, 20)}</small>{item.rendered_locale && <small style={{ display: 'flex', alignItems: 'center', gap: 3, marginTop: 2 }}><Globe size={10} /> {item.rendered_locale}</small>}</td>
                                    <td>{humanStatus(item.event_type)}<br/><small className="muted-cell">{item.event_type}</small></td>
                                    <td><span className={`channel-icon ${item.channel}`}>{item.channel === 'whatsapp' ? <MessageCircle size={15} /> : item.channel === 'sms' ? <Smartphone size={15} /> : item.channel === 'app' ? <Bell size={15} /> : <Mail size={15} />} {item.channel}</span></td>
                                    <td style={{ maxWidth: 320 }}>
                                        <button onClick={() => setExpanded(expanded === item.id ? null : item.id)} className="link-id" style={{ display: 'flex', alignItems: 'center', gap: 4 }}><Eye size={13} /> {expanded === item.id ? 'Hide' : 'View'}</button>
                                        {expanded === item.id && <div style={{ marginTop: 6, padding: 8, background: '#f8fafc', borderRadius: 6, fontSize: 12, whiteSpace: 'pre-wrap', wordBreak: 'break-word' }}>{item.rendered_message}</div>}
                                        {expanded !== item.id && <small className="muted-cell" style={{ display: 'block', maxWidth: 280, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{item.rendered_message?.slice(0, 80)}</small>}
                                    </td>
                                    <td>{item.package ? <Link className="link-id" href={route('packages.show', item.package.id)}>{item.package.internal_package_id}<br/><small>{item.package.courier_tracking_number}</small></Link> : item.loading_schedule ? <Link className="link-id" href={route('schedules.index')}>{item.loading_schedule.reference}</Link> : item.consolidation ? <Link className="link-id" href={route('consolidations.show', item.consolidation.id)}>{item.consolidation.reference}</Link> : '—'}</td>
                                    <td className="muted-cell">{new Date(item.created_at).toLocaleString()}<br/>{item.read_at && <small>Read {new Date(item.read_at).toLocaleDateString()}</small>}</td>
                                    <td><StatusBadge status={item.delivery_status} />{item.error_message && <small style={{ display: 'block', color: '#dc2626', marginTop: 2, maxWidth: 150 }}>{item.error_message.slice(0, 80)}</small>}</td>
                                    <td>{item.delivery_status === 'failed' && <button className="retry-button" onClick={() => router.post(route('notifications.retry', item.id))}><RefreshCw size={14} />{tu("Retry")}</button>}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                    {!notifications.data.length && <div className="empty-state"><Bell size={30} /><h3>{tu("No messages yet")}</h3><p>{tu("Notifications will appear after package events — receiving, batch status changes, bills, ETA alerts.")}</p></div>}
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
                <h3 style={{ fontSize: 14, fontWeight: 600, marginBottom: 8 }}>How importer notifications work</h3>
                <ul style={{ fontSize: 13, lineHeight: 1.6, color: '#475569', margin: 0, paddingLeft: 18 }}>
                    <li><strong>Flow:</strong> Expected → Received (China) → Loaded → Departed → In Transit → Arrived Ghana → Customs → Ready for collection → Delivered. Each step triggers SMS-first notification in importer's own language (en/zh).</li>
                    <li><strong>SMS-first:</strong> If WhatsApp Cloud not configured, system falls back to SMS. If SMS pilot cap (50 msgs / 30 days) exceeded and not upgraded, falls back to in-app.</li>
                    <li><strong>Batch:</strong> When shipment advances (scheduled/loading/loaded/departed/arrived/customs/released), all packages in batch transition and importers get one consolidated message listing their tracking numbers.</li>
                    <li><strong>Bulk receive:</strong> Pasted packing list → per-customer consolidated receipt with all their numbers, idempotent by hash so re-pasting same list doesn't duplicate.</li>
                    <li><strong>ETA alerts:</strong> Daily cron checks departed 25+ days (transit-reminders) and AI ETA past max (eta-alerts). Both respect consent and avoid duplicate within 7 days / per departure event.</li>
                    <li><strong>Consent & idempotency:</strong> No message if communication_consent=false. Idempotency key = company:customer:scope:channel + locale, prevents duplicates even if staff clicks advance twice.</li>
                    <li><strong>Importer view:</strong> Portal shows last 25 messages with package link, channel icon, read tracking. SMS includes https://tracking_domain/?q=TRACKING so tap lands straight on package.</li>
                </ul>
            </div>
        </OperationsLayout>
    );
}
