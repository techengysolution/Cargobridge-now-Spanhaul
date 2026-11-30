import Pagination from '@/Components/Pagination';
import { PageHeading } from '@/Components/ProductUI';
import OwnerLayout from '@/Layouts/OwnerLayout';
import { Head, router, useForm } from '@inertiajs/react';
import { Building2, Inbox, Mail, Phone, Search, CheckCircle, ExternalLink } from 'lucide-react';
import { Fragment, useState } from 'react';
import { tu } from '@/Hooks/useI18n';

const STATUS_LABELS = {
    new: tu('New'),
    contacted: tu('Contacted'),
    qualified: tu('Qualified'),
    won: tu('Won'),
    not_a_fit: tu('Not a fit'),
};

const VOLUME_LABELS = {
    under_100: 'Under 100 / month',
    '100_499': '100–499 / month',
    '500_1999': '500–1,999 / month',
    '2000_plus': '2,000+ / month',
    not_sure: 'Not sure',
};

const PROCESS_LABELS = {
    spreadsheets: 'Spreadsheets',
    messaging: 'Messaging apps',
    other_software: 'Other freight software',
    mixed: 'A mix of tools',
    starting_out: 'Starting out',
};

function referrerLabel(value) {
    if (!value) return 'No external referrer recorded';
    try {
        return new URL(value).hostname;
    } catch {
        return value;
    }
}

function EnquiryEditor({ enquiry, statuses, onClose }) {
    const form = useForm({
        status: enquiry.status,
        owner_notes: enquiry.owner_notes || '',
    });

    const save = event => {
        event.preventDefault();
        form.put(route('owner.sales-enquiries.update', enquiry.id), {
            preserveScroll: true,
            onSuccess: onClose,
        });
    };

    const quickContacted = () => {
        form.setData('status', 'contacted');
        form.put(route('owner.sales-enquiries.update', enquiry.id), { preserveScroll: true });
    };

    const mailto = `mailto:${enquiry.work_email}?subject=Re: Spanhaul for ${encodeURIComponent(enquiry.company_name)}&body=${encodeURIComponent(`Hi ${enquiry.contact_name},\n\nThanks for your enquiry about Spanhaul (${enquiry.company_name}).\n\nYou mentioned ${VOLUME_LABELS[enquiry.monthly_shipments] || enquiry.monthly_shipments} shipments per month, currently using ${PROCESS_LABELS[enquiry.current_process] || enquiry.current_process}.\n\nCan we schedule a 15-min call?\n\nBest,\nSpanhaul team\n`)}`;

    return (
        <form className="sales-enquiry-editor" onSubmit={save}>
            <div className="sales-enquiry-editor-grid">
                <div>
                    <span className="detail-label">{tu("Contact")}</span>
                    <strong>{enquiry.contact_name}{enquiry.role ? ` · ${enquiry.role}` : ''}</strong>
                    <a href={`mailto:${enquiry.work_email}`}><Mail size={15} />{enquiry.work_email}</a>
                    <a href={`tel:${String(enquiry.phone).replace(/[^+\d]/g, '')}`}><Phone size={15} />{enquiry.phone}</a>
                    <div style={{ marginTop: 8, display: 'flex', gap: 6 }}>
                        <a className="btn btn-tiny btn-secondary" href={mailto}><Mail size={12} />{' '}{tu("Email template")}</a>
                        <button type="button" className="btn btn-tiny btn-secondary" onClick={quickContacted}><CheckCircle size={12} />{' '}{tu("Mark contacted")}</button>
                    </div>
                </div>
                <div>
                    <span className="detail-label">{tu("Operation")}</span>
                    <strong>{VOLUME_LABELS[enquiry.monthly_shipments] || enquiry.monthly_shipments}</strong>
                    <span>{PROCESS_LABELS[enquiry.current_process] || enquiry.current_process || tu("Current process not supplied")}</span>
                    <small>{tu("Consent recorded")}{' '}{new Date(enquiry.consent_recorded_at).toLocaleString()}</small>
                    {enquiry.notification_sent_at && <small className="sales-email-status sent">{tu("Sales email sent")}{' '}{new Date(enquiry.notification_sent_at).toLocaleString()}</small>}
                    {enquiry.notification_failed_at && !enquiry.notification_sent_at && <small className="sales-email-status failed">{tu("Sales email delivery failed — follow up from this inbox")}</small>}
                    {!enquiry.notification_sent_at && !enquiry.notification_failed_at && <small className="sales-email-status">{tu("Email status was not recorded for this earlier enquiry")}</small>}
                </div>
            </div>

            {enquiry.message && (
                <div className="sales-enquiry-message">
                    <span className="detail-label">{tu("What they want us to know")}</span>
                    <p>{enquiry.message}</p>
                </div>
            )}

            <div className="sales-enquiry-attribution">
                <span className="detail-label">{tu("First-touch attribution")}</span>
                <dl>
                    <div><dt>{tu("Source")}</dt><dd>{enquiry.utm_source || enquiry.source || 'website'}</dd></div>
                    <div><dt>{tu("Medium")}</dt><dd>{enquiry.utm_medium || tu("Not tagged")}</dd></div>
                    <div><dt>{tu("Campaign")}</dt><dd>{enquiry.utm_campaign || tu("Not tagged")}</dd></div>
                    <div><dt>{tu("CTA / content")}</dt><dd>{enquiry.utm_content || tu("Not tagged")}</dd></div>
                    <div><dt>{tu("Landing page")}</dt><dd>{enquiry.landing_page || tu("Not recorded")}</dd></div>
                    <div><dt>{tu("Referrer")}</dt><dd title={enquiry.referrer || undefined}>{referrerLabel(enquiry.referrer)}</dd></div>
                </dl>
            </div>

            <div className="sales-enquiry-followup">
                <label>
                    <span>{tu("Status")}</span>
                    <select value={form.data.status} onChange={event => form.setData('status', event.target.value)}>
                        {statuses.map(status => <option value={status} key={status}>{STATUS_LABELS[status]}</option>)}
                    </select>
                    {form.errors.status && <small className="field-error">{form.errors.status}</small>}
                    <small>{tu("To close this enquiry, move the status away from \"New\" (for example \"Won\" or \"Not a fit\") and press \"Save follow-up\".")}</small>
                </label>
                <label>
                    <span>{tu("Follow-up notes")}</span>
                    <textarea rows="4" value={form.data.owner_notes} onChange={event => form.setData('owner_notes', event.target.value)} placeholder={tu("Record the latest conversation, next step or reason for closing.")} />
                    {form.errors.owner_notes && <small className="field-error">{form.errors.owner_notes}</small>}
                </label>
            </div>
            <div className="sales-enquiry-actions">
                <button type="button" className="btn btn-secondary" onClick={onClose}>{tu("Hide details")}</button>
                <button type="submit" className="btn btn-primary" disabled={form.processing}>{form.processing ? tu("Saving…") : tu("Save follow-up")}</button>
            </div>
        </form>
    );
}

export default function Index({ enquiries, filters, counts, statuses }) {
    const [search, setSearch] = useState(filters.q || '');
    const [openId, setOpenId] = useState(null);
    const total = Object.values(counts).reduce((sum, value) => sum + Number(value), 0);

    const applyFilter = (key, value) => {
        router.get(route('owner.sales-enquiries.index'), {
            q: search || undefined,
            status: filters.status || undefined,
            [key]: value || undefined,
        }, { preserveState: true, preserveScroll: true });
    };

    return (
        <OwnerLayout>
            <Head title={tu("Sales enquiries")} />
            <PageHeading
                eyebrow={tu("Commercial pipeline")}
                title={tu("Sales enquiries")}
                description={tu("Demo and quote requests submitted through the public Spanhaul site. Quick actions: email template and mark contacted.")}
            />

            <div className="sales-enquiry-stats" aria-label={tu("Sales enquiry totals")}>
                <div><span>{tu("All enquiries")}</span><strong>{total}</strong></div>
                <div style={counts.new>0?{ background:'#F5EBD9' }:undefined}><span>{tu("New")}</span><strong>{counts.new}</strong>{counts.new>0 && <small>{' '}{tu("• needs reply")}</small>}</div>
                <div><span>{tu("Qualified")}</span><strong>{counts.qualified}</strong></div>
                <div><span>{tu("Won")}</span><strong>{counts.won}</strong></div>
            </div>

            <div className="panel list-panel">
                <div className="list-tabs simple-tools">
                    <div>
                        <h2>{tu("Lead inbox")}</h2>
                        <p>{tu("Contact details are retained for up to two years after the last activity.")}{' '}{tu("Enquiries go to info@techengysolutions.com.")}</p>
                    </div>
                </div>

                <form className="filter-bar" onSubmit={event => { event.preventDefault(); applyFilter('q', search); }}>
                    <div className="table-search">
                        <Search size={17} />
                        <input value={search} onChange={event => setSearch(event.target.value)} placeholder={tu("Search company or contact")} aria-label={tu("Search sales enquiries")} />
                    </div>
                    <select value={filters.status || ''} onChange={event => applyFilter('status', event.target.value)} aria-label={tu("Filter sales enquiries by status")}>
                        <option value="">{tu("All statuses")}</option>
                        {statuses.map(status => <option value={status} key={status}>{STATUS_LABELS[status]} ({counts[status]})</option>)}
                    </select>
                    {(filters.q || filters.status) && (
                        <button type="button" className="filter-chip" onClick={() => { setSearch(''); router.get(route('owner.sales-enquiries.index')); }}>{tu("Clear filters")}</button>
                    )}
                </form>

                <div className="table-wrap">
                    <table className="data-table sales-enquiry-table">
                        <thead><tr><th>{tu("Company")}</th><th>{tu("Contact")}</th><th>{tu("Volume")}</th><th>{tu("Received")}</th><th>{tu("Status")}</th><th /></tr></thead>
                        <tbody>
                            {enquiries.data.map(enquiry => (
                                <Fragment key={enquiry.id}>
                                    <tr style={enquiry.status==='new'?{ background:'#F5EBD9' }:undefined}>
                                        <td><div className="owner-table-company"><span className="sales-company-icon"><Building2 size={17} /></span><span><strong>{enquiry.company_name}</strong><small>{PROCESS_LABELS[enquiry.current_process] || tu("Process not supplied")} · {enquiry.utm_source || enquiry.source || 'website'}</small></span></div></td>
                                        <td><strong>{enquiry.contact_name}</strong><br /><small>{enquiry.work_email}</small><br/><small>{enquiry.phone}</small></td>
                                        <td>{VOLUME_LABELS[enquiry.monthly_shipments] || enquiry.monthly_shipments}</td>
                                        <td>{new Date(enquiry.created_at).toLocaleDateString('en-GB')}<br/><small>{new Date(enquiry.created_at).toLocaleTimeString()}</small></td>
                                        <td><span className={`sales-status sales-status-${enquiry.status}`}>{STATUS_LABELS[enquiry.status]}</span></td>
                                        <td>
                                            <div style={{ display: 'flex', gap: 4, flexDirection: 'column' }}>
                                                <button type="button" className="text-button" onClick={() => setOpenId(openId === enquiry.id ? null : enquiry.id)} aria-expanded={openId === enquiry.id}>{openId === enquiry.id ? tu("Hide details") : tu("Review")}</button>
                                                <a className="text-button" style={{ fontSize: 14.5 }} href={`mailto:${enquiry.work_email}`}><Mail size={11} /> {tu("Email")}</a>
                                            </div>
                                        </td>
                                    </tr>
                                    {openId === enquiry.id && (
                                        <tr className="sales-editor-row"><td colSpan="6"><EnquiryEditor enquiry={enquiry} statuses={statuses} onClose={() => setOpenId(null)} /></td></tr>
                                    )}
                                </Fragment>
                            ))}
                        </tbody>
                    </table>

                    {!enquiries.data.length && (
                        <div className="empty-state"><Inbox size={30} /><h3>{tu("No enquiries match those filters")}</h3><p>{tu("New demo requests will appear here automatically.")}</p></div>
                    )}
                </div>
                <Pagination paginator={enquiries} />
            </div>
        </OwnerLayout>
    );
}

