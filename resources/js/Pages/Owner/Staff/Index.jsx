import OwnerLayout from '@/Layouts/OwnerLayout';
import { Head, Link, router } from '@inertiajs/react';
import { Search, Users } from 'lucide-react';
import { useState } from 'react';
import CompanyLogo from '@/Components/CompanyLogo';
import Pagination from '@/Components/Pagination';
import { Avatar, PageHeading, StatusBadge } from '@/Components/ProductUI';

const ROLES = [
    { value: 'company_admin', label: 'Company administrator' },
    { value: 'china_warehouse', label: 'China warehouse' },
    { value: 'ghana_operations', label: 'Ghana operations' },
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
            <Head title="All staff" />
            <PageHeading
                eyebrow="Platform-wide"
                title="All staff"
                description="Every staff account across every shipping company."
            />

            <div className="panel list-panel">
                <div className="list-tabs simple-tools">
                    <div>
                        <h2>Staff accounts</h2>
                        <p>{totals.all} accounts · {totals.active} active · {totals.disabled} disabled</p>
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
                            placeholder="Search name, email or phone"
                            aria-label="Search staff"
                        />
                    </div>

                    <select value={filters.role || ''} onChange={(event) => applyFilter('role', event.target.value)} aria-label="Filter by interface">
                        <option value="">All interfaces</option>
                        {ROLES.map((role) => <option key={role.value} value={role.value}>{role.label}</option>)}
                    </select>

                    <select value={filters.status || ''} onChange={(event) => applyFilter('status', event.target.value)} aria-label="Filter by status">
                        <option value="">All statuses</option>
                        <option value="active">Active</option>
                        <option value="disabled">Disabled</option>
                    </select>

                    {(filters.search || filters.role || filters.status) && (
                        <button
                            type="button"
                            className="filter-chip"
                            onClick={() => { setSearch(''); router.get(route('owner.staff.index')); }}
                        >
                            Clear filters
                        </button>
                    )}
                </form>

                <div className="table-wrap">
                    <table className="data-table">
                        <thead>
                            <tr>
                                <th>Person</th>
                                <th>Company</th>
                                <th>Interface</th>
                                <th>Last signed in</th>
                                <th>Status</th>
                                <th />
                            </tr>
                        </thead>
                        <tbody>
                            {staff.data.map((user, index) => (
                                <tr key={user.id}>
                                    <td>
                                        <div className="owner-table-company">
                                            <Avatar name={user.name} tone={index % 2 ? 'blue' : 'violet'} />
                                            <span>
                                                <strong>{user.name}</strong>
                                                <small>{user.email}</small>
                                            </span>
                                        </div>
                                    </td>
                                    <td>{user.company?.name || '—'}</td>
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
                            <h3>No staff match those filters</h3>
                            <p>Clear the filters to see every account again.</p>
                        </div>
                    )}
                </div>

                <Pagination paginator={staff} />
            </div>
        </OwnerLayout>
    );
}
