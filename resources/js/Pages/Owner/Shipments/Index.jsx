import OwnerLayout from '@/Layouts/OwnerLayout';
import { Head, Link, router } from '@inertiajs/react';
import { PackageSearch, Search } from 'lucide-react';
import { useState } from 'react';
import Pagination from '@/Components/Pagination';
import { humanStatus, MethodBadge, PageHeading, StatusBadge } from '@/Components/ProductUI';
import { tu } from '@/Hooks/useI18n';

/* Same words as ShipmentBatch::STATUSES on the backend — one vocabulary
   across both portals. */
const STATUSES = ['draft', 'open_for_assignment', 'scheduled', 'loading', 'loaded',
    'departed_china', 'in_transit', 'arrived_ghana', 'customs_clearance', 'released', 'closed'];

export default function Index({ batches, filters, totals }) {
    const [search, setSearch] = useState(filters.search || '');

    const applyFilter = (key, value) => {
        router.get(route('owner.shipments.index'), {
            search: search || undefined,
            status: filters.status || undefined,
            method: filters.method || undefined,
            [key]: value || undefined,
        }, { preserveState: true, preserveScroll: true });
    };

    const referenceFor = (batch) => batch.vessel_reference || batch.flight_reference || batch.container_reference || '—';

    return (
        <OwnerLayout>
            <Head title={tu("All shipments")} />
            <PageHeading
                eyebrow={tu("Platform-wide")}
                title={tu("All shipments")}
                description={tu("Every air and sea batch across every shipping company.")}
            />

            <div className="panel list-panel">
                <div className="list-tabs simple-tools">
                    <div>
                        <h2>{tu("Shipment batches")}</h2>
                        <p>
                            {totals.all}{' '}{tu("batches ·")}{' '}{totals.open}{' '}{tu("open ·")}{' '}{totals.packages_in_open}{' '}{tu("packages in transit")}{' '}</p>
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
                            placeholder={tu("Search reference, vessel, flight or container")}
                            aria-label={tu("Search shipments")}
                        />
                    </div>

                    <select value={filters.method || ''} onChange={(event) => applyFilter('method', event.target.value)} aria-label={tu("Filter by method")}>
                        <option value="">{tu("Air and sea")}</option>
                        <option value="air">{tu("Air only")}</option>
                        <option value="sea">{tu("Sea only")}</option>
                    </select>

                    <select value={filters.status || ''} onChange={(event) => applyFilter('status', event.target.value)} aria-label={tu("Filter by status")}>
                        <option value="">{tu("All statuses")}</option>
                        {STATUSES.map((status) => <option key={status} value={status}>{humanStatus(status)}</option>)}
                    </select>

                    {(filters.search || filters.status || filters.method) && (
                        <button
                            type="button"
                            className="filter-chip"
                            onClick={() => { setSearch(''); router.get(route('owner.shipments.index')); }}
                        >{tu("Clear filters")}</button>
                    )}
                </form>

                <div className="table-wrap">
                    <table className="data-table">
                        <thead>
                            <tr>
                                <th>{tu("Reference")}</th>
                                <th>{tu("Company")}</th>
                                <th>{tu("Method")}</th>
                                <th>{tu("Route")}</th>
                                <th>{tu("Packages")}</th>
                                <th>{tu("Loading")}</th>
                                <th>{tu("Status")}</th>
                            </tr>
                        </thead>
                        <tbody>
                            {batches.data.map((batch) => (
                                <tr key={batch.id}>
                                    <td>
                                        <div className="primary-cell">
                                            <strong>{batch.reference}</strong>
                                            <span>{referenceFor(batch)}</span>
                                        </div>
                                    </td>
                                    <td>
                                        {batch.company ? (
                                            <Link className="text-button" href={route('owner.companies.show', batch.company.id)}>
                                                {batch.company.name}
                                            </Link>
                                        ) : '—'}
                                    </td>
                                    <td><MethodBadge method={batch.shipping_method} /></td>
                                    <td>{batch.origin} → {batch.destination}</td>
                                    <td><strong>{batch.packages_count}</strong> <small style={{ display: 'block', color: '#6F767D' }}>{batch.cartons_count || 0} {tu("cartons")}</small></td>
                                    <td>
                                        {batch.estimated_loading_at
                                            ? new Date(batch.estimated_loading_at).toLocaleDateString()
                                            : '—'}
                                    </td>
                                    <td><StatusBadge status={batch.status} /></td>
                                </tr>
                            ))}
                        </tbody>
                    </table>

                    {!batches.data.length && (
                        <div className="empty-state">
                            <PackageSearch size={30} />
                            <h3>{tu("No shipments match those filters")}</h3>
                            <p>{tu("Clear the filters to see every batch again.")}</p>
                        </div>
                    )}
                </div>

                <Pagination paginator={batches} />
            </div>
        </OwnerLayout>
    );
}

