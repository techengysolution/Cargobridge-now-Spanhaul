import OwnerLayout from '@/Layouts/OwnerLayout';
import { Head, Link, router } from '@inertiajs/react';
import { Search, Users } from 'lucide-react';
import { useState } from 'react';
import Pagination from '@/Components/Pagination';
import { Avatar, PageHeading, StatusBadge } from '@/Components/ProductUI';
import { tu } from '@/Hooks/useI18n';

const ROLES = [
    { value: 'company_admin', label: tu("Company administrator") },
    { value: 'china_warehouse', label: tu("China warehouse") },
    { value: 'ghana_operations', label: tu("Ghana operations") },
];

export default function Index({ staff, filters, totals }) {
    const [search, setSearch] = useState(filters.search || '');

    const applyFilter = (key, value) => {
        router.get(route('owner.staff.index'), {
            search: search || undefined,
            role: filters.role || undefined,
            status: filters.status || undefined,
            [key]: value || undefined,
        }, { preserveState: true, preserveScroll: true });
    };

    const roleLabel = (role) => ROLES.find((item) => item.value === role)?.label || role.replaceAll('_', ' ');

    return (
        <OwnerLayout>
            <Head title={tu("All staff")} />
            <PageHeading
                eyebrow={tu("Platform-wide")}
                title={tu("All staff")}
                description={tu("Every staff account across every shipping company. Company status shown so you don't help disabled companies.")}
            />

            <div className="panel list-panel">
                <div className="list-tabs simple-tools">
                    <div>
                        <h2>{tu("Staff accounts")}</h2>
                        <p>{totals.all}{' '}{tu("accounts ·")}{' '}{totals.active}{' '}{tu("active ·")}{' '}{totals.disabled}{' '}{tu("disabled ·")}{' '}{Object.entries(totals.by_role||{}).map(([r,c])=>`${r}: ${c}`).join(' · ')}</p>
                    </div>
                </div>

                <form
                    className="filter-bar"
                    onSubmit={(event) => { event.preventDefault(); applyFilter('search', search); }}
                >
                    <div className="table-search">
                        <Search size={17} />
                        <input
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                            placeholder={tu("Search name, email or phone")}
                            aria-label={tu("Search staff")}
                        />
                    </div>

                    <select value={filters.role || ''} onChange={(event) => applyFilter('role', event.target.value)} aria-label={tu("Filter by interface")}>
                        <option value="">{tu("All interfaces")}</option>
                        {ROLES.map((role) => <option key={role.value} value={role.value}>{role.label}</option>)}
                    </select>

                    <select value={filters.status || ''} onChange={(event) => applyFilter('status', event.target.value)} aria-label={tu("Filter by status")}>
                        <option value="">{tu("All statuses")}</option>
                        <option value="active">{tu("Active")}</option>
                        <option value="disabled">{tu("Disabled")}</option>
                    </select>

                    {(filters.search || filters.role || filters.status) && (
                        <button
                            type="button"
                            className="filter-chip"
                            onClick={() => { setSearch(''); router.get(route('owner.staff.index')); }}
                        >{tu("Clear filters")}</button>
                    )}
                </form>

                <div className="table-wrap">
                    <table className="data-table">
                        <thead>
                            <tr>
                                <th>{tu("Person")}</th>
                                <th>{tu("Company")}</th>
                                <th>{tu("Interface")}</th>
                                <th>{tu("Last signed in")}</th>
                                <th>{tu("Status")}</th>
                                <th />
                            </tr>
                        </thead>
                        <tbody>
                            {staff.data.map((user, index) => (
                                <tr key={user.id} style={user.company?.status==='suspended'?{ opacity: 0.6 }:undefined}>
                                    <td>
                                        <div className="owner-table-company">
                                            <Avatar name={user.name} tone={index % 2 ? 'blue' : 'violet'} />
                                            <span>
                                                <strong>{user.name}</strong>
                                                <small>{user.email}{user.phone?` · ${user.phone}`:''}</small>
                                            </span>
                                        </div>
                                    </td>
                                    <td>
                                        <div style={{ display: 'flex', flexDirection: 'column', gap: 2 }}>
                                            <strong>{user.company?.name || '—'}</strong>
                                            {user.company && <span style={{ display: 'flex', gap: 4 }}><StatusBadge status={user.company.status} /><small style={{ fontSize: 13 }}>{user.company.slug}</small></span>}
                                        </div>
                                    </td>
                                    <td><span className="role-badge">{roleLabel(user.role)}</span></td>
                                    <td>{user.last_login_at ? new Date(user.last_login_at).toLocaleString() : 'Never'}</td>
                                    <td><StatusBadge status={user.is_active ? 'active' : 'suspended'} /></td>
                                    <td>
                                        {user.company && (
                                            <Link className="text-button" href={route('owner.companies.show', user.company.id)}>
                                                Manage
                                            </Link>
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>

                    {!staff.data.length && (
                        <div className="empty-state">
                            <Users size={30} />
                            <h3>{tu("No staff match those filters")}</h3>
                            <p>{tu("Clear the filters to see every account again.")}</p>
                        </div>
                    )}
                </div>

                <Pagination paginator={staff} />
            </div>
        </OwnerLayout>
    );
}

