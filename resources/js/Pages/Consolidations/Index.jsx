import { tu } from '@/Hooks/useI18n';
import OperationsLayout from '@/Layouts/OperationsLayout';
import { Head, Link, router } from '@inertiajs/react';
import { Boxes } from 'lucide-react';
import Pagination from '@/Components/Pagination';
import { humanStatus, MethodBadge, PageHeading, StatusBadge } from '@/Components/ProductUI';

const money = (amount, currency) =>
    amount === null || amount === undefined || amount === ''
        ? '—'
        : `${currency} ${Number(amount).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;

/**
 * One row per consolidated group. The point of the screen: several tracking
 * numbers, one charge, priced by cubic metre.
 */
export default function Index({ consolidations, filters }) {
    return (
        <OperationsLayout>
            <Head title={tu("Consolidations")} />
            <PageHeading
                eyebrow="Shared China–Ghana finance"
                title={tu("Bills & consolidations")}
                description="Group one importer's packages into one bill. China and Ghana teams see the same confirmed charge, paid amount and outstanding balance; authorised Ghana staff and administrators manage reminders."
            />

            <div className="panel list-panel">
                <div className="filter-bar">
                    <select
                        value={filters.status || ''}
                        onChange={(event) => router.get(route('consolidations.index'), { status: event.target.value || undefined }, { preserveState: true })}
                        aria-label={tu("Filter by status")}
                    >
                        <option value="">Draft and confirmed</option>
                        <option value="draft">{tu("Draft")}</option>
                        <option value="confirmed">Confirmed</option>
                    </select>
                    {filters.status && (
                        <button type="button" className="filter-chip" onClick={() => router.get(route('consolidations.index'))}>
                            Clear filter
                        </button>
                    )}
                </div>

                <div className="table-wrap">
                    <table className="data-table">
                        <thead>
                            <tr>
                                <th>Reference</th>
                                <th>{tu("Importer")}</th>
                                <th>{tu("Packages")}</th>
                                <th className="num">Volume (CBM)</th>
                                <th className="num">Rate / CBM</th>
                                <th className="num">{tu("Charge")}</th>
                                <th className="num">Paid</th>
                                <th className="num">Outstanding</th>
                                <th>{tu("Bill status")}</th>
                                <th />
                            </tr>
                        </thead>
                        <tbody>
                            {consolidations.data.map((consolidation) => (
                                <tr key={consolidation.id} onClick={() => router.visit(route('consolidations.show', consolidation.id))}>
                                    <td><strong>{consolidation.reference}</strong></td>
                                    <td>
                                        <div className="primary-cell">
                                            <strong>{consolidation.customer?.name || '—'}</strong>
                                            <span>{consolidation.customer?.customer_code}</span>
                                        </div>
                                    </td>
                                    <td>{consolidation.packages_count}</td>
                                    <td className="num">{Number(consolidation.total_cbm).toFixed(3)}</td>
                                    <td className="num">{consolidation.rate_per_cbm !== null ? money(consolidation.rate_per_cbm, consolidation.currency) : '—'}</td>
                                    <td className="num"><strong>{money(consolidation.charge_amount, consolidation.currency)}</strong></td>
                                    <td className="num">{consolidation.status === 'confirmed' ? money(consolidation.amount_paid, consolidation.currency) : '—'}</td>
                                    <td className="num">{consolidation.status === 'confirmed' ? money(consolidation.outstanding_amount, consolidation.currency) : '—'}</td>
                                    <td><StatusBadge status={consolidation.status === 'confirmed' ? consolidation.bill_status : 'draft'} /></td>
                                    <td>›</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>

                    {!consolidations.data.length && (
                        <div className="empty-state">
                            <Boxes size={30} />
                            <h3>{tu("No consolidations yet")}</h3>
                            <p>On the Packages page, tick several packages of one importer and press “Group as one”.</p>
                        </div>
                    )}
                </div>

                <Pagination paginator={consolidations} />
            </div>
        </OperationsLayout>
    );
}
