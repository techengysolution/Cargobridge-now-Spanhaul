import OwnerLayout from '@/Layouts/OwnerLayout';
import { Head, Link, router } from '@inertiajs/react';
import { PackageSearch, Search } from 'lucide-react';
import { useState } from 'react';
import Pagination from '@/Components/Pagination';
import { humanStatus, MethodBadge, PageHeading, StatusBadge } from '@/Components/ProductUI';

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
            <Head title="All shipments" />
            <PageHeading
                eyebrow="Platform-wide"
                title="All shipments"
                description="Every air and sea batch across every shipping company."
            />

            <div className="panel list-panel">
                <div className="list-tabs simple-tools">
                    <div>
                        <h2>Shipment batches</h2>
                        <p>
                            {totals.all} batches · {totals.open} open · {totals.packages_in_open} packages
                            in transit
                        </p>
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
                            placeholder="Search reference, vessel, flight or container"
                            aria-label="Search shipments"
                        />
                    </div>

                    <select value={filters.method || ''} onChange={(event) => applyFilter('method', event.target.value)} aria-label="Filter by method">
                        <option value="">Air and sea</option>
                        <option value="air">Air only</option>
                        <option value="sea">Sea only</option>
                    </select>

                    <select value={filters.status || ''} onChange={(event) => applyFilter('status', event.target.value)} aria-label="Filter by status">
                        <option value="">All statuses</option>
                        {STATUSES.map((status) => <option key={status} value={status}>{humanStatus(status)}</option>)}
                    </select>

                    {(filters.search || filters.status || filters.method) && (
                        <button
                            type="button"
                            className="filter-chip"
                            onClick={() => { setSearch(''); router.get(route('owner.shipments.index')); }}
                        >
                            Clear filters
                        </button>
                    )}
                </form>

                <div className="table-wrap">
                    <table className="data-table">
                        <thead>
                            <tr>
                                <th>Reference</th>
                                <th>Company</th>
                                <th>Method</th>
                                <th>Route</th>
                                <th>Packages</th>
                                <th>Loading</th>
                                <th>Status</th>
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
                                    <td>{batch.packages_count}</td>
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
                            <h3>No shipments match those filters</h3>
                            <p>Clear the filters to see every batch again.</p>
                        </div>
                    )}
                </div>

                <Pagination paginator={batches} />
            </div>
        </OwnerLayout>
    );
}
