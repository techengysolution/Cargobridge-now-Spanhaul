import OwnerLayout from '@/Layouts/OwnerLayout';
import { Head, Link, router } from '@inertiajs/react';
import { Building2, Package, Search as SearchIcon, User, Users, Zap, CreditCard } from 'lucide-react';
import { useState } from 'react';
import CompanyLogo from '@/Components/CompanyLogo';
import { Avatar, PackageStatusBadge, PageHeading, StatusBadge } from '@/Components/ProductUI';
import { tu } from '@/Hooks/useI18n';

/**
 * Platform-wide search.
 *
 * The usual trigger is a phone call: someone reads out a tracking number and
 * has no idea which shipping company handles it. So results are grouped by
 * type and every row names its company and shows status badges.
 */
export default function Search({ term, results, total }) {
    const [query, setQuery] = useState(term || '');

    const submit = (event) => {
        event.preventDefault();
        const trimmed = query.trim();
        if (trimmed) {
            router.get(route('owner.search'), { q: trimmed });
        }
    };

    const groups = [
        {
            key: 'packages',
            label: tu("Packages"),
            icon: Package,
            rows: results.packages,
            render: (item) => (
                <div className="primary-cell">
                    <strong>{item.courier_tracking_number || item.internal_package_id}</strong>
                    <span>{item.courier_tracking_number ? item.internal_package_id : tu("No tracking number yet")}{item.shipping_mark ? tu("· mark :item_shipping_mark", { item_shipping_mark: item.shipping_mark }) : ''}{item.description ? ` · ${item.description.slice(0,40)}` : ''}</span>
                </div>
            ),
            meta: (item) => item.customer?.name || 'Unidentified',
            badge: (item) => <PackageStatusBadge status={item.current_status} />,
        },
        {
            key: 'companies',
            label: tu("Shipping companies"),
            icon: Building2,
            rows: results.companies,
            render: (item) => (
                <div className="primary-cell">
                    <strong>{item.name}</strong>
                    <span>{item.slug} · {item.paystack_connection_status || tu("paystack not set")} · {item.sms_pilot_remaining!==undefined?tu(":item_sms_pilot_remaining SMS left", { item_sms_pilot_remaining: item.sms_pilot_remaining }):''}</span>
                </div>
            ),
            meta: (item) => `${item.packages_count} packages · ${item.customers_count} importers`,
            badge: (item) => <StatusBadge status={item.status} />,
        },
        {
            key: 'customers',
            label: tu("Importers"),
            icon: Users,
            rows: results.customers,
            render: (item) => (
                <div className="primary-cell">
                    <strong>{item.name}</strong>
                    <span>{item.customer_code}{item.shipping_mark?` · ${item.shipping_mark}`:''}{item.phone ? ` · ${item.phone}` : ''}</span>
                </div>
            ),
            meta: (item) => `${item.packages_count} packages`,
        },
        {
            key: 'staff',
            label: tu("Staff"),
            icon: User,
            rows: results.staff,
            render: (item) => (
                <div className="primary-cell">
                    <strong>{item.name}</strong>
                    <span>{item.email}</span>
                </div>
            ),
            meta: (item) => item.role.replaceAll('_', ' '),
            badge: (item) => <StatusBadge status={item.is_active ? 'active' : 'suspended'} />,
        },
    ];

    return (
        <OwnerLayout>
            <Head title={term ? tu("Search: :value1", { value1: term }) : tu("Search")} />
            <PageHeading
                eyebrow={tu("Platform-wide")}
                title={tu("Search")}
                description={term
                    ? tu(":total :noun for “:term” across every company. Status badges show if company is suspended.", { total: total, noun: total === 1 ? 'result' : 'results', term: term })
                    : tu("Find a package, importer, company or staff member without knowing which company it belongs to.")}
            />

            <div className="panel list-panel">
                <form className="filter-bar" onSubmit={submit}>
                    <div className="table-search">
                        <SearchIcon size={17} />
                        <input
                            value={query}
                            onChange={(event) => setQuery(event.target.value)}
                            placeholder={tu("Tracking number, shipping mark, name, phone or company")}
                            aria-label={tu("Search the platform")}
                        />
                    </div>
                </form>

                {term && total === 0 && (
                    <div className="empty-state">
                        <SearchIcon size={30} />
                        <h3>{tu("Nothing matched “")}{term}”</h3>
                        <p>{tu("Try the courier tracking number, the shipping mark written on the carton, or the importer's phone number. Search now includes description and shipping marks.")}</p>
                    </div>
                )}

                {!term && (
                    <div className="empty-state">
                        <SearchIcon size={30} />
                        <h3>{tu("What would you like to find?")}</h3>
                        <p>{tu("Tracking numbers, shipping marks, importer names and phone numbers, company names and staff email addresses all work.")}</p>
                    </div>
                )}

                {groups.map((group) => {
                    if (!group.rows?.length) {
                        return null;
                    }
                    const Icon = group.icon;
                    return (
                        <div className="search-result-group" key={group.key}>
                            <h3><Icon size={12} /> {group.label} ({group.rows.length})</h3>
                            {group.rows.map((item) => (
                                <div className="search-result-row" key={`${group.key}-${item.id}`}>
                                    {group.key === 'companies'
                                        ? <CompanyLogo company={item} size={30} />
                                        : <Avatar name={item.name || item.internal_package_id} tone={item.id % 2 ? 'blue' : 'green'} />}
                                    <span>{group.render(item)}</span>
                                    <small>{group.meta(item)}</small>
                                    <small style={{ display: 'flex', flexDirection: 'column', gap: 2 }}>
                                        <span>{item.company?.name || ''}</span>
                                        {item.company?.status && <StatusBadge status={item.company.status} />}
                                    </small>
                                    {group.badge ? group.badge(item) : null}
                                    {group.key === 'companies' && (
                                        <Link className="text-button" href={route('owner.companies.show', item.id)}>{tu("Open")}</Link>
                                    )}
                                    {group.key === 'staff' && item.company_id && (
                                        <Link className="text-button" href={route('owner.companies.show', item.company_id)}>{tu("Manage")}</Link>
                                    )}
                                    {group.key === 'customers' && item.company_id && (
                                        <Link className="text-button" href={route('owner.companies.show', item.company_id)}>{tu("Company")}</Link>
                                    )}
                                    {group.key === 'packages' && item.company_id && (
                                        <Link className="text-button" href={route('owner.companies.show', item.company_id)}>{tu("Company")}</Link>
                                    )}
                                </div>
                            ))}
                        </div>
                    );
                })}
            </div>
        </OwnerLayout>
    );
}

