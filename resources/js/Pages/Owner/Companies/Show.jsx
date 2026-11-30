import OwnerLayout from '@/Layouts/OwnerLayout';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, Building2, Check, CreditCard, Eye, History, KeyRound, Package, Pencil, Power, Trash2, UserPlus, Users, X, MessageSquare, Truck, AlertTriangle, Bell, Zap, Webhook } from 'lucide-react';
import { useState } from 'react';
import CompanyLogo from '@/Components/CompanyLogo';
import Pagination from '@/Components/Pagination';
import PasswordInput from '@/Components/PasswordInput';
import FormField from '@/Components/FormField';
import { Avatar, PackageStatusBadge, PageHeading, PrimaryButton, SecondaryButton, StatusBadge } from '@/Components/ProductUI';
import { tu } from '@/Hooks/useI18n';

export default function Show({ company, staff, customers, recentPackages, packageMetrics, recentActivity, allStatuses = [], exceptionStatuses = [], smsPilot = {}, notificationsSummary = {}, batchesSummary = {}, companyPurge = {}, packagePurge = {}, customerPurge = {} }) {
    const [open, setOpen] = useState(false);
    const [resetFor, setResetFor] = useState(null);
    // One modal for all three deletions. What is being deleted, what must be
    // typed to confirm it, and where it posts are decided by the row that opens
    // it — and the server checks the same phrase again.
    const [purge, setPurge] = useState(null);
    const [purgeTyped, setPurgeTyped] = useState('');
    const [purging, setPurging] = useState(false);

    const askPurge = (kind, id, label, title, routeName, counts = {}) => {
        setPurge({ kind, id, label, title, routeName, counts });
        setPurgeTyped('');
    };

    const confirmPurge = () => {
        if (!purge || purging) return;
        setPurging(true);
        router.post(route(purge.routeName, purge.id), { confirm: purgeTyped }, {
            onFinish: () => { setPurging(false); setPurge(null); setPurgeTyped(''); },
        });
    };
    const [resetPwd, setResetPwd] = useState('');
    const form = useForm({ name: '', email: '', phone: '', role: 'china_warehouse', password: '' });

    const submit = (event) => {
        event.preventDefault();
        form.post(route('owner.staff.store', company.id), {
            onSuccess: () => { setOpen(false); form.reset(); },
        });
    };

    const totalPackages = Object.values(packageMetrics).reduce((a,b)=>a+Number(b||0),0);

    return (
        <OwnerLayout>
            <Head title={company.name} />
            <PageHeading
                eyebrow={tu("Shipping company")}
                title={company.name}
                description={`${company.plan} ${tu("plan")} · ${company.status} · ${company.paystack_connection_status ? `${tu("Online payment")} ${company.paystack_connection_status}` : tu("Online payment not connected")}`}
                actions={
                    <>
                        <Link className="btn btn-secondary" href={route('owner.companies.index')}><ArrowLeft size={17} />{tu("Companies")}</Link>
                        <Link className="btn btn-secondary" href={route('owner.billing.show', company.id)}><CreditCard size={17} />{tu("Billing")}</Link>
                        <Link className="btn btn-secondary" href={route('owner.company.integrations', company.id)}><Webhook size={17} />{tu("Integration")}</Link>
                        <Link className="btn btn-secondary" href={route('owner.companies.edit', company.id)}><Pencil size={17} />{tu("Edit")}</Link>
                        <button
                            type="button"
                            className={`btn ${company.status === 'active' ? 'btn-danger-soft' : 'btn-primary'}`}
                            onClick={() => {
                                const action = company.status === 'active' ? 'suspend' : 'activate';
                                if (window.confirm(`${action === 'suspend' ? tu("Suspend") : tu("Activate")} ${company.name}?${action === 'suspend' ? ' ' + tu("Its staff will be unable to use the operations portal.") : ''}`)) {
                                    router.post(route('owner.companies.toggle', company.id));
                                }
                            }}
                        >
                            <Power size={17} />{company.status === 'active' ? tu("Suspend") : tu("Activate")}
                        </button>
                    </>
                }
            />

            <div className="owner-company-summary">
                <div className="panel company-profile-card">
                    <CompanyLogo company={company} size={54} className="large" />
                    <div>
                        <StatusBadge status={company.status} />
                        <h2>{company.name}</h2>
                        <p>{company.contact_name || tu("No contact")} · {company.contact_email || company.support_email}</p>
                        <small style={{ display: 'block', marginTop: 4 }}>{company.support_phone || ''}</small>
                    </div>
                    <dl>
                        <div><dt>{tu("Plan")}</dt><dd>{company.plan}</dd></div>
                        <div><dt>{tu("Staff allowance")}</dt><dd>{company.users_count} / {company.staff_limit} {company.users_count >= company.staff_limit && <span style={{color:'#A33A32'}}>{tu("• full")}</span>}</dd></div>
                        <div><dt>{tu("Importers")}</dt><dd>{company.customers_count}</dd></div>
                        <div><dt>{tu("Packages")}</dt><dd>{company.packages_count}</dd></div>
                        <div><dt>{tu("Batches")}</dt><dd>{batchesSummary.total || 0} ({batchesSummary.open || 0}{' '}{tu("open)")}</dd></div>
                    </dl>
                </div>
                <div className="owner-count-cards">
                    <div className="panel"><Users size={19} /><strong>{company.users_count}</strong><span>{tu("Staff accounts")}</span><small>{company.active_admins_count}{' '}{tu("active admins")}</small></div>
                    <div className="panel"><Package size={19} /><strong>{packageMetrics.received_verified_china || 0}</strong><span>{tu("At warehouse")}</span><small>{tu("Ready for shipment")}</small></div>
                    <div className="panel"><Truck size={19} /><strong>{packageMetrics.in_transit || 0}</strong><span>{tu("In transit")}</span><small>{packageMetrics.departed_china || 0} departed</small></div>
                    <div className="panel"><CreditCard size={19} /><strong>{company.subscription ? `${company.subscription.currency} ${Number(company.subscription.amount).toLocaleString()}` : '—'}</strong><span>{company.subscription ? tu(":value1 subscription", { value1: company.subscription.billing_cycle }) : tu("No subscription set")}</span></div>
                </div>
            </div>

            {/* Quick links */}
            <div className="panel" style={{ padding: 12, marginBottom: 16, display: 'flex', gap: 8, flexWrap: 'wrap', alignItems: 'center' }}>
                <strong style={{ fontSize: 15 }}>{tu("Quick links:")}</strong>
                <Link className="btn btn-tiny btn-secondary" href={route('owner.billing.show', company.id)}><CreditCard size={12} /> {tu("Billing")}</Link>
                <Link className="btn btn-tiny btn-secondary" href={route('owner.company.integrations', company.id)}><Webhook size={12} /> {tu("Integration")}</Link>
                <Link className="btn btn-tiny btn-secondary" href={route('owner.reports.index')}><Building2 size={12} /> {tu("Reports")}</Link>
                <Link className="btn btn-tiny btn-secondary" href={route('owner.activity.index', { company: company.id })}><History size={12} />{' '}{tu("Activity for this company")}</Link>
                <Link className="btn btn-tiny btn-secondary" href={route('owner.notifications.index', { company: company.id })}><Bell size={12} />{' '}{tu("Notifications (")}{notificationsSummary.total||0})</Link>
                <Link className="btn btn-tiny btn-secondary" href={route('owner.shipments.index')}><Truck size={12} />{' '}{tu("Shipments (")}{batchesSummary.total||0})</Link>
                {notificationsSummary.failed>0 && <Link className="btn btn-tiny" style={{ background:'#F1D9D6', color:'#8E2F28' }} href={route('owner.notifications.index', { company: company.id, status: 'failed' })}><AlertTriangle size={12} /> {notificationsSummary.failed} failed</Link>}
            </div>

            {/* SMS Pilot & Notifications Summary - NEW */}
            <div className="panel" style={{ padding: 16, marginBottom: 16, display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(240px, 1fr))', gap: 16 }}>
                <div style={{ border: '1px solid #E4DDD1', borderRadius: 8, padding: 12 }}>
                    <div style={{ display: 'flex', alignItems: 'center', gap: 8, marginBottom: 8 }}><Zap size={16} /><strong>{tu("SMS Pilot")}</strong> {smsPilot.upgraded ? <span style={{ background: '#E6F1EB', color: '#16714F', padding: '2px 6px', borderRadius: 4, fontSize: 14.5 }}>{tu("Upgraded")}</span> : <span style={{ background: '#F5EBD9', color: '#8F6716', padding: '2px 6px', borderRadius: 4, fontSize: 14.5 }}>{tu("Pilot")}</span>}</div>
                    <div style={{ fontSize: 16, lineHeight: 1.5 }}>
                        <div>{tu("Free limit:")}{' '}{smsPilot.free_limit} SMS</div>
                        <div>{tu("Used:")} {smsPilot.used} / {smsPilot.free_limit} {smsPilot.remaining <= 10 && <span style={{ color: '#A33A32' }}>{tu("• low")}</span>}</div>
                        <div>{tu("Remaining:")} {smsPilot.remaining}</div>
                        <div>{tu("Window ends:")}{' '}{smsPilot.window_ends}</div>
                        {smsPilot.app_only && <div style={{ color: '#A33A32', fontWeight: 600, marginTop: 4 }}>{tu("App-only mode — SMS cap exceeded")}</div>}
                    </div>
                </div>
                <div style={{ border: '1px solid #E4DDD1', borderRadius: 8, padding: 12 }}>
                    <div style={{ display: 'flex', alignItems: 'center', gap: 8, marginBottom: 8 }}><Bell size={16} /><strong>{tu("Notifications")}</strong></div>
                    <div style={{ fontSize: 16, lineHeight: 1.5 }}>
                        <div>{tu("Total:")} {notificationsSummary.total || 0}</div>
                        <div>{tu("Failed:")} {notificationsSummary.failed || 0} {notificationsSummary.failed > 0 && <span style={{ color: '#A33A32' }}>{tu("• needs retry")}</span>}</div>
                        <div>{tu("Queued:")} {notificationsSummary.queued || 0}</div>
                        <div>{tu("Delivered 24h:")}{' '}{notificationsSummary.delivered_24h || 0}</div>
                    </div>
                </div>
                <div style={{ border: '1px solid #E4DDD1', borderRadius: 8, padding: 12 }}>
                    <div style={{ display: 'flex', alignItems: 'center', gap: 8, marginBottom: 8 }}><Package size={16} /><strong>{tu("Package Status Breakdown")}</strong></div>
                    <div style={{ fontSize: 15, lineHeight: 1.6, maxHeight: 120, overflowY: 'auto' }}>
                        {allStatuses.map(s => <div key={s} style={{ display: 'flex', justifyContent: 'space-between' }}><span>{s.replaceAll('_',' ')}</span><strong>{packageMetrics[s] || 0}</strong></div>)}
                        {exceptionStatuses.map(s => <div key={s} style={{ display: 'flex', justifyContent: 'space-between', color: '#A33A32' }}><span>{s.replaceAll('_',' ')}</span><strong>{packageMetrics[s] || 0}</strong></div>)}
                        <div style={{ borderTop: '1px solid #E4DDD1', marginTop: 4, paddingTop: 4, display: 'flex', justifyContent: 'space-between', fontWeight: 600 }}><span>{tu("Total")}</span><span>{totalPackages}</span></div>
                    </div>
                </div>
            </div>

            <div className="owner-detail-grid">
                <section className="panel">
                    <div className="panel-head border-head">
                        <div>
                            <h2>{tu("Company staff")}</h2>
                            <p>{tu("Create each role, then preview its exact interface.")}</p>
                        </div>
                        <PrimaryButton icon={UserPlus} onClick={() => setOpen(true)}>{tu("Add staff")}</PrimaryButton>
                    </div>
                    <div className="staff-account-list">
                        {staff.data.map((user, index) => (
                            <div key={user.id}>
                                <Avatar name={user.name} tone={index % 2 ? 'blue' : 'violet'} />
                                <span>
                                    <strong>{user.name}</strong>
                                    <small>{user.email} · {user.is_active ? 'active' : 'disabled'}</small>
                                </span>
                                <span className="role-badge">{user.role.replaceAll('_', ' ')}</span>
                                <button className="preview-account" onClick={() => setResetFor(user)}>
                                    <KeyRound size={13} />{tu("Reset")} </button>
                                <button className="preview-account" onClick={() => router.post(route('owner.staff.preview', user.id))}>
                                    <Eye size={13} />{tu("Preview")} </button>
                                <button
                                    type="button"
                                    disabled={user.is_active && user.role === 'company_admin' && company.active_admins_count <= 1}
                                    title={user.is_active && user.role === 'company_admin' && company.active_admins_count <= 1 ? tu("Add another active company administrator before disabling this account.") : undefined}
                                    onClick={() => (!user.is_active || window.confirm(tu("Disable :user_name? They will be unable to use the staff portal until re-enabled.", { user_name: user.name }))) && router.post(route('owner.staff.toggle', user.id))}
                                >
                                    {user.is_active ? tu("Disable") : tu("Enable")}
                                </button>
                            </div>
                        ))}
                        {!staff.data.length && (
                            <div className="empty-state">
                                <Users size={28} />
                                <h3>{tu("No company staff yet")}</h3>
                                <p>{tu("Add a company administrator, China warehouse employee or Ghana operations employee.")}</p>
                            </div>
                        )}
                    </div>
                    <Pagination paginator={staff} />
                </section>

                <section className="panel">
                    <div className="panel-head border-head">
                        <div>
                            <h2>{tu("Importers")}</h2>
                            <p>{tu("Preview the simple customer experience safely.")}</p>
                        </div>
                    </div>
                    <div className="staff-account-list customer-preview-list">
                        {customers.data.map((customer, index) => (
                            <div key={customer.id}>
                                <Avatar name={customer.name} tone={index % 2 ? 'green' : 'blue'} />
                                <span>
                                    <strong>{customer.name}</strong>
                                    <small>{customer.shipping_mark || customer.customer_code} · {customer.phone} · {customer.packages_count} packages</small>
                                </span>
                                <button className="preview-account" onClick={() => router.post(route('owner.customers.preview', customer.id))}>
                                    <Eye size={13} />{tu("Preview portal")}{' '}</button>
                                <button
                                    className="preview-account danger-account"
                                    onClick={() => askPurge('importer', customer.id, customer.name, tu("Delete :customer_name and their data", { customer_name: customer.name }), 'owner.customers.delete', customerPurge[customer.id] || {})}
                                >
                                    <Trash2 size={13} />{tu("Delete")} </button>
                            </div>
                        ))}
                        {!customers.data.length && (
                            <div className="empty-state">
                                <Users size={28} />
                                <h3>{tu("No importers yet")}</h3>
                                <p>{tu("Preview as a company administrator and create a test importer first.")}</p>
                            </div>
                        )}
                    </div>
                    <Pagination paginator={customers} />
                </section>
            </div>

            {/* Deleting a shipping company is the largest thing this panel can do,
                so the counts are on the page before the button, not in a dialog
                after it, and the name has to be typed back to proceed. */}
            <section className="panel danger-zone">
                <div className="panel-head border-head">
                    <div>
                        <h2><AlertTriangle size={16} style={{ display: 'inline', marginRight: 6 }} />{tu("Delete this company")}</h2>
                        <p>{tu("Removes the company and everything belonging to it from the system. This cannot be undone.")}</p>
                    </div>
                </div>
                <div className="danger-zone-body">
                    <div className="danger-counts">
                        {Object.entries(companyPurge.counts || {}).filter(([, n]) => n > 0).map(([what, n]) => (
                            <span key={what}><strong>{n}</strong> {what}</span>
                        ))}
                        {Object.values(companyPurge.counts || {}).every(n => !n) && <span>{tu("Nothing else is attached to this company.")}</span>}
                    </div>
                    {companyPurge.accounting_note && <p className="danger-note">{companyPurge.accounting_note}</p>}
                    <button
                        type="button"
                        className="btn btn-danger-soft"
                        onClick={() => askPurge('company', company.id, company.name, tu("Delete :company_name from the system", { company_name: company.name }), 'owner.companies.delete', Object.fromEntries(Object.entries(companyPurge.counts || {}).filter(([, n]) => n > 0)))}
                    >
                        <Trash2 size={16} />{tu("Delete this company and its data")}
                    </button>
                </div>
            </section>

            {purge && (
                <div className="modal-layer" role="dialog" aria-modal="true" aria-label={purge.title}>
                    <div className="modal-scrim" onClick={() => setPurge(null)} />
                    <div className="modal">
                        <div className="modal-head">
                            <div><span className="eyebrow">{tu("PERMANENT")}</span><h2>{purge.title}</h2></div>
                            <button type="button" className="icon-btn" aria-label={tu("Close")} onClick={() => setPurge(null)}><X size={18} /></button>
                        </div>
                        <div className="modal-body">
                            {Object.keys(purge.counts || {}).length > 0 && (
                                <div className="danger-counts">
                                    {Object.entries(purge.counts).map(([what, n]) => (
                                        <span key={what}><strong>{n}</strong> {what}</span>
                                    ))}
                                </div>
                            )}
                            <p style={{ fontSize: 13.5, lineHeight: 1.65 }}>
                                {purge.kind === 'company'
                                    ? tu("This removes the company's staff, importers, packages, photos, notifications, consolidations and customs records, and deletes the files from disk. TechEngy's own invoices and payments are kept.")
                                    : purge.kind === 'importer'
                                        ? tu("This removes the importer, their packages, photos, notifications, consolidations and payment records against them.")
                                        : tu("This removes the package, its photos, its status history and any notifications about it.")}
                            </p>
                            <FormField label={`${tu("Type the name to confirm")}: ${purge.label}`}>
                                <input autoFocus value={purgeTyped} onChange={event => setPurgeTyped(event.target.value)} placeholder={purge.label} />
                            </FormField>
                        </div>
                        <div className="modal-footer">
                            <SecondaryButton type="button" onClick={() => setPurge(null)}>{tu("Cancel")}</SecondaryButton>
                            <button
                                type="button"
                                className="btn btn-danger-soft"
                                disabled={purging || purgeTyped.trim().toLowerCase() !== purge.label.trim().toLowerCase()}
                                onClick={confirmPurge}
                            >
                                <Trash2 size={15} />{purging ? tu("Deleting…") : tu("Delete permanently")}
                            </button>
                        </div>
                    </div>
                </div>
            )}

            <section className="panel owner-packages-wide">
                <div className="panel-head border-head">
                    <div>
                        <h2>{tu("Recent packages")}</h2>
                        <p>{tu("Full operational visibility for this shipping company")}</p>
                    </div>
                </div>
                <div className="company-recent-list">
                    {recentPackages.map((pkg) => (
                        <div key={pkg.id}>
                            <span>
                                <strong>{pkg.courier_tracking_number || pkg.internal_package_id}</strong>
                                <small>{pkg.courier_tracking_number ? `${pkg.internal_package_id} · ` : ''}{pkg.customer?.name || tu("Unidentified")} · {pkg.description}</small>
                            </span>
                            <PackageStatusBadge status={pkg.current_status} />
                            <button
                                className="preview-account danger-account"
                                onClick={() => askPurge('package', pkg.id, pkg.internal_package_id || pkg.courier_tracking_number, tu("Delete package :value1", { value1: pkg.internal_package_id || pkg.courier_tracking_number }), 'owner.packages.delete', packagePurge[pkg.id] || {})}
                            >
                                <Trash2 size={13} />{tu("Delete")} </button>
                        </div>
                    ))}
                    {!recentPackages.length && (
                        <div className="empty-state">
                            <Package size={28} />
                            <p>{tu("No packages yet.")}</p>
                        </div>
                    )}
                </div>
            </section>

            <section className="panel owner-packages-wide">
                <div className="panel-head border-head">
                    <div>
                        <h2>{tu("Recent control panel activity")}</h2>
                        <p>{tu("Changes made to this company")}</p>
                    </div>
                    <Link className="text-button" href={route('owner.activity.index', { company: company.id })}>
                        <History size={13} />{' '}{tu("Full log")}{' '}</Link>
                </div>
                {recentActivity.map((entry) => (
                    <div className="activity-row" key={entry.id}>
                        <Avatar name={entry.user?.name || 'System'} tone="amber" />
                        <span>
                            <strong>{entry.action.replaceAll(/[._]/g, ' ')}</strong>
                            <span>{entry.description || '—'}</span>
                        </span>
                        <time>{entry.created_at ? new Date(entry.created_at).toLocaleString() : ''}</time>
                    </div>
                ))}
                {!recentActivity.length && (
                    <div className="empty-state">
                        <History size={28} />
                        <p>{tu("Nothing recorded for this company yet.")}</p>
                    </div>
                )}
            </section>

            {open && (
                <div className="modal-layer">
                    <div className="modal-scrim" onClick={() => setOpen(false)} />
                    <form className="modal" onSubmit={submit}>
                        <div className="modal-head">
                            <div>
                                <span className="eyebrow">{company.name}</span>
                                <h2>{tu("Add staff account")}</h2>
                                <p>{tu("Assign the correct operational interface.")}</p>
                            </div>
                            <button type="button" className="icon-btn" aria-label={tu("Close dialog")} onClick={() => setOpen(false)}><X size={20} /></button>
                        </div>
                        <div className="modal-body">
                            <div className="form-grid">
                                <FormField label={tu("Full name")} required>
                                    <input value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} />
                                </FormField>
                                <FormField label={tu("Email")} required>
                                    <input type="email" value={form.data.email} onChange={(event) => form.setData('email', event.target.value)} />
                                </FormField>
                                <FormField label={tu("Phone")}>
                                    <input value={form.data.phone} onChange={(event) => form.setData('phone', event.target.value)} />
                                </FormField>
                                <FormField label={tu("Staff interface")} required>
                                    <select value={form.data.role} onChange={(event) => form.setData('role', event.target.value)}>
                                        <option value="company_admin">{tu("Company administrator")}</option>
                                        <option value="china_warehouse">{tu("China warehouse staff")}</option>
                                        <option value="ghana_operations">{tu("Ghana operations staff")}</option>
                                    </select>
                                </FormField>
                                <FormField label={tu("Temporary password")} required error={form.errors.password} className="span-2">
                                    <PasswordInput
                                        minLength={8}
                                        value={form.data.password}
                                        onChange={(event) => form.setData('password', event.target.value)}
                                        autoComplete="new-password"
                                        placeholder={tu("At least 8 characters")}
                                    />
                                </FormField>
                            </div>
                        </div>
                        <div className="modal-footer">
                            <SecondaryButton onClick={() => setOpen(false)}>{tu("Cancel")}</SecondaryButton>
                            <PrimaryButton type="submit" icon={Check}>{tu("Create staff account")}</PrimaryButton>
                        </div>
                    </form>
                </div>
            )}

            {resetFor && (
                <div className="modal-layer">
                    <div className="modal-scrim" onClick={() => setResetFor(null)} />
                    <form
                        className="modal"
                        onSubmit={(event) => {
                            event.preventDefault();
                            router.post(route('owner.staff.reset', resetFor.id), { password: resetPwd }, {
                                onSuccess: () => { setResetFor(null); setResetPwd(''); },
                            });
                        }}
                    >
                        <div className="modal-head">
                            <div>
                                <span className="eyebrow">{resetFor.email}</span>
                                <h2>{tu("Reset password")}</h2>
                                <p>{tu("Set a new password for")}{' '}{resetFor.name}{tu(". It is stored hashed and can't be revealed later.")}</p>
                            </div>
                            <button type="button" className="icon-btn" aria-label={tu("Close dialog")} onClick={() => setResetFor(null)}><X size={20} /></button>
                        </div>
                        <div className="modal-body">
                            <FormField label={tu("New password (minimum 8 characters)")} required>
                                <PasswordInput
                                    minLength={8}
                                    value={resetPwd}
                                    onChange={(event) => setResetPwd(event.target.value)}
                                    autoComplete="new-password"
                                    placeholder={tu("At least 8 characters")}
                                />
                            </FormField>
                        </div>
                        <div className="modal-footer">
                            <SecondaryButton onClick={() => setResetFor(null)}>{tu("Cancel")}</SecondaryButton>
                            <PrimaryButton type="submit" icon={Check}>{tu("Set password")}</PrimaryButton>
                        </div>
                    </form>
                </div>
            )}
        </OwnerLayout>
    );
}

