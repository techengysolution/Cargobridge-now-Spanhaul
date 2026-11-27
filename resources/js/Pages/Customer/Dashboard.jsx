import CustomerLayout from '@/Layouts/CustomerLayout';
import FormField from '@/Components/FormField';
import CustomerAiChatbot from '@/Components/CustomerAiChatbot';
import CustomerPackageRow from '@/Components/CustomerPackageRow';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowRight, Bell, Box, Boxes, Check, CheckCircle2, CircleHelp, Clock3, Copy, CreditCard, Download, ExternalLink, FileText, Image, Landmark, Mail, MapPin, MessageCircle, PackagePlus, Pencil, Plane, Plus, Receipt, Search, Ship, Smartphone, Truck, WalletCards, X } from 'lucide-react';
import { MethodBadge, PackageStatusBadge, PrimaryButton, SecondaryButton, StatusBadge, humanStatus } from '@/Components/ProductUI';
import { useEffect, useState } from 'react';
import { filterPackages, looksLikeTrackingNumber, PACKAGE_FILTERS } from '@/lib/packageList';
import { copyText } from '@/lib/copyText';
import { tu } from '@/Hooks/useI18n';

const money = (amount, currency) => `${currency} ${Number(amount || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;


const DASH_CSS = `
.dash-title-row{display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin-top:4px;}
.dash-info{width:28px;height:28px;border-radius:50%;border:1px solid #CFC6B7;background:#fff;color:#6B6B6B;display:inline-flex;align-items:center;justify-content:center;cursor:help;}
.dash-unread{background:#A33A32;color:#fff;padding:3px 10px;border-radius:12px;font-size:13px;font-weight:600;}
.dash-collapse>summary{list-style:none;cursor:pointer;display:flex;align-items:center;justify-content:space-between;gap:10px;font-weight:700;}
.dash-collapse>summary::-webkit-details-marker{display:none;}
.dash-collapse>summary::before{content:"\\25B6";font-size:11px;margin-right:8px;transition:transform .15s;}
.dash-collapse[open]>summary::before{transform:rotate(90deg);}
.dash-collapse>summary small{font-weight:400;color:#6B6B6B;}
`;

const BH_CSS = `
.bh-cust-grid { display: grid; grid-template-columns: 1fr; gap: 16px; }
.bh-cust-grid > * { grid-column: 1 / -1; min-width: 0; }
.bh-cust-grid > details.customer-warehouse-card { border: 1px solid #E2E8F0; border-radius: 16px; padding: 20px; background: #fff; box-shadow: 0 2px 4px rgba(0,0,0,.02); }
.bh-cust-grid > section { border-radius: 16px; }
@media (min-width: 1024px) {
  .bh-cust-grid { grid-template-columns: repeat(4, minmax(0, 1fr)); }
  .bh-cust-grid > .customer-metric-grid, .bh-cust-grid > .customer-loading-section { grid-column: span 2; }
}
`;

export default function Dashboard({ customer, companies, packages, loadingSchedules, metrics, updates = [], charges = [], consolidations = [], clearances = [], payments = [], statement = null, paystack = { enabled: false }, focus = null, recent = [], unreadCount = 0 }) {
    const activeCompany = focus ? companies.find(c => c.company_id === focus) : companies[0];
    const brandColor = activeCompany?.brand_color || '#16324F';
    const [registerOpen, setRegisterOpen] = useState(false);
    const [copied, setCopied] = useState(null);
    const [editingPackage, setEditingPackage] = useState(null);

    const initialCustomerId = companies[0]?.customer_id || activeCompany?.customer_id || '';
    const register = useForm({
        customer_id: initialCustomerId,
        courier_tracking_number: '',
        shipping_method: 'air',
        description: '',
        expected_quantity: 1,
    });
    const payment = useForm({ email: customer.email || '' });
    const editForm = useForm({
        courier_tracking_number: '',
        shipping_method: 'air',
        description: '',
        expected_quantity: 1,
    });

    useEffect(() => {
        if (!companies.length) return;
        const desired = activeCompany?.customer_id || companies[0]?.customer_id || '';
        if (desired && String(register.data.customer_id) !== String(desired)) {
            register.setData('customer_id', desired);
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [activeCompany?.customer_id, companies.length, focus]);

    useEffect(() => {
        if (editingPackage) {
            editForm.setData({
                courier_tracking_number: editingPackage.courier_tracking_number || '',
                shipping_method: editingPackage.shipping_method || 'air',
                description: editingPackage.description || '',
                expected_quantity: editingPackage.expected_quantity || 1,
            });
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [editingPackage?.id]);

    const submitPackage = e => {
        e.preventDefault();
        try { window.spanhaulTrack && window.spanhaulTrack('register_expected_package'); } catch {}
        register.post(route('customer.packages.store'), {
            preserveScroll: true,
            onSuccess: () => {
                setRegisterOpen(false);
                register.reset('courier_tracking_number', 'description', 'expected_quantity');
                const keepId = activeCompany?.customer_id || companies[0]?.customer_id || '';
                if (keepId) register.setData('customer_id', keepId);
            },
        });
    };
    const submitEdit = e => {
        e.preventDefault();
        if (!editingPackage) return;
        editForm.put(route('customer.packages.update', editingPackage.id), {
            preserveScroll: true,
            onSuccess: () => {
                setEditingPackage(null);
            },
        });
    };

    // The photo the importer tapped, if any. Closed by tapping the backdrop, the
    // Close button, or Escape — the three things a person tries.
    const [photoView, setPhotoView] = useState(null);
    /* Finding a package used to mean scrolling: every carton was a tall card and
       there was no way to look one up by its number. The list is already in the
       page, so searching it costs nothing and answers as you type. */
    const [query, setQuery] = useState('');
    const [statusFilter, setStatusFilter] = useState('all');
    const [openPhotos, setOpenPhotos] = useState(null);

    useEffect(() => {
        if (!photoView) return undefined;
        const onKey = (event) => { if (event.key === 'Escape') setPhotoView(null); };
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    }, [photoView]);

    // The search and filter logic lives in resources/js/lib/packageList.js so it
    // can be tested directly — see preview/package-list/.
    const filteredPackages = filterPackages(packages, query, statusFilter);

    const openEdit = (pkg) => {
        setEditingPackage(pkg);
    };

    return (
        <CustomerLayout onRegister={() => setRegisterOpen(true)}>
            <Head title={tu("My shipments")} />
            <style>{DASH_CSS}</style>
            <div className="bh-cust-grid">
                <style>{BH_CSS}</style>
            <section className="customer-welcome">
                <div>
                    <span className="eyebrow">{tu("MY SHIPMENTS")}</span>
                    <div className="dash-title-row">
                        <h1>{tu("Hello,")}{' '}{customer.name}</h1>
                        <button
                            type="button"
                            className="dash-info"
                            aria-label={tu("About your updates")}
                            title={`${tu("Every update lands here and by SMS. Shipment, bill and payment changes arrive in this portal and as text messages.")} ${paystack.enabled ? tu("Secure online payments are opening company by company.") : tu("Secure online payments are being prepared.")}`}
                        ><CircleHelp size={15} /></button>
                        {unreadCount > 0 && <span className="dash-unread">{unreadCount} {tu("new")}</span>}
                    </div>
                    <p>{tu("Here’s the latest movement across your registered packages.")}</p>
                    <p className="dash-note">{tu("Every update lands here and by SMS.")}</p>
                    {activeCompany && (
                        <div className="brand-chip customer-welcome-brand">
                            {activeCompany.logo_data ? <img className="company-logo-sm" src={activeCompany.logo_data} alt="" /> : <span className="customer-header-logo-fallback" style={{ background: brandColor }}>{activeCompany.name.split(' ').map(w => w[0]).slice(0, 2).join('').toUpperCase()}</span>}
                            <strong style={{ color: brandColor }}>{activeCompany.name}</strong>
                        </div>
                    )}
                </div>
                <div className="customer-welcome-actions">
                    <button type="button" className="btn btn-primary" onClick={() => setRegisterOpen(true)}><Plus size={17} />{tu("Register expected package")}</button>
                    {/* The report form now lives on the one page the menu points
                        at ("Ask the office"); this trip there replaces the dead
                        quick action that only ever worked on this screen. */}
                    <Link className="btn btn-secondary" href={route('customer.problems.index')}><MessageCircle size={17} />{tu("Ask the office")}</Link>
                </div>
            </section>


            {/* Ready to collect is the one thing an importer must act on, so it
                sits above everything else: where, when, what to bring, and the
                code to present at the gate. */}
            {clearances.filter(c => c.collection).map(c => (
                <section className="customer-collection-card" key={`collect-${c.id}`}>
                    <div className="customer-collection-head">
                        <span className="customer-collection-mark"><CheckCircle2 size={20} /></span>
                        <div>
                            <h2>{tu("Your cargo is ready for collection")}</h2>
                            <p>{c.reference ? tu("Consignment :value1", { value1: c.reference }) : tu("Your consignment")}{c.destination ? ` · ${c.destination}` : ''}{c.ready_at ? tu("· ready since :value1", { value1: new Date(c.ready_at).toLocaleDateString() }) : ''}</p>
                        </div>
                    </div>
                    <div className="customer-collection-body">
                        <div className="customer-collection-code">
                            <span>{tu("Collection code")}</span>
                            <strong>{c.collection.code}</strong>
                            <button type="button" onClick={() => copyText(c.collection.code).then(ok => { if (ok) setCopied(`code-${c.id}`); })}>
                                {copied === `code-${c.id}` ? <Check size={14} /> : <Copy size={14} />} {copied === `code-${c.id}` ? tu("Copied") : tu("Copy code")}
                            </button>
                        </div>
                        <dl className="customer-collection-facts">
                            <div><dt><MapPin size={14} /> {tu("Where")}</dt><dd>{c.collection.point || tu("Ask your shipping company")}</dd></div>
                            <div><dt><Clock3 size={14} /> {tu("When")}</dt><dd>{c.collection.hours || tu("During the company’s opening hours")}</dd></div>
                            <div><dt><FileText size={14} />{' '}{tu("What to bring")}</dt><dd>{c.collection.bring || tu("The collection code above and a photo ID for the importer named on the consignment.")}</dd></div>
                        </dl>
                    </div>
                </section>
            ))}

            {companies.length > 1 && (
                <section className="customer-focus-bar">
                    <span>{tu("Viewing:")}</span>
                    <form onSubmit={e => { e.preventDefault(); router.post(route('customer.focus'), { company_id: '' }); }}><button type="submit" className={focus === null ? 'active' : ''}>{tu("All companies")}</button></form>
                    {[...companies].sort((a, b) => {
                        const ia = recent.indexOf(a.company_id); const ib = recent.indexOf(b.company_id);
                        return (ia === -1 ? 99 : ia) - (ib === -1 ? 99 : ib);
                    }).map(c => (
                        <form key={c.company_id} onSubmit={e => { e.preventDefault(); router.post(route('customer.focus'), { company_id: c.company_id }); }}><button type="submit" className={focus === c.company_id ? 'active' : ''}>{c.name}</button></form>
                    ))}
                </section>
            )}

            <details className="customer-warehouse-card dash-collapse" open>
                <summary className="dash-collapse-head"><span>{tu("View China Warehouse Address")}</span><small>{tu("Tap to open and copy")}</small></summary>
                <div className="customer-section-head"><div><h2>{tu("Where to send your goods")}</h2><p>{tu("Copy these fields straight into 1688 or Taobao, or copy the full smart-paste block for your supplier.")}</p></div></div>
                <div className="customer-warehouse-list">
                    {companies.filter(c => c.warehouse_address_block || c.sea_warehouse_address_block).map(company => {
                        const blocks = company.warehouse_addresses?.length
                            ? company.warehouse_addresses
                            : [{
                                method: 'both',
                                label: tu('China warehouse (Air & Sea)'),
                                region: company.china_warehouse_region || '',
                                address: company.china_warehouse_address || '',
                                address_with_mark: company.china_warehouse_address
                                    ? (company.shipping_mark && !company.china_warehouse_address.includes(company.shipping_mark)
                                        ? `${company.china_warehouse_address} (${company.shipping_mark})`
                                        : company.china_warehouse_address)
                                    : (company.shipping_mark || ''),
                                receiver: company.china_warehouse_receiver || '',
                                receiver_with_mark: company.china_warehouse_receiver
                                    ? `${company.china_warehouse_receiver} (${company.shipping_mark})`
                                    : (company.shipping_mark || ''),
                                contact: company.china_warehouse_contact || '',
                                zip: company.china_warehouse_zip || '',
                                block: company.warehouse_address_block,
                            }];
                        const separate = company.has_separate_sea_warehouse && blocks.length > 1;
                        return (
                            <div className="customer-warehouse-company" key={company.company_id}>
                                {blocks.map(entry => {
                                    const copyKey = `${company.company_id}-${entry.method}`;
                                    const isAir = entry.method === 'air';
                                    const isSea = entry.method === 'sea';
                                    const copyLabel = isAir ? tu("Copy Air address") : isSea ? tu("Copy Sea address") : tu("Copy full address");
                                    const fieldRows = [
                                        entry.region ? { key: 'region', label: tu('Region'), value: entry.region } : null,
                                        entry.address_with_mark ? { key: 'address', label: tu('Detailed address'), value: entry.address_with_mark } : null,
                                        entry.receiver_with_mark ? { key: 'receiver', label: tu('Receiver'), value: entry.receiver_with_mark } : null,
                                        entry.contact ? { key: 'phone', label: tu('Phone'), value: entry.contact } : null,
                                        entry.zip ? { key: 'zip', label: tu('Zip code'), value: entry.zip } : null,
                                    ].filter(Boolean);
                                    return (
                                        <div className="customer-warehouse-row" key={copyKey}>
                                            <div className="customer-warehouse-main">
                                                <div className="customer-warehouse-top">
                                                    <div>
                                                        <div className="customer-warehouse-heading">
                                                            <strong>{company.name}</strong>
                                                            <span className={`method-pill method-${entry.method}`}>
                                                                {isAir ? <Plane size={13} /> : isSea ? <Ship size={13} /> : <MapPin size={13} />}
                                                                {entry.label}
                                                            </span>
                                                        </div>
                                                        <p className="customer-mark-line">
                                                            {isAir && separate
                                                                ? tu("Send Air cargo only to this China warehouse. Put your shipping mark on every carton.")
                                                                : isSea && separate
                                                                    ? tu("Send Sea cargo only to this China warehouse. Put your shipping mark on every carton.")
                                                                    : tu("Your personalized 1688 & Taobao receiving address — put your shipping mark on every carton.")}
                                                        </p>
                                                    </div>
                                                    <button type="button" className="customer-copy-primary" onClick={async () => { if (await copyText(entry.block)) { setCopied(copyKey); setTimeout(() => setCopied(null), 2000); } }}>
                                                        {copied === copyKey ? tu("Copied") : copyLabel}
                                                    </button>
                                                </div>

                                                {fieldRows.length > 0 && (
                                                    <div className="customer-1688-list">
                                                        {fieldRows.map(field => {
                                                            const fk = `${copyKey}-${field.key}`;
                                                            return (
                                                                <div className="customer-1688-row" key={fk}>
                                                                    <span className="customer-1688-label">{field.label}</span>
                                                                    <span className="customer-1688-val">{field.value}</span>
                                                                    <button
                                                                        type="button"
                                                                        className="copy-field-btn"
                                                                        onClick={async () => { if (await copyText(field.value)) { setCopied(fk); setTimeout(() => setCopied(null), 1600); } }}
                                                                    >
                                                                        {copied === fk ? tu("Copied") : tu("Copy")}
                                                                    </button>
                                                                </div>
                                                            );
                                                        })}
                                                    </div>
                                                )}

                                                <pre className="customer-address-block">{entry.block}</pre>
                                                <div className="customer-warehouse-meta">
                                                    {company.support_phone && <small>{tu("Questions:")} {company.support_phone}</small>}
                                                    {separate && (
                                                        <a className="customer-card-link" href={route('customer.documents.supplier-card', { customer_id: company.customer_id, method: entry.method })} target="_blank" rel="noreferrer noopener">
                                                            <FileText size={14} /> {isAir ? tu("Air supplier card") : tu("Sea supplier card")}
                                                        </a>
                                                    )}
                                                </div>
                                            </div>
                                        </div>
                                    );
                                })}
                            </div>
                        );
                    })}
                    {!companies.some(c => c.warehouse_address_block || c.sea_warehouse_address_block) && <p className="customer-warehouse-empty">{tu("Your shipping company has not published a complete warehouse address yet. Please contact them.")}</p>}
                </div>
            </details>

            <section className="customer-metric-grid" style={{ display: 'grid', gridTemplateColumns: 'repeat(2, minmax(0, 1fr))', gap: 10 }}>
                <div><span className="customer-metric-icon blue"><Box size={20} /></span><strong>{metrics.active}</strong><p>{tu("Active shipments")}</p></div>
                <div><span className="customer-metric-icon amber"><Clock3 size={20} /></span><strong>{packages.filter(p => p.current_status === 'package_expected').length}</strong><p>{tu("Expected in China")}</p></div>
                <div><span className="customer-metric-icon green"><MapPin size={20} /></span><strong>{metrics.ready}</strong><p>{tu("Ready for collection")}</p></div>
                <div><span className="customer-metric-icon slate"><CheckCircle2 size={20} /></span><strong>{metrics.completed}</strong><p>{tu("Completed")}</p></div>
            </section>

            {loadingSchedules.length > 0 && (
                <section className="customer-loading-section">
                    <div className="customer-section-head"><div><h2>{tu("Upcoming loading dates")}</h2><p>{tu("Prepare and register your goods before the cargo cutoff.")}</p></div></div>
                    <div className="customer-loading-scroll">
                        {loadingSchedules.map(schedule => (
                            <article key={schedule.id}><span className={`customer-package-mode ${schedule.shipping_method}`}>{schedule.shipping_method === 'air' ? <Plane size={20} /> : <Ship size={20} />}</span><div><strong>{schedule.reference}</strong><small>{schedule.company?.name} · {schedule.origin} → {schedule.destination}</small><p><b>{tu("Cutoff:")}</b> {new Date(schedule.cargo_cutoff_at).toLocaleString()}</p><p><b>{tu("Loading:")}</b> {new Date(schedule.loading_at).toLocaleString()}</p></div></article>
                        ))}
                    </div>
                </section>
            )}

            {charges.length > 0 && (
                <section className="customer-finance-card">
                    <div className="customer-section-head"><div><h2>{tu("Bills & payments")}</h2><p>{tu("Confirmed shipping bills only. Online payments settle to the named shipping company; both China and Ghana teams see the updated status.")}</p></div></div>
                    <div className="customer-charge-list">
                        {charges.map(charge => (
                            <article key={charge.id}>
                                <span className={`customer-finance-icon ${charge.status}`}><WalletCards size={20} /></span>
                                <div className="customer-charge-identity"><strong>{charge.reference}</strong><small>{charge.company}{' '}{tu("· confirmed")}{' '}{new Date(charge.confirmed_at).toLocaleDateString()}{charge.due_at ? tu("· due :value1", { value1: new Date(charge.due_at).toLocaleDateString() }) : ''}</small></div>
                                <dl><div><dt>{tu("Charge")}</dt><dd>{money(charge.charge, charge.currency)}</dd></div><div><dt>{tu("Paid")}</dt><dd>{money(charge.paid, charge.currency)}</dd></div><div><dt>{tu("Outstanding")}</dt><dd>{money(charge.outstanding, charge.currency)}</dd></div></dl>
                                {charge.breakdown && charge.breakdown.fx_rate ? <small className="cell-note">{tu(":charge_breakdown_cbm CBM × USD :charge_breakdown_rate = USD :charge_breakdown_quoted_total, at :charge_breakdown_fx_rate per USD 1.00", { charge_breakdown_cbm: charge.breakdown.cbm, charge_breakdown_rate: charge.breakdown.rate, charge_breakdown_quoted_total: charge.breakdown.quoted_total, charge_breakdown_fx_rate: charge.breakdown.fx_rate })}</small> : null}
                                <StatusBadge status={charge.bill_status || charge.status} />
                                {charge.bill_url && (
                                    <a className="customer-doc-link" href={charge.bill_url} target="_blank" rel="noreferrer noopener">
                                        <Download size={14} /> {tu("Bill")} </a>
                                )}
                                {Number(charge.outstanding) > 0 && (charge.can_pay ? (
                                    <form className="customer-pay-form" onSubmit={event => { event.preventDefault(); try { window.spanhaulTrack && window.spanhaulTrack('bill_pay_clicked'); } catch {} payment.post(route('customer.bills.pay', charge.id)); }}>
                                        {!customer.email && <input type="email" aria-label={tu("Receipt email for :charge_reference", { charge_reference: charge.reference })} required value={payment.data.email} onChange={event => payment.setData('email', event.target.value)} placeholder={tu("Email for your receipt")} />}
                                        <button type="submit" disabled={payment.processing}><CreditCard size={15} />{payment.processing ? tu("Opening secure checkout…") : tu("Pay :value1", { value1: money(charge.outstanding, charge.currency) })}</button>
                                    </form>
                                ) : <span className="paystack-soon">{tu("Online checkout opens when your company activates it")}</span>)}
                            </article>
                        ))}
                    </div>
                    {(payment.errors.email || payment.errors.payment) && <p className="customer-payment-error" role="alert">{payment.errors.email || payment.errors.payment}</p>}
                </section>
            )}

            {/* Customs clearing: the stages a person at the port recorded, in
                order, with the agent's name on it. Nothing here is read from
                ICUMS — the official page is one tap away for the declaration
                itself. */}
            {clearances.length > 0 && (
                <section className="customer-customs-card">
                    <div className="customer-section-head"><div><h2><Landmark size={16} style={{ display: 'inline', marginRight: 6 }} />{tu("Customs clearing")}</h2><p>{tu("Recorded by the team at the port as each step happens. The duties and the declaration number are what customs assessed.")}</p></div></div>
                    <div className="customer-clearance-list">
                        {clearances.map(c => (
                            <article key={c.id} className="customer-clearance">
                                <header>
                                    <div>
                                        <strong>{c.reference || tu("Consignment")}{c.destination ? ` · ${c.destination}` : ''}</strong>
                                        <small>{tu("Declaration")} {c.boe_number}{c.agent_name ? tu("· agent: :c_agent_name:value2", { c_agent_name: c.agent_name, value2: c.agent_phone ? ` (${c.agent_phone})` : '' }) : ''}</small>
                                    </div>
                                    <span className={`stage-pill stage-${c.stage}`}>{c.stage_label}</span>
                                </header>
                                <div className="stage-track" aria-hidden="true">
                                    {c.stages.map((stage, index) => (
                                        <span key={stage.key} className={index <= c.position ? 'done' : ''} title={stage.label} />
                                    ))}
                                </div>
                                <dl className="customer-clearance-facts">
                                    {c.risk_label && <div><dt>{tu("Risk channel")}</dt><dd>{c.risk_label}</dd></div>}
                                    {c.duty_assessed !== null && <div><dt>{tu("Duty assessed")}</dt><dd>{money(c.duty_assessed, c.currency || 'GHS')}</dd></div>}
                                    {c.duty_paid !== null && <div><dt>{tu("Duty paid")}</dt><dd>{money(c.duty_paid, c.currency || 'GHS')}</dd></div>}
                                    {c.released_at && <div><dt>{tu("Released")}</dt><dd>{new Date(c.released_at).toLocaleDateString()}</dd></div>}
                                    {c.ready_at && <div><dt>{tu("Ready to collect")}</dt><dd>{new Date(c.ready_at).toLocaleDateString()}</dd></div>}
                                </dl>
                                {c.events.length > 0 && (
                                    <ol className="customer-clearance-events">
                                        {[...c.events].reverse().map((event, index) => (
                                            <li key={index}>
                                                <span className="customer-clearance-dot" aria-hidden="true" />
                                                <div>
                                                    <strong>{event.label}</strong>
                                                    {event.note ? <p>{event.note}</p> : null}
                                                    <small>{event.at ? new Date(event.at).toLocaleDateString() : ''} {event.recorded_by ? tu("· recorded by :event_recorded_by", { event_recorded_by: event.recorded_by }) : `· ${event.by}`}</small>
                                                </div>
                                            </li>
                                        ))}
                                    </ol>
                                )}
                                <a className="customer-doc-link" href={c.icums_url} target="_blank" rel="noreferrer noopener">
                                    <ExternalLink size={14} /> {c.icums_label || tu("Check on ICUMS")}
                                </a>
                            </article>
                        ))}
                    </div>
                </section>
            )}

            {/* The running statement: every bill and every payment in order,
                with the balance after each line, and the whole thing available
                as a printable page or a file. */}
            {statement && statement.rows.length > 0 && (
                <section className="customer-statement-card">
                    <div className="customer-section-head"><div><h2><FileText size={16} style={{ display: 'inline', marginRight: 6 }} />{tu("Statement & receipts")}</h2><p>{tu("Your running account with")}{' '}{statement.company?.name || tu("your shipping company")}{' '}{tu("— bills, payments and the balance after each line.")}</p></div></div>
                    <div className="customer-statement-downloads">
                        <a className="customer-doc-link" href={route('customer.documents.statement', { customer_id: statement.customer?.id })} target="_blank" rel="noreferrer noopener"><FileText size={14} />{' '}{tu("Statement (print)")}</a>
                        <a className="customer-doc-link" href={route('customer.documents.statement.csv', { customer_id: statement.customer?.id })}><Download size={14} />{' '}{tu("Statement (CSV)")}</a>
                        {/* Any period, not just the whole history: the records page
                            holds the date range and the receipts (owner's item D). */}
                        <Link className="customer-doc-link" href={route('customer.documents.index', { customer_id: statement.customer?.id })}><Receipt size={14} />{' '}{tu("Choose a period")}</Link>
                    </div>
                    <div className="cs-list" data-statement-list>
                        {statement.rows.map((row, index) => (
                            <article key={index} className="cs-tile">
                                <div className="cs-top">
                                    <div className="cs-what">
                                        <strong>{row.description}</strong>
                                        <span className="cs-date">{row.at ? new Date(row.at).toLocaleDateString() : '—'}</span>
                                        {row.note ? <small className="cell-note">{row.note}</small> : null}
                                        {row.link ? <a className="customer-doc-link" href={row.link} target="_blank" rel="noreferrer noopener"><Download size={12} /> {tu("Receipt")}</a> : null}
                                    </div>
                                    <div className="cs-balance"><span>{tu("Balance")}</span><strong>{money(row.balance, row.currency)}</strong></div>
                                </div>
                                <div className="cs-amounts">
                                    <span><small>{tu("Charged")}</small>{row.debit !== null ? money(row.debit, row.currency) : ''}</span>
                                    <span><small>{tu("Paid")}</small>{row.credit !== null ? money(row.credit, row.currency) : ''}</span>
                                </div>
                            </article>
                        ))}
                        {Object.entries(statement.totals || {}).map(([currency, figures]) => (
                            <div key={currency} className="cs-totals">
                                <span>{tu("Billed")} {money(figures.billed, currency)}{' '}{tu("· paid")}{' '}{money(figures.paid, currency)}</span>
                                <strong>{tu("Outstanding")} {money(figures.outstanding, currency)}</strong>
                            </div>
                        ))}
                    </div>
                    {statement.row_count > statement.rows.length && <p className="cell-note">{tu("Showing the")}{' '}{statement.rows.length}{' '}{tu("most recent movements of")}{' '}{statement.row_count}{' '}{tu("— the downloaded statement has them all.")}</p>}
                    {payments.length > 0 && (
                        <div className="customer-payment-list">
                            <h3>{tu("Payments received")}</h3>
                            {payments.map(payment => (
                                <div key={payment.id}>
                                    <span><strong>{money(payment.amount, payment.currency)}</strong> · {payment.consolidation_reference || tu("bill")}{payment.channel ? ` · ${payment.channel}` : ''}{payment.refunded > 0 ? tu("· refunded :value1", { value1: money(payment.refunded, payment.currency) }) : ''}</span>
                                    <small>{payment.paid_at ? new Date(payment.paid_at).toLocaleDateString() : ''} · {payment.reference}</small>
                                    <a className="customer-doc-link" href={payment.receipt_url} target="_blank" rel="noreferrer noopener"><Download size={14} /> {tu("Receipt")}</a>
                                </div>
                            ))}
                        </div>
                    )}
                </section>
            )}

            {/* Consolidated cargo stops being a pile of separate cartons the
                moment it is grouped: one group, one code — the code printed on
                every carton — with each package inside it listed by its own
                tracking number and where that package is now. This is the
                screen half of the rule that a batch status change texts the
                importer once for the group. */}
            {consolidations.length > 0 && (
                <section className="customer-groups-card">
                    <div className="customer-section-head">
                        <div><h2><Boxes size={16} style={{ display: 'inline', marginRight: 6 }} />{tu("Consolidated shipments")}</h2><p>{tu("Packages travelling together as one consignment, and every carton inside each one.")}</p></div>
                    </div>
                    <div className="customer-group-list">
                        {consolidations.map(group => (
                            <details className="customer-group" key={group.id} open={group.stage !== 'delivered' && group.packages.length <= 3}>
                                <summary>
                                    <span className="customer-group-main">
                                        <strong>{group.reference}</strong>
                                        <small>{group.packages.length}{' '}{tu("packages")} · {group.cartons}{' '}{tu("cartons")}{group.company ? ` · ${group.company}` : ''}</small>
                                    </span>
                                    {group.stage && <PackageStatusBadge status={group.stage} />}
                                </summary>
                                <div className="customer-group-body">
                                    <p className="customer-group-note">
                                        {group.stage_label ? `${tu("Now at")}: ${group.stage_label}. ` : ''}
                                        {group.all_at_one_stage
                                            ? tu("Every package in this group is at this stage.")
                                            : tu("Shown at the stage of the package that still needs attention — the rest are further along.")}
                                    </p>
                                    <ul className="customer-group-items">
                                        {group.packages.map(item => (
                                            <li key={item.id}>
                                                <span className="customer-group-item-copy">
                                                    <strong>{item.code}</strong>
                                                    {item.tracking && <code>{item.tracking}</code>}
                                                </span>
                                                <PackageStatusBadge status={item.status} />
                                            </li>
                                        ))}
                                    </ul>
                                </div>
                            </details>
                        ))}
                    </div>
                </section>
            )}

            <section className="customer-packages-card">
                <div className="customer-section-head">
                    <div><h2>{tu("Your packages")}</h2><p>{tu("Your newest packages. Every one you own, with its journey, is on")}{' '}<Link className="customer-package-all-link" href={route('customer.packages.index')}>{tu("All packages")}</Link>{'. '}{tu("Updates from every shipping company linked to your phone.")}{' '}{packages.filter(p=>p.current_status==='package_expected').length>0 && <small style={{color:'#6F767D'}}>{tu("— Tap pencil to fix a typo before warehouse receives.")}</small>}</p></div>
                </div>

                {/* Finding one carton among many is the everyday job here. Search
                    matches whatever the importer has in front of them — the number
                    off the supplier's form, our own reference, the description, or
                    the shipment — and answers as they type, because the list is
                    already in the page. */}
                <div className="customer-package-tools">
                    <label className="customer-package-search">
                        <Search size={16} />
                        <input
                            type="search"
                            value={query}
                            onChange={e => setQuery(e.target.value)}
                            placeholder={tu("Search a tracking number, reference or description")}
                            aria-label={tu("Search your packages")}
                        />
                        {query !== '' && (
                            <button type="button" aria-label={tu("Clear search")} onClick={() => setQuery('')}><X size={15} /></button>
                        )}
                    </label>
                    <div className="customer-package-filters" role="group" aria-label={tu("Show only")}>
                        {PACKAGE_FILTERS.map(([key, label]) => (
                            <button
                                key={key}
                                type="button"
                                className={statusFilter === key ? 'active' : ''}
                                aria-pressed={statusFilter === key}
                                onClick={() => setStatusFilter(key)}
                            >
                                {label}
                            </button>
                        ))}
                    </div>
                </div>

                {filteredPackages.length > 0 && (
                    <p className="customer-package-count">
                        {statusFilter === 'all' && query === ''
                            ? tu(":count packages", { count: packages.length })
                            : tu("Showing :shown of :count packages", { shown: filteredPackages.length, count: packages.length })}
                    </p>
                )}

                {packages.length > 0 && filteredPackages.length === 0 && (
                    <div className="customer-package-none">
                        <p>{tu("No package matches :query.", { query: query || tu("that filter") })}</p>
                        {/* A number they searched and we do not have is usually cargo
                            on its way — offering to register it right here saves the
                            trip back to the top of the page. */}
                        {looksLikeTrackingNumber(query) && (
                            <button
                                type="button"
                                className="btn btn-primary btn-tiny"
                                onClick={() => {
                                    register.setData('courier_tracking_number', query.trim());
                                    setRegisterOpen(true);
                                }}
                            >
                                <PackagePlus size={15} />{tu("Register :query", { query: query.trim() })}
                            </button>
                        )}
                    </div>
                )}

                <div className="customer-package-list">
                    {filteredPackages.map(pkg => (
                        <CustomerPackageRow
                            key={pkg.id}
                            pkg={pkg}
                            showCompany={companies.length > 1}
                            photosOpen={openPhotos === pkg.id}
                            onTogglePhotos={() => setOpenPhotos(openPhotos === pkg.id ? null : pkg.id)}
                            onEdit={openEdit}
                            onOpenPhoto={(photo, p) => setPhotoView({ photo, pkg: p })}
                        />
                    ))}
                    {!packages.length && (
                        <div className="customer-empty"><PackagePlus size={34} /><h3>{tu("No packages yet")}</h3><p>{tu("Register an expected package to receive automatic updates.")}</p><button onClick={() => setRegisterOpen(true)}>{tu("Register package")}</button></div>
                    )}
                </div>
            </section>

            {registerOpen && (
                <div className="modal-layer">
                    <div className="modal-scrim" onClick={() => setRegisterOpen(false)} />
                    <form className="modal" role="dialog" aria-modal="true" aria-label={tu("Register a package")} onSubmit={submitPackage}>
                        <div className="modal-head">
                            <div><span className="eyebrow">{tu("EXPECTED PACKAGE")}</span><h2>{tu("Register a package")}</h2><p>{tu("Tell your shipping company what is coming. Copy the number beneath the barcode rather than typing it from memory.")}</p></div>
                            <button type="button" className="icon-btn" aria-label={tu("Close register package dialog")} onClick={() => setRegisterOpen(false)}><X size={20} /></button>
                        </div>
                        <div className="modal-body">
                            <div className="form-grid">
                                {companies.length > 1 && (
                                    <FormField label={tu("Shipping company")} required error={register.errors.customer_id} className="span-2">
                                        <select value={register.data.customer_id} onChange={e => register.setData('customer_id', e.target.value)}>
                                            {companies.map(c => <option value={c.customer_id} key={c.customer_id}>{c.name}</option>)}
                                        </select>
                                    </FormField>
                                )}
                                {companies.length <= 1 && register.errors.customer_id && (
                                    <p className="form-error span-2" role="alert" style={{ color: '#A33A32', fontSize: 16 }}>{register.errors.customer_id}</p>
                                )}
                                <FormField label={tu("Chinese tracking number")} required error={register.errors.courier_tracking_number} className="span-2">
                                    <input value={register.data.courier_tracking_number} onChange={e => register.setData('courier_tracking_number', e.target.value)} placeholder={tu("e.g. 435322492298732 — copy from under barcode")} autoFocus />
                                    <small style={{color:'#4f8171', fontSize: 14.5, marginTop:4, display:'block'}}>{tu("Already arrived? Register it anyway — if the warehouse has scanned this carton, it goes into your account straight away.")}</small>
                                    <small style={{color:'#6F767D', fontSize: 14.5, marginTop:4, display:'block'}}>{tu("Note: Yunda numbers have 15 digits. A 14-digit entry is missing one. Copy the number rather than memorising it.")}</small>
                                </FormField>
                                <FormField label={tu("Description")} required error={register.errors.description} className="span-2">
                                    <input value={register.data.description} onChange={e => register.setData('description', e.target.value)} placeholder={tu("What goods are expected?")} />
                                </FormField>
                                <FormField label={tu("Quantity")} error={register.errors.expected_quantity}>
                                    <input type="number" min="1" value={register.data.expected_quantity} onChange={e => {
                                        const v = e.target.value;
                                        if (v === '') { register.setData('expected_quantity', ''); return; }
                                        const n = parseInt(v, 10);
                                        register.setData('expected_quantity', isNaN(n) ? '' : n);
                                    }} />
                                </FormField>
                                <FormField label={tu("Shipping method")} required error={register.errors.shipping_method}>
                                    <div className="customer-method-choice" style={{ marginTop: 6 }}>
                                        <button type="button" className={register.data.shipping_method === 'air' ? 'selected' : ''} onClick={() => register.setData('shipping_method', 'air')}><Plane size={19} />{tu("Air")}</button>
                                        <button type="button" className={register.data.shipping_method === 'sea' ? 'selected' : ''} onClick={() => register.setData('shipping_method', 'sea')}><Ship size={19} />{tu("Sea")}</button>
                                    </div>
                                    {(() => {
                                        const selectedCo = companies.find(c => String(c.customer_id) === String(register.data.customer_id)) || activeCompany;
                                        if (!selectedCo?.has_separate_sea_warehouse) return null;
                                        const reg = register.data.shipping_method === 'sea' ? selectedCo.china_sea_warehouse_region : selectedCo.china_warehouse_region;
                                        const street = register.data.shipping_method === 'sea' ? selectedCo.china_sea_warehouse_address : selectedCo.china_warehouse_address;
                                        const addr = [reg, street].filter(Boolean).join(', ');
                                        if (!addr) return null;
                                        return (
                                            <small style={{ color: '#16324F', fontSize: 13.5, marginTop: 6, display: 'block', lineHeight: 1.45 }}>
                                                <strong>{register.data.shipping_method === 'sea' ? tu("Sea warehouse:") : tu("Air warehouse:")}</strong> {addr}
                                            </small>
                                        );
                                    })()}
                                </FormField>
                            </div>
                        </div>
                        <div className="modal-footer">
                            <SecondaryButton type="button" onClick={() => setRegisterOpen(false)}>{tu("Cancel")}</SecondaryButton>
                            <PrimaryButton type="submit" icon={Check} disabled={register.processing}>{register.processing ? tu("Registering…") : tu("Register package")}</PrimaryButton>
                        </div>
                    </form>
                </div>
            )}

            {editingPackage && (
                <div className="modal-layer">
                    <div className="modal-scrim" onClick={() => setEditingPackage(null)} />
                    <form className="modal" role="dialog" aria-modal="true" aria-label={tu("Edit package")} onSubmit={submitEdit}>
                        <div className="modal-head">
                            <div><span className="eyebrow">{tu("EDIT EXPECTED —")}{' '}{editingPackage.internal_package_id}</span><h2>{tu("Fix package details")}</h2><p>{tu("Only expected packages can be edited. This corrects the number warehouse will scan. Original label:")}{' '}<code>{editingPackage.courier_tracking_number}</code> ({editingPackage.courier_tracking_number?.length}{' '}{tu("digits)")}</p></div>
                            <button type="button" className="icon-btn" aria-label={tu("Close edit dialog")} onClick={() => setEditingPackage(null)}><X size={20} /></button>
                        </div>
                        <div className="modal-body">
                            <div className="form-grid">
                                <FormField label={tu("Chinese tracking number")} required error={editForm.errors.courier_tracking_number} className="span-2">
                                    <input value={editForm.data.courier_tracking_number} onChange={e => editForm.setData('courier_tracking_number', e.target.value)} placeholder={tu("Copy from under barcode, e.g. 435322492298732")} autoFocus />
                                    <small style={{color:'#A5761B', fontSize: 14.5, marginTop:4, display:'block'}}>{tu("Current saved:")}{' '}{editingPackage.courier_tracking_number}{' '}{tu("— If label shows 435322492298732 (15 digits) but you saved 43522492298732 (14 digits), you missed a 3 after 435. Paste the 15-digit number.")}{' '}</small>
                                </FormField>
                                <FormField label={tu("Description")} required error={editForm.errors.description} className="span-2">
                                    <input value={editForm.data.description} onChange={e => editForm.setData('description', e.target.value)} />
                                </FormField>
                                <FormField label={tu("Quantity")} error={editForm.errors.expected_quantity}>
                                    <input type="number" min="1" value={editForm.data.expected_quantity} onChange={e => {
                                        const v = e.target.value;
                                        if (v === '') { editForm.setData('expected_quantity', ''); return; }
                                        const n = parseInt(v, 10);
                                        editForm.setData('expected_quantity', isNaN(n) ? '' : n);
                                    }} />
                                </FormField>
                                <FormField label={tu("Shipping method")} required error={editForm.errors.shipping_method}>
                                    <div className="customer-method-choice" style={{ marginTop: 6 }}>
                                        <button type="button" className={editForm.data.shipping_method === 'air' ? 'selected' : ''} onClick={() => editForm.setData('shipping_method', 'air')}><Plane size={19} />{tu("Air")}</button>
                                        <button type="button" className={editForm.data.shipping_method === 'sea' ? 'selected' : ''} onClick={() => editForm.setData('shipping_method', 'sea')}><Ship size={19} />{tu("Sea")}</button>
                                    </div>
                                </FormField>
                            </div>
                        </div>
                        <div className="modal-footer">
                            <SecondaryButton type="button" onClick={() => setEditingPackage(null)}>{tu("Cancel")}</SecondaryButton>
                            <PrimaryButton type="submit" icon={Check} disabled={editForm.processing}>{editForm.processing ? tu("Saving…") : tu("Save correction")}</PrimaryButton>
                        </div>
                    </form>
                </div>
            )}

            {updates.length > 0 && (
                <section className="customer-updates-card">
                    <div className="customer-section-head"><div><h2><Bell size={16} style={{ display: 'inline', marginRight: 6 }} />{tu("Updates")} {unreadCount > 0 && <span style={{ background: '#A33A32', color: '#fff', padding: '2px 8px', borderRadius: 12, fontSize: 14.5 }}>{unreadCount} {tu("new")}</span>}</h2><p>{tu("Your latest updates, in your own language (")}{updates[0]?.rendered_locale || 'en'}{tu("). Each shows how it reached you — text, in-app, or both.")}</p></div></div>
                    <div className="customer-update-list">
                        {updates.map(u => (
                            <div className="customer-update-row" key={u.id} style={{ opacity: u.read_at ? 0.85 : 1, borderLeft: u.read_at ? '3px solid #E4DDD1' : `3px solid ${brandColor}` }}>
                                <div style={{ flex: 1 }}>
                                    <p style={{ fontWeight: u.read_at ? 400 : 600 }}>{u.rendered_message}</p>
                                    {/* One line per thing that happened. The channels say how it
                                        reached the importer — a text, the app, or both. */}
                                    <small style={{ display: 'flex', gap: 8, alignItems: 'center', flexWrap: 'wrap', marginTop: 4 }}><span style={{ display: 'inline-flex', alignItems: 'center', gap: 8 }}>{(u.channels || (u.channel ? [u.channel] : [])).map((channel, i) => <span key={channel || `ch-${i}`} style={{ display: 'inline-flex', alignItems: 'center', gap: 3 }} title={channel === 'sms' ? tu("Sent by text message") : channel === 'app' ? tu("Shown in your portal") : channel}>{channel === 'sms' ? <Smartphone size={12} /> : channel === 'whatsapp' ? <MessageCircle size={12} /> : channel === 'app' ? <Bell size={12} /> : <Mail size={12} />} {channel}</span>)}</span>· {humanStatus(u.event_type)} · {u.package?.internal_package_id || ''}{u.package?.courier_tracking_number ? ` · ${u.package.courier_tracking_number}` : ''} {u.package?.current_status && <PackageStatusBadge status={u.package.current_status} />}</small></div>
                                <span style={{ fontSize: 14.5, whiteSpace: 'nowrap' }}>{new Date(u.created_at).toLocaleDateString()} {new Date(u.created_at).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })}</span>
                            </div>
                        ))}
                    </div>
                </section>
            )}

            <CustomerAiChatbot packages={packages} metrics={metrics} customer={customer} companies={companies} />
            {photoView && (
                <div className="carton-lightbox" role="dialog" aria-modal="true" onClick={() => setPhotoView(null)}>
                    <figure onClick={event => event.stopPropagation()}>
                        <img src={photoView.photo.url} alt={tu("Your carton at the warehouse")} />
                        <figcaption>
                            <div>
                                <strong>{photoView.pkg.courier_tracking_number || photoView.pkg.internal_package_id}</strong>
                                <span>
                                    {photoView.pkg.company?.name ? `${photoView.pkg.company.name} · ` : ''}
                                    {photoView.photo.taken_at
                                        ? tu("photographed :value1", { value1: new Date(photoView.photo.taken_at).toLocaleString('en-GB', { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' }) })
                                        : tu("photographed at the warehouse")}
                                </span>
                            </div>
                            <button type="button" className="btn btn-secondary" onClick={() => setPhotoView(null)}>{tu("Close")}</button>
                        </figcaption>
                    </figure>
                </div>
            )}
            </div>
        </CustomerLayout>
    );
}
