import OperationsLayout from '@/Layouts/OperationsLayout';
import { Head, Link, router } from '@inertiajs/react';
import { Bell, BellRing, CheckCheck, ExternalLink } from 'lucide-react';
import { PageHeading } from '@/Components/ProductUI';
import React from 'react';
import { tu } from '@/Hooks/useI18n';

/**
 * The staff inbox.
 *
 * The company hears about every stage of clearing, including the ones the
 * importer is only shown quietly in their portal. That asymmetry is deliberate
 * — the importer should not be texted seven times as their container clears,
 * but the people doing the work need the whole picture in one place.
 */
export default function AlertsIndex({ alerts, unreadCount, canSeeOutboundLog }) {
    const rows = alerts?.data || [];

    const markAllRead = () => router.post(route('staff.alerts.read'), {}, { preserveScroll: true });

    return (
        <OperationsLayout>
            <Head title={tu("Alerts")} />
            <div className="page">
                <PageHeading
                    title={tu("Alerts")}
                    subtitle={tu("Every stage recorded for your consignments, and what your importers were told.")}
                    actions={
                        <>
                            {canSeeOutboundLog && (
                                <Link className="btn btn-secondary" href={route('notifications.index')}>
                                    <ExternalLink size={15} />{' '}{tu("Message log")}{' '}</Link>
                            )}
                            {unreadCount > 0 && (
                                <button type="button" className="btn btn-primary" onClick={markAllRead}>
                                    <CheckCheck size={16} />{' '}{tu("Mark all as read")}{' '}</button>
                            )}
                        </>
                    }
                />

                {unreadCount > 0 && (
                    <p className="alerts-unread-line">
                        <BellRing size={15} /> {unreadCount} unread
                    </p>
                )}

                {rows.length === 0 ? (
                    <div className="empty-state">
                        <Bell size={30} />
                        <h3>{tu("Nothing yet")}</h3>
                        <p>{tu("Alerts appear here as your consignments move.")}</p>
                    </div>
                ) : (
                    <ul className="alert-list">
                        {rows.map((alert) => (
                            <li key={alert.id} className={`alert-row severity-${alert.severity} ${alert.read ? 'is-read' : ''}`}>
                                <div className="alert-mark" aria-hidden="true" />
                                <div className="alert-body">
                                    <div className="alert-title">
                                        <strong>{alert.title}</strong>
                                        {!alert.read && <span className="alert-dot" title={tu("Unread")} />}
                                    </div>
                                    {alert.body && <p>{alert.body}</p>}
                                    <small>
                                        {alert.created_at ? new Date(alert.created_at).toLocaleString() : ''}
                                        {alert.link && (
                                            <>
                                                {' · '}
                                                <Link href={alert.link}>{tu("Open")}</Link>
                                            </>
                                        )}
                                    </small>
                                </div>
                            </li>
                        ))}
                    </ul>
                )}

                {alerts?.links?.length > 3 && (
                    <nav className="pagination" aria-label={tu("Alert pages")}>
                        {alerts.links.map((link, index) =>
                            link.url ? (
                                <Link key={index} href={link.url} className={link.active ? 'active' : ''} dangerouslySetInnerHTML={{ __html: link.label }} />
                            ) : (
                                <span key={index} className="disabled" dangerouslySetInnerHTML={{ __html: link.label }} />
                            ),
                        )}
                    </nav>
                )}
            </div>
        </OperationsLayout>
    );
}
