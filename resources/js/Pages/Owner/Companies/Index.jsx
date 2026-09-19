import OwnerLayout from '@/Layouts/OwnerLayout';
import { Head, router, useForm } from '@inertiajs/react';
import { Building2, Check, Pencil, Plus, Search, X } from 'lucide-react';
import { useState } from 'react';
import CompanyLogo from '@/Components/CompanyLogo';
import Pagination from '@/Components/Pagination';
import PasswordInput from '@/Components/PasswordInput';
import FormField from '@/Components/FormField';
import { PageHeading, PrimaryButton, SecondaryButton, StatusBadge } from '@/Components/ProductUI';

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
                description={tu("Create, activate and manage every company using Spanhaul.")}
                actions={<PrimaryButton icon={Plus} onClick={() => setOpen(true)}>{tu("Add company")}</PrimaryButton>}
            />

            <div className="panel list-panel">
                <div className="list-tabs simple-tools">
                    <div>
                        <h2>{tu("Company accounts")}</h2>
                        <p>{totals.all} shipping companies · {totals.active} active · {totals.suspended} suspended</p>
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
                        >
                            Clear filters
                        </button>
                    )}
                </form>

                <div className="table-wrap">
                    <table className="data-table owner-companies-table">
                        <thead>
                            <tr>
                                <th>{tu("Company")}</th>
                                <th>{tu("Primary contact")}</th>
                                <th>Plan</th>
                                <th>{tu("Monthly")}</th>
                                <th>{tu("Staff")}</th>
                                <th>{tu("Customers")}</th>
                                <th>{tu("Packages")}</th>
                                <th>{tu("Status")}</th>
                                <th />
                            </tr>
                        </thead>
                        <tbody>
                            {companies.data.map((company) => (
                                <tr key={company.id} onClick={() => router.visit(route('owner.companies.show', company.id))}>
                                    <td>
                                        <div className="owner-table-company">
                                            <CompanyLogo company={company} size={32} />
                                            <span>
                                                <strong>{company.name}</strong>
                                                <small>{company.slug}</small>
                                            </span>
                                        </div>
                                    </td>
                                    <td>
                                        <div className="primary-cell">
                                            <strong>{company.contact_name || 'Not set'}</strong>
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
                                    <td>{company.customers_count}</td>
                                    <td>{company.packages_count}</td>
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
                                            <Pencil size={13} />Edit
                                        </button>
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
                                        minLength={12}
                                        value={form.data.admin_password}
                                        onChange={(event) => form.setData('admin_password', event.target.value)}
                                        autoComplete="new-password"
                                        placeholder={tu("At least 12 characters")}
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

import { tu } from '@/Hooks/useI18n';
