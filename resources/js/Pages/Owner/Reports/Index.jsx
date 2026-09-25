import OwnerLayout from '@/Layouts/OwnerLayout';
import { Head, Link, router } from '@inertiajs/react';
import { BarChart3, Building2, Download, Package, Plane, TrendingUp, Users } from 'lucide-react';
import { useState } from 'react';
import { PageHeading } from '@/Components/ProductUI';
import { tu } from '@/Hooks/useI18n';

const STATUS_LABEL = {
    paid: 'Paid',
    due_soon: 'Due soon',
    overdue: 'Overdue',
    not_billed: 'Not billed',
    cancelled: 'Cancelled',
};

function Metric({ icon: Icon, label, value, note }) {
    return (
        <div className="metric-card owner-metric">
            <div className="metric-icon metric-blue"><Icon size={20} /></div>
            <div className="metric-copy">
                <span>{label}</span>
                <strong>{value}</strong>
                <small>{note}</small>
            </div>
        </div>
    );
}

function Cell({ value }) {
    return <td className={`num report-month-cell ${value === 0 ? 'zero' : ''}`}>{value === 0 ? '—' : value}</td>;
}

export default function Index({ months, periods, totals, volume, revenue, generatedAt }) {
    const [span, setSpan] = useState(months);
    const money = (amount, currency = revenue.currency) =>
        `${currency} ${Number(amount || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;

    const applySpan = (event) => {
        const value = Number(event.target.value);
        setSpan(value);
        router.get(route('owner.reports.index'), { months: value }, { preserveState: true });
    };

    return (
        <OwnerLayout>
            <Head title={tu("Reports")} />
            <PageHeading
                eyebrow={tu("Platform-wide")}
                title={tu("Reports")}
                description={tu("What moved, and what is owed. Volume per company per month, and subscription revenue. Export to Excel for accounting.")}
                actions={
                    <>
                        <a className="btn btn-secondary" href={route('owner.reports.export.volume', { months: span })}><Download size={16} />{' '}{tu("Export volume CSV")}</a>
                        <a className="btn btn-secondary" href={route('owner.reports.export.revenue')}><Download size={16} />{' '}{tu("Export revenue CSV")}</a>
                    </>
                }
            />

            <section className="metric-grid owner-metric-grid">
                <Metric icon={Building2} label={tu("Companies")} value={totals.companies} note={`${totals.active_companies} active`} />
                <Metric icon={Users} label={tu("Importers")} value={totals.importers} note="Across all companies" />
                <Metric icon={Package} label={tu("Packages")} value={totals.packages} note="All time, platform-wide" />
                <Metric icon={Plane} label={tu("Open shipments")} value={totals.open_shipments} note={tu("of :totals_shipments total batches", { totals_shipments: totals.shipments })} />
            </section>

            <section className="panel">
                <div className="panel-head border-head">
                    <div>
                        <h2>{tu("Volume by company")}</h2>
                        <p>{tu("Packages, shipments and new importers, month by month.")}</p>
                    </div>
                    <div style={{ display: 'flex', gap: 8, alignItems: 'center' }}>
                        <select value={span} onChange={applySpan} aria-label={tu("How many months to show")}>
                            {[3, 6, 12].map((option) => (
                                <option key={option} value={option}>Last {option} months</option>
                            ))}
                        </select>
                        <a className="btn btn-tiny btn-secondary" href={route('owner.reports.export.volume', { months: span })}><Download size={13} />CSV</a>
                    </div>
                </div>
                <div className="table-wrap">
                    <table className="data-table report-table">
                        <thead>
                            <tr>
                                <th>{tu("Company")}</th>
                                <th>Plan</th>
                                {periods.map((period) => <th key={period} className="num">{period}</th>)}
                                <th className="num">{tu("Total")}</th>
                                <th className="num">{tu("All time")}</th>
                            </tr>
                        </thead>
                        <tbody>
                            {volume.map((row) => (
                                <tr key={row.id}>
                                    <td>
                                        <Link className="text-button" href={route('owner.companies.show', row.id)}>
                                            {row.name}
                                        </Link>
                                        <br/><small style={{ color: row.status==='active'?'#16714F':'#8E2F28' }}>{row.status}</small>
                                    </td>
                                    <td><span className="plan-badge">{row.plan}</span></td>
                                    {row.packages_by_month.map((value, index) => <Cell key={periods[index]} value={value} />)}
                                    <td className="num"><strong>{row.package_total}</strong></td>
                                    <td className="num">{row.packages_all_time}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                    {!volume.length && (
                        <div className="empty-state">
                            <BarChart3 size={30} />
                            <h3>{tu("No companies yet")}</h3>
                            <p>{tu("Volume appears here once the first shipping company is created.")}</p>
                        </div>
                    )}
                </div>
            </section>

            <section className="panel">
                <div className="panel-head border-head">
                    <div>
                        <h2>{tu("Shipments by company")}</h2>
                        <p>{tu("Batches created in the same period.")}</p>
                    </div>
                </div>
                <div className="table-wrap">
                    <table className="data-table report-table">
                        <thead>
                            <tr>
                                <th>{tu("Company")}</th>
                                {periods.map((period) => <th key={period} className="num">{period}</th>)}
                                <th className="num">{tu("Total")}</th>
                                <th className="num">{tu("New importers")}</th>
                            </tr>
                        </thead>
                        <tbody>
                            {volume.map((row) => (
                                <tr key={`ship-${row.id}`}>
                                    <td>{row.name}</td>
                                    {row.shipments_by_month.map((value, index) => <Cell key={periods[index]} value={value} />)}
                                    <td className="num"><strong>{row.shipment_total}</strong></td>
                                    <td className="num">{row.importer_total}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                    {!volume.length && (
                        <div className="empty-state">
                            <Plane size={30} />
                            <p>{tu("No shipment activity in this period.")}</p>
                        </div>
                    )}
                </div>
            </section>

            <section className="panel">
                <div className="panel-head border-head">
                    <div>
                        <h2>{tu("Revenue and renewals")}</h2>
                        <p>{tu("Ordered so the accounts needing a phone call are at the top.")}</p>
                    </div>
                    <div style={{ display: 'flex', gap: 8, alignItems: 'center' }}>
                        <span className="owner-global-badge"><TrendingUp size={15} />{money(revenue.contracted_monthly)} / month contracted</span>
                        <a className="btn btn-tiny btn-secondary" href={route('owner.reports.export.revenue')}><Download size={13} />CSV</a>
                    </div>
                </div>

                <div className="billing-summary" style={{ padding: '14px 18px' }}>
                    <div className="panel">
                        <span>{tu("Collected this month")}</span>
                        <strong className="money">{money(revenue.collected_this_month)}</strong>
                    </div>
                    <div className="panel">
                        <span>{tu("Collected all time")}</span>
                        <strong className="money">{money(revenue.collected_total)}</strong>
                    </div>
                    <div className="panel">
                        <span>{tu("Accounts overdue")}</span>
                        <strong style={{ color: revenue.overdue_count>0?'#A33A32':'#111' }}>{revenue.overdue_count}</strong>
                    </div>
                    <div className="panel">
                        <span>{tu("Accounts with a subscription")}</span>
                        <strong>{revenue.billed_count} of {totals.companies}</strong>
                    </div>
                </div>

                <div className="table-wrap">
                    <table className="data-table report-table">
                        <thead>
                            <tr>
                                <th>{tu("Company")}</th>
                                <th>Plan</th>
                                <th className="num">{tu("Amount")}</th>
                                <th>{tu("Cycle")}</th>
                                <th>{tu("Renews")}</th>
                                <th>{tu("Billing state")}</th>
                                <th className="num">{tu("Collected this month")}</th>
                                <th className="num">{tu("Collected total")}</th>
                                <th />
                            </tr>
                        </thead>
                        <tbody>
                            {revenue.companies.map((row) => (
                                <tr key={row.company_id} style={row.status==='overdue'?{ background:'#F7E9E7' }:undefined}>
                                    <td><strong>{row.name}</strong></td>
                                    <td><span className="plan-badge">{row.plan}</span></td>
                                    <td className="num">{money(row.amount, row.currency)}</td>
                                    <td>{row.billing_cycle}</td>
                                    <td>{row.renews_on || '—'}</td>
                                    <td><span className={`status-pill ${row.status}`}>{STATUS_LABEL[row.status] || row.status}</span></td>
                                    <td className="num money">{money(row.collected_this_month, row.currency)}</td>
                                    <td className="num money">{money(row.collected_total, row.currency)}</td>
                                    <td>
                                        <Link className="text-button" href={route('owner.billing.show', row.company_id)}>
                                            Billing
                                        </Link>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                    {!revenue.companies.length && (
                        <div className="empty-state">
                            <TrendingUp size={30} />
                            <h3>{tu("No subscriptions set up yet")}</h3>
                            <p>{tu("Open a company and choose Billing to set its plan amount and renewal date.")}</p>
                        </div>
                    )}
                </div>
            </section>

            <p style={{ padding: '0 4px 18px', color: '#93a0b4', fontSize: '10.5px' }}>
                Generated {generatedAt}. Figures are counted live from the database, not cached. Use CSV export for Excel.
            </p>
        </OwnerLayout>
    );
}

