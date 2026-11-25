import { tu } from '@/Hooks/useI18n';
import OperationsLayout from '@/Layouts/OperationsLayout';
import { Head, Link, router } from '@inertiajs/react';
import { Bell, HelpCircle, Link2, MessageCircle, RefreshCw, Smartphone } from 'lucide-react';
import { humanStatus, PageHeading, StatusBadge } from '@/Components/ProductUI';
import { useState } from 'react';

// Splits a message into plain text and URLs. With a capture group, split() puts
// the URLs at the odd indexes, so the parts alternate text / link.
const URL_PATTERN = /(https?:\/\/[^\s]+)/g;

function splitMessage(text = '') {
    return (text || '').split(URL_PATTERN)
        .map((part, i) => ({ url: i % 2 === 1, text: part }))
        .filter(part => part.text);
}

function MessageCard({ item, expanded, onToggle }) {
    const parts = splitMessage(item.rendered_message);
    const preview = parts.filter(part => !part.url).map(part => part.text).join('').replace(/\s+/g, ' ').trim();
    const hasLink = parts.some(part => part.url);
    const ChannelIcon = item.channel === 'whatsapp' ? MessageCircle : item.channel === 'sms' ? Smartphone : Bell;

    return (
        <article
            className={`msg-card${item.delivery_status === 'failed' ? ' failed' : ''}`}
            role="button"
            tabIndex={0}
            aria-expanded={expanded}
            onClick={onToggle}
            onKeyDown={event => { if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); onToggle(); } }}
        >
            <div className="msg-top">
                <strong>{item.customer?.name || '—'}</strong>
                <StatusBadge status={item.delivery_status} />
            </div>
            <div className="msg-mid">
                <span>{humanStatus(item.event_type)}</span>
                <span className={`channel-icon ${item.channel}`}><ChannelIcon size={14} /> {item.channel}</span>
                <small>{new Date(item.created_at).toLocaleString()}</small>
            </div>

            {expanded ? (
                <div className="msg-full" onClick={event => event.stopPropagation()}>
                    {parts.map((part, i) => part.url
                        ? <a key={i} className="msg-link" href={part.text} target="_blank" rel="noopener noreferrer"><Link2 size={14} /> {tu("View Tracking Link")}</a>
                        : <span key={i}>{part.text}</span>)}
                    {item.package && <Link className="msg-pkg" href={route('packages.show', item.package.id)}>{item.package.internal_package_id}</Link>}
                </div>
            ) : (
                <p className="msg-preview">{preview}</p>
            )}

            <div className="msg-foot">
                {hasLink && !expanded && <span className="msg-link-hint"><Link2 size={13} /> {tu("Tracking link")}</span>}
                {item.delivery_status === 'failed' && (
                    <button
                        type="button"
                        className="msg-retry"
                        onClick={event => { event.stopPropagation(); router.post(route('notifications.retry', item.id)); }}
                    >
                        <RefreshCw size={14} /> {tu("Retry")}
                    </button>
                )}
            </div>
        </article>
    );
}

export default function Index({ notifications, health, isSimulation }) {
    const rate = health.sent ? Math.min(100, Math.round((health.delivered / Math.max(1, health.sent)) * 100)) : 100;
    const [expanded, setExpanded] = useState(null);

    return (
        <OperationsLayout>
            <Head title={tu("Notification log")} />
            <PageHeading
                eyebrow={tu("Messages")}
                title={tu("Customer messages")}
                actions={
                    <Link className="msg-help" href={route('staff.guide')} aria-label={tu("How messages work")} title={tu("How messages work")}>
                        <HelpCircle size={18} />
                    </Link>
                }
            />

            <div className="msg-hero">
                <span className={`msg-live${isSimulation ? ' test' : ''}`}><i />{isSimulation ? tu("Test") : tu("Live")}</span>
                <span><strong>{health.sent}</strong> {tu("Sent")}</span>
                <span className="msg-dot" aria-hidden="true">•</span>
                <span><strong>{rate}%</strong> {tu("Delivered")}</span>
                <span className="msg-dot" aria-hidden="true">•</span>
                <span className={health.failed ? 'bad' : ''}><strong>{health.failed}</strong> {tu("Failed")}</span>
            </div>

            <div className="msg-grid">
                {notifications.data.map(item => (
                    <MessageCard
                        key={item.id}
                        item={item}
                        expanded={expanded === item.id}
                        onToggle={() => setExpanded(expanded === item.id ? null : item.id)}
                    />
                ))}
                {!notifications.data.length && (
                    <div className="msg-empty">
                        <Bell size={28} />
                        <h3>{tu("No messages yet")}</h3>
                        <p>{tu("Messages will appear after you receive or ship packages.")}</p>
                    </div>
                )}
            </div>

            {notifications.links && (
                <nav className="msg-pager" aria-label={tu("Pages")}>
                    {notifications.links.map((link, i) => (
                        <Link
                            key={i}
                            href={link.url || '#'}
                            preserveScroll
                            dangerouslySetInnerHTML={{ __html: link.label }}
                            className={link.active ? 'on' : ''}
                        />
                    ))}
                </nav>
            )}
        </OperationsLayout>
    );
}
