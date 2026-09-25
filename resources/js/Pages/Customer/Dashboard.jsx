import CustomerLayout from '@/Layouts/CustomerLayout';
import FormField from '@/Components/FormField';
import CustomerAiChatbot from '@/Components/CustomerAiChatbot';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowRight, Box, Check, CheckCircle2, CircleHelp, Clock3, Copy, CreditCard, Download, FileText, Landmark, MapPin, MessageCircle, PackagePlus, Pencil, Plane, Plus, Ship, Truck, WalletCards, X, Bell, Smartphone, Mail } from 'lucide-react';
import { humanStatus, MethodBadge, PrimaryButton, SecondaryButton, StatusBadge } from '@/Components/ProductUI';
import { useEffect, useState } from 'react';
import { tu } from '@/Hooks/useI18n';

const money = (amount, currency) => `${currency} ${Number(amount || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;

const copyText = async text => {
    if (navigator.clipboard?.writeText) return navigator.clipboard.writeText(text);
    const field = document.createElement('textarea');
    field.value = text;
    field.setAttribute('readonly', '');
    field.style.position = 'fixed';
    field.style.opacity = '0';
    document.body.appendChild(field);
    field.select();
    document.execCommand('copy');
    field.remove();
};

export default function Dashboard({ customer, companies, packages, loadingSchedules, metrics, updates = [], charges = [], clearances = [], payments = [], statement = null, paystack = { enabled: false }, focus = null, recent = [], unreadCount = 0 }) {
    const activeCompany = focus ? companies.find(c => c.company_id === focus) : companies[0];
    const brandColor = activeCompany?.brand_color || '#16324F';
    const [registerOpen, setRegisterOpen] = useState(false);
    const [copied, setCopied] = useState(null);
    const [problemOpen, setProblemOpen] = useState(false);
    const [editingPackage, setEditingPackage] = useState(null);

    const initialCustomerId = companies[0]?.customer_id || activeCompany?.customer_id || '';
    const register = useForm({
        customer_id: initialCustomerId,
        courier_tracking_number: '',
        shipping_method: 'air',
        description: '',
        expected_quantity: 1,
    });
    const problem = useForm({ package_id: '', subject: '', message: '' });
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
    const submitProblem = e => {
        e.preventDefault();
        problem.post(route('customer.problems.store'), {
            preserveScroll: true,
            onSuccess: () => { setProblemOpen(false); problem.reset(); },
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

    useEffect(() => {
        if (!photoView) return undefined;
        const onKey = (event) => { if (event.key === 'Escape') setPhotoView(null); };
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    }, [photoView]);

    const openEdit = (pkg) => {
        setEditingPackage(pkg);
    };

    return (
        <CustomerLayout onRegister={() => setRegisterOpen(true)} onProblem={() => setProblemOpen(true)}>
            <Head title={tu("My shipments")} />
            <section className="customer-welcome">
                <div>
                    <span className="eyebrow">{tu("MY SHIPMENTS")}</span>
                    <h1>{tu("Hello,")}{' '}{customer.name}</h1>
                    <p>{tu("Here’s the latest movement across your registered packages.")}</p>
                    {activeCompany && (
                        <div className="brand-chip customer-welcome-brand">
                            {activeCompany.logo_data ? <img className="company-logo-sm" src={activeCompany.logo_data} alt="" /> : <span className="customer-header-logo-fallback" style={{ background: brandColor }}>{activeCompany.name.split(' ').map(w => w[0]).slice(0, 2).join('').toUpperCase()}</span>}
                            <strong style={{ color: brandColor }}>{activeCompany.name}</strong>
                        </div>
                    )}
                </div>
                <button onClick={() => setRegisterOpen(true)}><Plus size={17} />{tu("Register expected package")}</button>
            </section>

            <section className="customer-rollout-banner">
                <MessageCircle size={19} />
                <div>
                    <strong>{tu("Every update lands here and by SMS")}{' '}{unreadCount > 0 && <span style={{ background: '#A33A32', color: '#fff', padding: '2px 8px', borderRadius: 12, fontSize: 14.5, marginLeft: 6 }}>{unreadCount} new</span>}</strong>
                    <p>{tu("Shipment, bill and payment changes arrive in this portal and as text messages with tracking link ?q=TRACKING; WhatsApp adds itself automatically once Meta approves the templates.")}</p>
                </div>
                <CreditCard size={19} />
                <div>
                    <strong>{paystack.enabled ? tu("Secure Paystack payments are opening company by company") : tu("Secure Paystack payments are being prepared")}</strong>
                    <p>{tu("Your China and Ghana teams already share the same charge, paid amount and outstanding balance.")}</p>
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
                            <button type="button" onClick={() => copyText(c.collection.code).then(() => setCopied(`code-${c.id}`))}>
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

            <section className="customer-warehouse-card">
                <div className="customer-section-head"><div><h2>{tu("Where to send your goods")}</h2><p>{tu("Give this address to your supplier. Then register the tracking number here as soon as they ship.")}</p></div></div>
                <div className="customer-warehouse-list">
                    {companies.filter(c => c.warehouse_address_block).map(company => (
                        <div className="customer-warehouse-row" key={company.company_id}>
                            <div><strong>{company.name}</strong><p className="customer-mark-line">{tu("Your personalized China warehouse details — send this entire block to your supplier and put the mark on every carton.")}</p><pre className="customer-address-block">{company.warehouse_address_block}</pre>{company.support_phone && <small>{tu("Questions:")} {company.support_phone}</small>}</div>
                            <button type="button" onClick={async () => { await copyText(company.warehouse_address_block); setCopied(company.company_id); setTimeout(() => setCopied(null), 2000); }}>{copied === company.company_id ? tu("Copied") : tu("Copy full address")}</button>
                        </div>
                    ))}
                    {!companies.some(c => c.warehouse_address_block) && <p className="customer-warehouse-empty">{tu("Your shipping company has not published a complete warehouse address yet. Please contact them.")}</p>}
                </div>
            </section>

            <section className="customer-metric-grid">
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
                    <div className="customer-section-head"><div><h2>{tu("Bills & payments")}</h2><p>{tu("Confirmed shipping bills only. Paystack payments settle to the named shipping company; both China and Ghana teams see the updated status.")}</p></div></div>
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
                                        {!customer.email && <input type="email" aria-label={tu("Receipt email for :charge_reference", { charge_reference: charge.reference })} required value={payment.data.email} onChange={event => payment.setData('email', event.target.value)} placeholder={tu("Email for Paystack receipt")} />}
                                        <button type="submit" disabled={payment.processing}><CreditCard size={15} />{payment.processing ? tu("Opening Paystack…") : tu("Pay :value1", { value1: money(charge.outstanding, charge.currency) })}</button>
                                    </form>
                                ) : <span className="paystack-soon">{tu("Paystack checkout opens when your company activates it")}</span>)}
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
                    </div>
                    <table className="customer-statement-table">
                        <thead><tr><th>{tu("Date")}</th><th>{tu("What it was")}</th><th>{tu("Charged")}</th><th>{tu("Paid")}</th><th>{tu("Balance")}</th></tr></thead>
                        <tbody>
                            {statement.rows.map((row, index) => (
                                <tr key={index}>
                                    <td>{row.at ? new Date(row.at).toLocaleDateString() : '—'}</td>
                                    <td>
                                        {row.description}
                                        {row.note ? <small className="cell-note">{row.note}</small> : null}
                                        {row.link ? <a className="customer-doc-link" href={row.link} target="_blank" rel="noreferrer noopener"><Download size={12} /> {tu("Receipt")}</a> : null}
                                    </td>
                                    <td className="num">{row.debit !== null ? money(row.debit, row.currency) : ''}</td>
                                    <td className="num">{row.credit !== null ? money(row.credit, row.currency) : ''}</td>
                                    <td className="num">{money(row.balance, row.currency)}</td>
                                </tr>
                            ))}
                        </tbody>
                        <tfoot>
                            {Object.entries(statement.totals || {}).map(([currency, figures]) => (
                                <tr key={currency}>
                                    <td colSpan={2}>{tu("Billed")} {money(figures.billed, currency)}{' '}{tu("· paid")}{' '}{money(figures.paid, currency)}</td>
                                    <td colSpan={3} className="num">{tu("Outstanding")} {money(figures.outstanding, currency)}</td>
                                </tr>
                            ))}
                        </tfoot>
                    </table>
                    {statement.row_count > statement.rows.length && <p className="cell-note">{tu("Showing the")}{' '}{statement.rows.length}{' '}{tu("most recent movements of")}{' '}{statement.row_count}{' '}{tu("— the downloaded statement has them all.")}</p>}
                    {payments.length > 0 && (
                        <div className="customer-payment-list">
                            <h3>{tu("Payments received")}</h3>
                            {payments.map(payment => (
                                <div key={payment.id}>
                                    <span><strong>{money(payment.amount, payment.currency)}</strong> · {payment.consolidation_reference || 'bill'}{payment.channel ? ` · ${payment.channel}` : ''}{payment.refunded > 0 ? tu("· refunded :value1", { value1: money(payment.refunded, payment.currency) }) : ''}</span>
                                    <small>{payment.paid_at ? new Date(payment.paid_at).toLocaleDateString() : ''} · {payment.reference}</small>
                                    <a className="customer-doc-link" href={payment.receipt_url} target="_blank" rel="noreferrer noopener"><Download size={14} /> {tu("Receipt")}</a>
                                </div>
                            ))}
                        </div>
                    )}
                </section>
            )}

            <section className="customer-packages-card">
                <div className="customer-section-head"><div><h2>{tu("Your packages")}</h2><p>{tu("Updates from every shipping company linked to your phone.")}{' '}{packages.filter(p=>p.current_status==='package_expected').length>0 && <small style={{color:'#6F767D'}}>{tu("— Tap pencil to fix a typo before warehouse receives.")}</small>}</p></div></div>
                <div className="customer-package-list">
                    {packages.map(pkg => (
                        <div className="customer-package-row" key={pkg.id} style={{position:'relative'}}>
                            <span className={`customer-package-mode ${pkg.shipping_method}`}>{pkg.shipping_method === 'air' ? <Plane size={20} /> : <Ship size={20} />}</span>
                            <div className="customer-package-main">
                                <span><strong>{pkg.description || tu("Package")}</strong><StatusBadge status={pkg.current_status} /></span>
                                <p className="brand-chip">{pkg.company?.logo_data && <img className="company-logo-sm" src={pkg.company.logo_data} alt="" />}{pkg.courier_tracking_number || pkg.internal_package_id} · {pkg.company?.name} <small style={{color:'#8B9299'}}>({pkg.courier_tracking_number?.length || 0}{' '}{tu("digits)")}</small></p>
                                {pkg.batch ? <p className="customer-package-batch"><Truck size={13} />{tu("On shipment")}{' '}<strong>{pkg.batch.reference}</strong>{pkg.batch.estimated_arrival_at && <span>{' '}{tu("· estimated arrival")}{' '}{new Date(pkg.batch.estimated_arrival_at).toLocaleDateString('en-GB', { day: 'numeric', month: 'short' })}</span>}</p> : <p className="customer-package-batch waiting"><Clock3 size={13} />{pkg.current_status==='package_expected' ? tu("Waiting for China warehouse scan — you can still edit the number") : tu("Not yet assigned to a shipment")}</p>}
                                <div><MethodBadge method={pkg.shipping_method} />{pkg.actual_weight && <span>{pkg.actual_weight} kg</span>}{pkg.expected_quantity && <span>{pkg.expected_quantity} cartons</span>}</div>
                                  {/* The carton itself. A weight on a screen is a claim; a photo of the box is the proof. */}
                                {pkg.photos?.length > 0 && (
                                    <div className="carton-photos">
                                        <span className="carton-photos-label">
                                            {pkg.photos.length === 1 ? tu("Your carton, photographed at the warehouse") : tu("Your carton — :pkg_photos_length photos from the warehouse", { pkg_photos_length: pkg.photos.length })}
                                        </span>
                                        <div className="carton-photos-strip">
                                            {pkg.photos.slice(0, 4).map(photo => (
                                                <button
                                                    key={photo.id}
                                                    type="button"
                                                    className="carton-photo"
                                                    onClick={() => setPhotoView({ photo, pkg })}
                                                    aria-label={tu("Open a photo of your carton")}
                                                >
                                                    <img src={photo.url} alt={tu("Your carton at the warehouse")} loading="lazy" />
                                                </button>
                                            ))}
                                            {pkg.photos.length > 4 && (
                                                <button type="button" className="carton-photo carton-photo-more" onClick={() => setPhotoView({ photo: pkg.photos[4], pkg })}>
                                                    +{pkg.photos.length - 4}
                                                </button>
                                            )}
                                        </div>
                                    </div>
                                )}
                            </div>
                            <span className="customer-package-date"><small>{tu("Updated")}</small>{new Date(pkg.updated_at).toLocaleDateString()}</span>
                            <div style={{display:'flex', gap:6, alignItems:'center'}}>
                                {pkg.current_status==='package_expected' && (
                                    <button type="button" className="icon-btn" aria-label={tu("Edit :value1", { value1: pkg.internal_package_id })} title={tu("Fix typo / edit")} onClick={()=>openEdit(pkg)} style={{background:'#fff', border:'1px solid #E4DDD1', borderRadius:8, padding:6}}>
                                        <Pencil size={16} />
                                    </button>
                                )}
                                <Link href={route('tracking.show', pkg.secure_token)} aria-label={tu("Track :value1", { value1: pkg.internal_package_id })} title={tu("Track :value1", { value1: pkg.internal_package_id })}><ArrowRight size={18} /></Link>
                            </div>
                        </div>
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
                            <div><span className="eyebrow">{tu("EXPECTED PACKAGE")}</span><h2>{tu("Register a package")}</h2><p>{tu("Tell your shipping company what is coming. Copy the number under the barcode — don’t retype from memory.")}</p></div>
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
                                    <small style={{color:'#6F767D', fontSize: 14.5, marginTop:4, display:'block'}}>{tu("Tip: 15 digits for Yunda. If you typed 14, you missed a digit. Copy, don’t memorize.")}</small>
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
                    <div className="customer-section-head"><div><h2><Bell size={16} style={{ display: 'inline', marginRight: 6 }} />{tu("Updates")} {unreadCount > 0 && <span style={{ background: '#A33A32', color: '#fff', padding: '2px 8px', borderRadius: 12, fontSize: 14.5 }}>{unreadCount} new</span>}</h2><p>{tu("Your latest updates, in your own language (")}{updates[0]?.rendered_locale || 'en'}{tu("). Each shows how it reached you — text, in-app, or both.")}</p></div></div>
                    <div className="customer-update-list">
                        {updates.map(u => (
                            <div className="customer-update-row" key={u.id} style={{ opacity: u.read_at ? 0.85 : 1, borderLeft: u.read_at ? '3px solid #E4DDD1' : `3px solid ${brandColor}` }}>
                                <div style={{ flex: 1 }}>
                                    <p style={{ fontWeight: u.read_at ? 400 : 600 }}>{u.rendered_message}</p>
                                    {/* One line per thing that happened. The channels say how it
                                        reached the importer — a text, the app, or both. */}
                                    <small style={{ display: 'flex', gap: 8, alignItems: 'center', flexWrap: 'wrap', marginTop: 4 }}><span style={{ display: 'inline-flex', alignItems: 'center', gap: 8 }}>{(u.channels || [u.channel]).map(channel => <span key={channel} style={{ display: 'inline-flex', alignItems: 'center', gap: 3 }} title={channel === 'sms' ? tu("Sent by text message") : channel === 'app' ? tu("Shown in your portal") : channel}>{channel === 'sms' ? <Smartphone size={12} /> : channel === 'whatsapp' ? <MessageCircle size={12} /> : channel === 'app' ? <Bell size={12} /> : <Mail size={12} />} {channel}</span>)}</span>· {humanStatus(u.event_type)} · {u.package?.internal_package_id || ''}{u.package?.courier_tracking_number ? ` · ${u.package.courier_tracking_number}` : ''} {u.package?.current_status && <StatusBadge status={u.package.current_status} />}</small></div>
                                <span style={{ fontSize: 14.5, whiteSpace: 'nowrap' }}>{new Date(u.created_at).toLocaleDateString()} {new Date(u.created_at).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })}</span>
                            </div>
                        ))}
                    </div>
                </section>
            )}

            {problemOpen && (
                <div className="modal-layer">
                    <div className="modal-scrim" onClick={() => setProblemOpen(false)} />
                    <form className="modal" role="dialog" aria-modal="true" aria-label={tu("Report a problem")} onSubmit={submitProblem}>
                        <div className="modal-head"><div><span className="eyebrow">{tu("CUSTOMER SUPPORT")}</span><h2>{tu("Report a problem")}</h2><p>{tu("Your shipping company will receive this report.")}</p></div><button type="button" className="icon-btn" aria-label={tu("Close problem report dialog")} onClick={() => setProblemOpen(false)}><X size={20} /></button></div>
                        <div className="modal-body">
                            <div className="form-grid">
                                <FormField label={tu("Related package")} className="span-2"><select value={problem.data.package_id} onChange={e => problem.setData('package_id', e.target.value)}><option value="">{tu("General enquiry")}</option>{packages.map(p => <option value={p.id} key={p.id}>{p.internal_package_id} · {p.description}</option>)}</select></FormField>
                                <FormField label={tu("Subject")} required error={problem.errors.subject} className="span-2"><input value={problem.data.subject} onChange={e => problem.setData('subject', e.target.value)} /></FormField>
                                <FormField label={tu("What happened?")} required error={problem.errors.message} className="span-2"><textarea value={problem.data.message} onChange={e => problem.setData('message', e.target.value)} /></FormField>
                            </div>
                        </div>
                        <div className="modal-footer"><SecondaryButton type="button" onClick={() => setProblemOpen(false)}>{tu("Cancel")}</SecondaryButton><PrimaryButton type="submit" icon={CircleHelp}>{tu("Send report")}</PrimaryButton></div>
                    </form>
                </div>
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
        </CustomerLayout>
    );
}
