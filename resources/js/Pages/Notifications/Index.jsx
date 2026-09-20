import { tu } from '@/Hooks/useI18n';
import OperationsLayout from '@/Layouts/OperationsLayout';
import { Head, Link, router } from '@inertiajs/react';
import { Bell, Mail, MessageCircle, RefreshCw, Smartphone, Zap } from 'lucide-react';
import { humanStatus, PageHeading, StatusBadge } from '@/Components/ProductUI';

export default function Index({ notifications, health }) {
    const rate = health.sent ? Math.round((health.delivered / health.sent) * 100) : 100;
    return (
        <OperationsLayout>
            <Head title={tu("Notification log")} />
            <PageHeading eyebrow={tu("Communication center")} title={tu("Notification log")} description={tu("Monitor WhatsApp and email delivery without duplicate messages.")} />
            <div className="notification-health panel">
                <div className="health-copy"><span className="health-icon"><Zap size={20} /></span><div><strong>{tu("Notification service is in simulation mode")}</strong><p>{tu("Provider connections can be enabled after template approval.")}</p></div></div>
                <div className="health-metrics"><div><strong>{health.sent}</strong><span>{tu("Sent")}</span></div><div><strong>{rate}%</strong><span>{tu("Delivered")}</span></div><div><strong>{health.failed}</strong><span>{tu("Need retry")}</span></div></div>
            </div>
            <div className="panel list-panel">
                <div className="list-tabs simple-tools"><div><h2>{tu("Delivery activity")}</h2><p>{tu("Every status-triggered customer message")}</p></div></div>
                <div className="table-wrap">
                    <table className="data-table notification-table">
                        <thead><tr><th>{tu("Recipient")}</th><th>{tu("Event")}</th><th>{tu("Channel")}</th><th>{tu("Related item")}</th><th>{tu("Created")}</th><th>{tu("Status")}</th><th /></tr></thead>
                        <tbody>
                            {notifications.data.map(item => (
                                <tr key={item.id}>
                                    <td><strong>{item.customer?.name}</strong></td>
                                    <td>{humanStatus(item.event_type)}</td>
                                    <td><span className={`channel-icon ${item.channel}`}>{item.channel === 'whatsapp' ? <MessageCircle size={15} /> : item.channel === 'sms' ? <Smartphone size={15} /> : <Mail size={15} />} {item.channel}</span></td>
                                    <td>{item.package ? <Link className="link-id" href={route('packages.show', item.package.id)}>{item.package.internal_package_id}</Link> : item.loading_schedule ? <Link className="link-id" href={route('schedules.index')}>{item.loading_schedule.reference}</Link> : item.consolidation ? <Link className="link-id" href={route('consolidations.show', item.consolidation.id)}>{item.consolidation.reference}</Link> : '—'}</td>
                                    <td className="muted-cell">{new Date(item.created_at).toLocaleString()}</td>
                                    <td><StatusBadge status={item.delivery_status} /></td>
                                    <td>{item.delivery_status === 'failed' && <button className="retry-button" onClick={() => router.post(route('notifications.retry', item.id))}><RefreshCw size={14} />{tu("Retry")}</button>}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                    {!notifications.data.length && <div className="empty-state"><Bell size={30} /><h3>{tu("No messages yet")}</h3><p>{tu("Notifications will appear after package events.")}</p></div>}
                </div>
            </div>
        </OperationsLayout>
    );
}
