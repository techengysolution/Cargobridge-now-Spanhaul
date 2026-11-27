import CustomerLayout from '@/Layouts/CustomerLayout';
import FormField from '@/Components/FormField';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, Bell, CircleHelp, CheckCircle2, MessageCircle, Package, Send } from 'lucide-react';
import { tu } from '@/Hooks/useI18n';
import { useState } from 'react';

/**
 * Problems, and the office's answers (owner's item E, 26 September 2026):
 * *"Their problem reports get answered. Today a report goes out and the
 * importer never sees the reply; a short thread with a status closes that
 * loop."*
 *
 * The same page also holds item F — how we reach them per kind of event — for
 * one reason: this is where an importer thinks about messages. "Answer to my
 * report" is one of the choices, so the thread and the choice sit together.
 *
 * Mobile first: one column, the state of a report is a word not a colour, and
 * the reply box is a textarea with a full-width send button.
 */
const when = value => (value ? new Date(value).toLocaleString() : '');

const statusTone = status => (status === 'open' ? 'open' : status === 'answered' ? 'answered' : 'closed');

/** The state of a report in one word — the words the office uses too. */
const statusWord = status => ({ open: 'Waiting on the office', answered: 'The office answered', closed: 'Closed' })[status] || status;

export default function Problems({ companies = [], reports = [], packages = [], notification_preferences = null }) {
    // Closed to begin with: the list stays short on a phone, and the thread a tap away.
    const [openReport, setOpenReport] = useState(null);
    const [preferences, setPreferences] = useState(() => {
        const chosen = notification_preferences?.chosen || {};
        const groups = notification_preferences?.groups || [];
        return groups.reduce((carry, group) => {
            carry[group.key] = Array.isArray(chosen[group.key]) ? chosen[group.key] : null;
            return carry;
        }, {});
    });

    const preferencesForm = useForm({ preferences: {} });

    /* The single door the menu now points at: "Ask the office". Raising a report
       used to be possible only from the dashboard's quick action, so this page
       — the one that holds the threads — had no way to start one. A report
       without a related package is still routed to the importer's own shipping
       company, because the controller resolves the customer itself. */
    const reportForm = useForm({ package_id: '', subject: '', message: '' });
    const [composing, setComposing] = useState(false);

    const sendReport = event => {
        event.preventDefault();
        reportForm.post(route('customer.problems.store'), {
            preserveScroll: true,
            onSuccess: () => { reportForm.reset(); setComposing(false); },
        });
    };

    const toggle = (group, channel) => {
        setPreferences(current => {
            const officeChannels = notification_preferences?.office_channels || ['sms'];
            // Nothing chosen yet means "the office decides" — start from what the
            // office currently does, so ticking a box is never a surprise change.
            const current_ = Array.isArray(current[group]) ? current[group] : officeChannels;
            const next = current_.includes(channel) ? current_.filter(item => item !== channel) : [...current_, channel];
            return { ...current, [group]: next };
        });
    };

    const savePreferences = event => {
        event.preventDefault();
        preferencesForm.transform(() => ({ preferences }));
        preferencesForm.post(route('customer.preferences.notifications'), { preserveScroll: true });
    };

    return (
        <CustomerLayout>
            <Head title={tu("Ask the office")} />

            <div className="customer-page-head">
                <div>
                    <Link className="customer-back" href={route('customer.dashboard')} aria-label={tu("Back to my shipments")}><ArrowLeft size={15} /><span className="customer-back-text">{tu("Back to my shipments")}</span></Link>
                    <h1>{tu("Ask the office")}</h1>
                    <p>{tu("Everything you have reported to your shipping company, with their answer in the same place. Reply here — it stays with the report.")}</p>
                </div>
            </div>

            <section className="customer-statement-card customer-report-new">
                <div className="customer-section-head">
                    <div>
                        <h2><MessageCircle size={16} style={{ display: 'inline', marginRight: 6 }} />{tu("Ask the office")}</h2>
                        <p>{tu("A wrong carton, a bill you do not recognise, a delivery you are waiting for — send it here and the answer comes back in this page.")}</p>
                    </div>
                    {!composing && (
                        <button type="button" className="btn btn-primary btn-tiny" onClick={() => setComposing(true)}>{tu("Start a report")}</button>
                    )}
                </div>
                {composing && (
                    <form className="customer-report-form" onSubmit={sendReport}>
                        <FormField label={tu("What is it about?")} required error={reportForm.errors.subject}>
                            <input value={reportForm.data.subject} onChange={event => reportForm.setData('subject', event.target.value)} maxLength={191} />
                        </FormField>
                        <FormField label={tu("Related package")} hint={tu("Optional — leave it as a general enquiry if it is about a bill or a delivery.")}>
                            <select value={reportForm.data.package_id} onChange={event => reportForm.setData('package_id', event.target.value)}>
                                <option value="">{tu("General enquiry")}</option>
                                {packages.map(pkg => <option value={pkg.id} key={pkg.id}>{pkg.internal_package_id} · {pkg.description}</option>)}
                            </select>
                        </FormField>
                        <FormField label={tu("Tell us what happened")} required error={reportForm.errors.message}>
                            <textarea rows={4} value={reportForm.data.message} onChange={event => reportForm.setData('message', event.target.value)} maxLength={3000} />
                        </FormField>
                        <div className="customer-report-form-actions">
                            <button type="submit" className="btn btn-primary" disabled={reportForm.processing}><Send size={15} />{tu("Send to my shipping company")}</button>
                            <button type="button" className="btn btn-secondary" onClick={() => setComposing(false)}>{tu("Cancel")}</button>
                        </div>
                    </form>
                )}
            </section>

            {reports.length === 0 ? (
                <div className="customer-empty">
                    <CircleHelp size={32} />
                    <h3>{tu("Nothing reported yet")}</h3>
                    <p>{tu("When something is wrong with a carton, a bill or a delivery, report it and the office answers here.")}</p>
                    <button type="button" className="btn btn-primary" onClick={() => setComposing(true)}>{tu("Start a report")}</button>
                </div>
            ) : (
                <div className="customer-report-threads">
                    {reports.map(report => (
                        <article key={report.id} className={`customer-report-card status-${statusTone(report.status)}`}>
                            <div className="customer-report-head">
                                <div>
                                    <strong>{report.subject}</strong>
                                    <small>
                                        {when(report.created_at)}
                                        {report.company ? ` · ${report.company}` : ''}
                                        {report.package ? ` · ${report.package.code || report.package.tracking}` : ''}
                                    </small>
                                </div>
                                <span className={`report-status report-status-${statusTone(report.status)}`}>
                                    {tu(statusWord(report.status))}
                                </span>
                            </div>

                            <button
                                type="button"
                                className="customer-journey-toggle"
                                aria-expanded={openReport === report.id}
                                onClick={() => setOpenReport(openReport === report.id ? null : report.id)}
                            >
                                <MessageCircle size={15} />
                                {report.thread.length > 1
                                    ? `${report.thread.length} ${tu("messages")}`
                                    : tu("Read the conversation")}
                            </button>

                            {openReport === report.id && (
                                <div className="customer-report-thread">
                                    <ol>
                                        {report.thread.map(entry => (
                                            <li key={entry.id} className={entry.from === 'staff' ? 'from-office' : 'from-me'}>
                                                <div className="thread-who">
                                                    {entry.from === 'staff' ? tu("Office") : tu("You")}
                                                    <small>{when(entry.at)}</small>
                                                </div>
                                                <p>{entry.body}</p>
                                            </li>
                                        ))}
                                    </ol>
                                    {report.status === 'closed' && report.resolution_note && (
                                        <p className="cell-note"><CheckCircle2 size={13} /> {tu("Closed:")} {report.resolution_note}</p>
                                    )}
                                    <ReplyBox report={report} />
                                </div>
                            )}
                        </article>
                    ))}
                </div>
            )}

            {/* ── F · how we reach you ─────────────────────────────────── */}
            {notification_preferences && (
                <section className="customer-notification-card">
                    <div className="customer-section-head">
                        <div>
                            <h2><Bell size={16} style={{ display: 'inline', marginRight: 6 }} />{tu("How we reach you")}</h2>
                            <p>{tu("Choose per kind of message: a text message, a message inside the app, or both. Leave a row alone and your shipping company's setting stands.")}</p>
                        </div>
                    </div>
                    <form onSubmit={savePreferences}>
                        <div className="customer-preference-list">
                            {notification_preferences.groups.map(group => {
                                const chosen = preferences[group.key];
                                const officeChannels = notification_preferences.office_channels || [];
                                const effective = Array.isArray(chosen) ? chosen : officeChannels;
                                return (
                                    <fieldset key={group.key} className="customer-preference-row">
                                        <legend>{group.label}<small>{group.hint}</small></legend>
                                        <div className="customer-preference-channels">
                                            {notification_preferences.channels.map(channel => (
                                                <label key={channel.key} className={effective.includes(channel.key) ? 'on' : ''}>
                                                    <input
                                                        type="checkbox"
                                                        checked={effective.includes(channel.key)}
                                                        onChange={() => toggle(group.key, channel.key)}
                                                    />
                                                    {channel.label}
                                                </label>
                                            ))}
                                        </div>
                                        <small className="cell-note">
                                            {Array.isArray(chosen)
                                                ? tu("Your choice")
                                                : `${tu("Following your shipping company:")} ${officeChannels.map(key => notification_preferences.channels.find(c => c.key === key)?.label || key).join(', ')}`}
                                        </small>
                                    </fieldset>
                                );
                            })}
                        </div>
                        <button type="submit" className="btn btn-primary" disabled={preferencesForm.processing}>{tu("Save my choices")}</button>
                    </form>
                </section>
            )}
        </CustomerLayout>
    );
}

/** The importer's answer to the office, on the report it belongs to. */
function ReplyBox({ report }) {
    const form = useForm({ body: '' });
    const closed = report.status === 'closed';

    const send = event => {
        event.preventDefault();
        form.post(route('customer.problems.reply', report.id), {
            preserveScroll: true,
            onSuccess: () => form.reset('body'),
        });
    };

    return (
        <div className="customer-report-actions">
            <form onSubmit={send}>
                <FormField label={closed ? tu("Still not right? Reply and it reopens") : tu("Add to this report")} error={form.errors.body}>
                    <textarea rows={3} value={form.data.body} onChange={event => form.setData('body', event.target.value)} required />
                </FormField>
                <div className="customer-report-buttons">
                    <button type="submit" className="btn btn-primary" disabled={form.processing}><Send size={15} />{tu("Send")}</button>
                    {!closed && (
                        <button
                            type="button"
                            className="btn btn-secondary"
                            onClick={() => router.post(route('customer.problems.close', report.id), {}, { preserveScroll: true })}
                        >
                            <CheckCircle2 size={15} />{tu("Mark as resolved")}
                        </button>
                    )}
                </div>
            </form>
        </div>
    );
}
