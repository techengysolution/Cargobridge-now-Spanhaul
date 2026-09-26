import OperationsLayout from '@/Layouts/OperationsLayout';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { CheckCircle2, MessageCircle, Phone, RotateCcw, Send } from 'lucide-react';
import { PageHeading } from '@/Components/ProductUI';
import { tu } from '@/Hooks/useI18n';
import { useState } from 'react';

/**
 * Importers' problem reports — the office's queue.
 *
 * Owner's item E, 26 September 2026: *"Their problem reports get answered."*
 * The report was write-only before this: it arrived, it was stored, and no
 * screen in either portal could read it. Here the office reads the thread,
 * answers it in one box, and the importer is told through their own channel
 * choice — text, in-app, or both.
 *
 * The states are the same three the importer sees on their side: waiting on the
 * office, the office answered, closed.
 */
const when = value => (value ? new Date(value).toLocaleString() : '—');

const TABS = [
    { key: 'open', label: 'Waiting on us' },
    { key: 'answered', label: 'Answered' },
    { key: 'closed', label: 'Closed' },
];

export default function ProblemReportsIndex({ reports, filters = {}, counts = {} }) {
    // Closed to begin with, so the queue reads as a list of subjects; one tap
    // opens the conversation.
    const [open, setOpen] = useState(null);
    const status = filters.status || 'open';

    return (
        <OperationsLayout>
            <Head title={tu("Importer questions")} />
            <div className="page">
                <PageHeading
                    title={tu("Importer questions")}
                    subtitle={tu("Problems importers reported, with the answer in the same thread. Answering tells the importer straight away — by text, in the app, or both, as they chose.")}
                />

                <div className="list-tabs">
                    <div className="tab-row">
                        {TABS.map(tab => (
                            <Link
                                key={tab.key}
                                className={status === tab.key ? 'active' : ''}
                                href={route('staff.problems.index', { status: tab.key })}
                            >
                                {tu(tab.label)}<b>{counts[tab.key] ?? 0}</b>
                            </Link>
                        ))}
                    </div>
                </div>

                {reports.data.length === 0 ? (
                    <div className="card" style={{ padding: 18 }}>
                        <p>{tu("Nothing here. When an importer reports a problem it lands in this list, and the whole company can see it.")}</p>
                    </div>
                ) : (
                    <div className="customer-report-threads">
                        {reports.data.map(report => (
                            <article key={report.id} className="customer-report-card">
                                <div className="customer-report-head">
                                    <div>
                                        <strong>{report.subject}</strong>
                                        <small>
                                            {report.customer?.name}{report.customer?.code ? ` · ${report.customer.code}` : ''} · {when(report.created_at)}
                                            {report.package ? ` · ${report.package.code || report.package.tracking}` : ''}
                                            {report.company ? ` · ${report.company}` : ''}
                                        </small>
                                    </div>
                                    <span className={`report-status report-status-${report.status === 'closed' ? 'closed' : report.status === 'answered' ? 'answered' : 'open'}`}>
                                        {report.status === 'open' ? tu("Waiting on us") : report.status === 'answered' ? tu("Answered") : tu("Closed")}
                                    </span>
                                </div>

                                <div className="customer-report-toolbar">
                                    <button type="button" className="customer-journey-toggle" aria-expanded={open === report.id} onClick={() => setOpen(open === report.id ? null : report.id)}>
                                        <MessageCircle size={15} />{report.thread.length} {tu("messages")}
                                    </button>
                                    {report.customer?.phone && (
                                        <a className="customer-doc-link" href={`tel:${report.customer.phone}`}><Phone size={14} />{report.customer.phone}</a>
                                    )}
                                </div>

                                {open === report.id && (
                                    <div className="customer-report-thread">
                                        <ol>
                                            {report.thread.map(entry => (
                                                <li key={entry.id} className={entry.from === 'staff' ? 'from-office' : 'from-me'}>
                                                    <div className="thread-who">
                                                        {entry.from === 'staff' ? `${tu("Office")}${entry.author ? ` · ${entry.author}` : ''}` : tu("Importer")}
                                                        <small>{when(entry.at)}</small>
                                                    </div>
                                                    <p>{entry.body}</p>
                                                </li>
                                            ))}
                                        </ol>
                                        <AnswerBox report={report} />
                                    </div>
                                )}
                            </article>
                        ))}
                    </div>
                )}

                {reports.last_page > 1 && (
                    <div className="customer-pager">
                        <span>{tu("Page")} {reports.current_page} / {reports.last_page} · {reports.total} {tu("reports")}</span>
                        <div>
                            {reports.current_page > 1 && <Link className="btn btn-secondary" href={route('staff.problems.index', { status, page: reports.current_page - 1 })}>{tu("Newer")}</Link>}
                            {reports.current_page < reports.last_page && <Link className="btn btn-secondary" href={route('staff.problems.index', { status, page: reports.current_page + 1 })}>{tu("Older")}</Link>}
                        </div>
                    </div>
                )}
            </div>
        </OperationsLayout>
    );
}

/** The office's answer, with the option to close the report in the same act. */
function AnswerBox({ report }) {
    const form = useForm({ body: '', close: false });

    const send = event => {
        event.preventDefault();
        form.post(route('staff.problems.reply', report.id), {
            preserveScroll: true,
            onSuccess: () => form.reset('body'),
        });
    };

    return (
        <div className="customer-report-actions">
            <form onSubmit={send}>
                <label>
                    {tu("Answer the importer")}
                    <textarea rows={3} value={form.data.body} onChange={event => form.setData('body', event.target.value)} required />
                </label>
                {form.errors.body && <p className="form-error">{form.errors.body}</p>}
                <label className="checkbox-row">
                    <input type="checkbox" checked={form.data.close} onChange={event => form.setData('close', event.target.checked)} />
                    {tu("Answer and close it — this resolves the report")}
                </label>
                <div className="customer-report-buttons">
                    <button type="submit" className="btn btn-primary" disabled={form.processing}><Send size={15} />{tu("Send answer")}</button>
                    {report.status !== 'closed' && (
                        <button type="button" className="btn btn-secondary" onClick={() => router.post(route('staff.problems.close', report.id), {}, { preserveScroll: true })}>
                            <CheckCircle2 size={15} />{tu("Close without a message")}
                        </button>
                    )}
                    {report.status !== 'open' && (
                        <button type="button" className="btn btn-secondary" onClick={() => router.post(route('staff.problems.reopen', report.id), {}, { preserveScroll: true })}>
                            <RotateCcw size={15} />{tu("Reopen")}
                        </button>
                    )}
                </div>
            </form>
        </div>
    );
}
