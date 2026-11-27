import OwnerLayout from '@/Layouts/OwnerLayout';
import { Head, router, useForm } from '@inertiajs/react';
import { Building2, Check, Pencil, Plus, Search, X, Zap, CreditCard, AlertTriangle } from 'lucide-react';
import { useState } from 'react';
import CompanyLogo from '@/Components/CompanyLogo';
import Pagination from '@/Components/Pagination';
import PasswordInput from '@/Components/PasswordInput';
import FormField from '@/Components/FormField';
import { PageHeading, PrimaryButton, SecondaryButton, StatusBadge } from '@/Components/ProductUI';
import { tu } from '@/Hooks/useI18n';

const PLANS = ['pilot', 'starter', 'growth', 'enterprise'];
export default function Index({ companies, filters, totals }) {
    const [open, setOpen] = useState(false);
    const [search, setSearch] = useState(filters.search || '');
    const form = useForm({
        name: '', contact_name: '', contact_email: '', contact_phone: '',
        plan: 'pilot', staff_limit: 10, admin_name: '', admin_email: '', admin_password: '',
    });

    const submit = (event) => {
        event.preventDefault();
        form.post(route('owner.companies.store'), {
            onSuccess: () => { setOpen(false); form.reset(); },
        });
    };

    const applyFilter = (key, value) => {
        router.get(route('owner.companies.index'), {
            ...filters,
            search: search,
            [key]: value || undefined,
        }, { preserveState: true, preserveScroll: true });
    };

    const submitSearch = (event) => {
        event.preventDefault();
        applyFilter('search', search);
    };

    return (
        <OwnerLayout>
            <Head title={tu("Shipping companies")} />
            <PageHeading
                eyebrow={tu("Tenant management")}
                title={tu("Shipping companies")}
                description={tu("Create, activate and manage every company using Spanhaul. SMS cap and online payment status visible at a glance.")}
                actions={<PrimaryButton icon={Plus} onClick={() => setOpen(true)}>{tu("Add company")}</PrimaryButton>}
            />

            <div className="panel list-panel">
                <div className="list-tabs simple-tools">
                    <div>
                        <h2>{tu("Company accounts")}</h2>
                        <p>{totals.all}{' '}{tu("shipping companies ·")}{' '}{totals.active}{' '}{tu("active ·")}{' '}{totals.suspended}{' '}{tu("suspended")}</p>
                    </div>
                </div>

                <form className="filter-bar" onSubmit={submitSearch}>
                    <div className="table-search">
                        <Search size={17} />
                        <input
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                            placeholder={tu("Search name, contact or email")}
                            aria-label={tu("Search companies")}
                        />
                    </div>

                    <select value={filters.plan || ''} onChange={(event) => applyFilter('plan', event.target.value)} aria-label={tu("Filter by plan")}>
                        <option value="">{tu("All plans")}</option>
                        {PLANS.map((plan) => <option key={plan} value={plan}>{plan[0].toUpperCase()}{plan.slice(1)}</option>)}
                    </select>

                    <select value={filters.status || ''} onChange={(event) => applyFilter('status', event.target.value)} aria-label={tu("Filter by status")}>
                        <option value="">{tu("All statuses")}</option>
                        <option value="active">{tu("Active")}</option>
                        <option value="suspended">{tu("Suspended")}</option>
                    </select>

                    {(filters.plan || filters.status || filters.search) && (
                        <button
                            type="button"
                            className="filter-chip"
                            onClick={() => { setSearch(''); router.get(route('owner.companies.index')); }}
                        >{tu("Clear filters")}</button>
                    )}
                </form>

                <div className="table-wrap">
                    <table className="data-table owner-companies-table">
                        <thead>
                            <tr>
                                <th>{tu("Company")}</th>
                                <th>{tu("Primary contact")}</th>
                                <th>{tu("Plan")}</th>
                                <th>{tu("Monthly")}</th>
                                <th>{tu("Staff")}</th>
                                <th>SMS</th>
                                <th>{tu("Online payment")}</th>
                                <th>{tu("Status")}</th>
                                <th />
                            </tr>
                        </thead>
                        <tbody>
                            {companies.data.map((company) => (
                                <tr key={company.id} onClick={() => router.visit(route('owner.companies.show', company.id))} style={{ cursor: 'pointer' }}>
                                    <td>
                                        <div className="owner-table-company">
                                            <CompanyLogo company={company} size={32} />
                                            <span>
                                                <strong>{company.name}</strong>
                                                <small>{company.slug} · {company.customers_count}{' '}{tu("importers ·")}{' '}{company.packages_count} pkgs</small>
                                            </span>
                                        </div>
                                    </td>
                                    <td>
                                        <div className="primary-cell">
                                            <strong>{company.contact_name || tu("Not set")}</strong>
                                            <span>{company.contact_email || company.support_email}</span>
                                        </div>
                                    </td>
                                    <td><span className="plan-badge">{company.plan}</span></td>
                                    <td className="money">
                                        {company.subscription
                                            ? `${company.subscription.currency} ${Number(company.subscription.amount).toLocaleString()}`
                                            : '—'}
                                    </td>
                                    <td>{company.users_count} / {company.staff_limit}</td>
                                    <td>
                                        <span title={tu("Used :company_sms_pilot_used/:company_sms_pilot_free_limit, :company_sms_pilot_remaining left", { company_sms_pilot_used: company.sms_pilot_used, company_sms_pilot_free_limit: company.sms_pilot_free_limit, company_sms_pilot_remaining: company.sms_pilot_remaining })} style={{ display: 'inline-flex', alignItems: 'center', gap: 4, fontSize: 15, padding: '2px 6px', borderRadius: 4, background: company.sms_pilot_app_only ? '#F1D9D6' : company.sms_pilot_remaining <= 10 ? '#F8F0DD' : '#E6F1EB', color: company.sms_pilot_app_only ? '#8E2F28' : company.sms_pilot_remaining <= 10 ? '#8A6116' : '#16714F' }}>
                                            <Zap size={12} />{company.sms_pilot_remaining} left {company.sms_pilot_app_only && <AlertTriangle size={12} />}
                                        </span>
                                    </td>
                                    <td>
                                        <span style={{ fontSize: 14.5, padding: '2px 6px', borderRadius: 4, background: company.paystack_connection_status === 'connected' ? '#E6F1EB' : '#F0ECE3', color: company.paystack_connection_status === 'connected' ? '#16714F' : '#6F767D' }}>
                                            <CreditCard size={11} style={{ display: 'inline', marginRight: 3 }} />{company.paystack_connection_status || tu("not set")}{company.paystack_mode ? ` · ${company.paystack_mode}` : ''}
                                        </span>
                                    </td>
                                    <td><StatusBadge status={company.status} /></td>
                                    <td>
                                        <button
                                            className="preview-account"
                                            title={tu("Edit company details")}
                                            onClick={(event) => {
                                                event.stopPropagation();
                                                router.visit(route('owner.companies.edit', company.id));
                                            }}
                                        >
                                            <Pencil size={13} />{tu("Edit")} </button>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>

                    {!companies.data.length && (
                        <div className="empty-state">
                            <Building2 size={30} />
                            <h3>{tu("No companies match those filters")}</h3>
                            <p>{tu("Clear the filters, or add the first shipping company.")}</p>
                        </div>
                    )}
                </div>

                <div className="mobile-card-list" style={{ padding: '10px 12px' }}>
                    {companies.data.map((company) => (
                        <div key={company.id} className="mobile-card" onClick={() => router.visit(route('owner.companies.show', company.id))} style={{ cursor: 'pointer' }}>
                            <div className="mobile-card-top">
                                <div style={{ display: 'flex', alignItems: 'center', gap: 10, minWidth: 0, flex: 1 }}>
                                    <CompanyLogo company={company} size={32} />
                                    <div style={{ minWidth: 0 }}>
                                        <strong style={{ display: 'block', fontSize: 15, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{company.name}</strong>
                                        <small style={{ color: '#6F767D', fontSize: 12.5 }}>{company.slug} · <span className="plan-badge">{company.plan}</span></small>
                                    </div>
                                </div>
                                <StatusBadge status={company.status} />
                            </div>
                            <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 8, fontSize: 13, color: '#515A63' }}>
                                <span>{company.customers_count}{' '}{tu("importers ·")}{' '}{company.packages_count} pkgs · {company.users_count}/{company.staff_limit}{' '}{tu("staff")}</span>
                                <button
                                    type="button"
                                    className="preview-account"
                                    onClick={(event) => {
                                        event.stopPropagation();
                                        router.visit(route('owner.companies.edit', company.id));
                                    }}
                                ><Pencil size={13} />{tu("Edit")}</button>
                            </div>
                        </div>
                    ))}
                </div>

                <Pagination paginator={companies} />
            </div>

            {open && (
                <div className="modal-layer">
                    <div className="modal-scrim" onClick={() => setOpen(false)} />
                    <form className="modal owner-company-modal" onSubmit={submit}>
                        <div className="modal-head">
                            <div>
                                <span className="eyebrow">{tu("New tenant account")}</span>
                                <h2>{tu("Add shipping company")}</h2>
                                <p>{tu("Create the company and its first administrator.")}</p>
                            </div>
                            <button type="button" className="icon-btn" aria-label={tu("Close dialog")} onClick={() => setOpen(false)}><X size={20} /></button>
                        </div>
                        <div className="modal-body">
                            <div className="form-section-mini"><Building2 size={18} /><strong>{tu("Company information")}</strong></div>
                            <div className="form-grid">
                                <FormField label={tu("Company name")} required error={form.errors.name} className="span-2">
                                    <input value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} />
                                </FormField>
                                <FormField label={tu("Contact name")} required>
                                    <input value={form.data.contact_name} onChange={(event) => form.setData('contact_name', event.target.value)} />
                                </FormField>
                                <FormField label={tu("Contact phone")} required>
                                    <input value={form.data.contact_phone} onChange={(event) => form.setData('contact_phone', event.target.value)} placeholder="+233..." />
                                </FormField>
                                <FormField label={tu("Contact email")} required error={form.errors.contact_email} className="span-2">
                                    <input type="email" value={form.data.contact_email} onChange={(event) => form.setData('contact_email', event.target.value)} />
                                </FormField>
                                <FormField label={tu("Plan")}>
                                    <select value={form.data.plan} onChange={(event) => form.setData('plan', event.target.value)}>
                                        {PLANS.map((plan) => <option key={plan} value={plan}>{plan[0].toUpperCase()}{plan.slice(1)}</option>)}
                                    </select>
                                </FormField>
                                <FormField label={tu("Staff limit")}>
                                    <input type="number" min="1" value={form.data.staff_limit} onChange={(event) => form.setData('staff_limit', event.target.value)} />
                                </FormField>
                            </div>
                            <div className="form-section-mini second"><strong>{tu("First company administrator")}</strong></div>
                            <div className="form-grid">
                                <FormField label={tu("Administrator name")} required>
                                    <input value={form.data.admin_name} onChange={(event) => form.setData('admin_name', event.target.value)} />
                                </FormField>
                                <FormField label={tu("Administrator email")} required error={form.errors.admin_email}>
                                    <input type="email" value={form.data.admin_email} onChange={(event) => form.setData('admin_email', event.target.value)} />
                                </FormField>
                                <FormField label={tu("Temporary password")} required error={form.errors.admin_password} className="span-2">
                                    <PasswordInput
                                        minLength={8}
                                        value={form.data.admin_password}
                                        onChange={(event) => form.setData('admin_password', event.target.value)}
                                        autoComplete="new-password"
                                        placeholder={tu("At least 8 characters")}
                                    />
                                </FormField>
                            </div>
                        </div>
                        <div className="modal-footer">
                            <SecondaryButton onClick={() => setOpen(false)}>{tu("Cancel")}</SecondaryButton>
                            <PrimaryButton type="submit" icon={Check}>{tu("Create company")}</PrimaryButton>
                        </div>
                    </form>
                </div>
            )}
        </OwnerLayout>
    );
}

