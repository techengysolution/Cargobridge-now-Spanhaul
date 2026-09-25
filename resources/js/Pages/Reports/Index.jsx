import { tu } from '@/Hooks/useI18n';
import OperationsLayout from '@/Layouts/OperationsLayout';
import { Head, Link } from '@inertiajs/react';
import { AlertTriangle, ArrowDownToLine, Boxes, Download, TrendingUp, Users, WalletCards } from 'lucide-react';
import { PageHeading } from '@/Components/ProductUI';

/**
 * The shipping company's own books.
 *
 * Four questions an owner asks: how much moved, how much was billed, how much
 * came in, and who still owes — and for how long. Every figure is counted from
 * the records the office already keeps, so nothing here is typed in twice.
 *
 * Money is shown in one currency: adding cedis to dollars would produce a
 * number that is simply wrong, so where an account has used more than one the
 * page says so instead.
 */
export default function Index({ company, months, periodChoices, currency, currenciesExcluded = [], series = [], summary, balances = [], ageing = [] }) {
    const money = value => `${currency} ${Number(value || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
    const moved = series.reduce((carry, month) => ({ packages: carry.packages + month.packages, cartons: carry.cartons + month.cartons, cbm: carry.cbm + month.cbm, weight: carry.weight + month.weight }), { packages: 0, cartons: 0, cbm: 0, weight: 0 });

    // Bars are drawn from the same numbers as the table, so the two can never
    // disagree. The tallest billed month sets the scale.
    const peak = Math.max(1, ...series.map(month => Math.max(month.billed, month.collected)));

    return <OperationsLayout>
        <Head title={tu("Reports")} />
        <PageHeading eyebrow={tu("Your books")} title={tu("Reports")}
            description={tu(":company_name — volume, billing, collections and outstanding balances, counted from the records in this system.", { company_name: company.name })}
            actions={<a className="btn btn-secondary" href={route('reports.export')}><ArrowDownToLine size={17} />{tu("Export importer balances (CSV)")}</a>} />

        <div className="report-period">
            <span>{tu("Period")}:</span>
            {periodChoices.map(choice => (
                <Link key={choice} className={`report-period-choice ${choice === months ? 'active' : ''}`} href={route('reports.index', { months: choice })}>
                    {choice} {tu("months")}
                </Link>
            ))}
        </div>

        {currenciesExcluded.length > 0 && (
            <div className="usage-note amber">
                <strong>{tu("More than one currency on this account.")}</strong>{' '}{tu("These figures cover")}{' '}{currency}{' '}{tu("only. Consolidations in")}{' '}{currenciesExcluded.join(', ')}{' '}{tu("are counted separately and never added to")}{' '}{currency} totals.
            </div>
        )}

        <div className="report-cards">
            <div className="report-card"><span className="report-icon"><WalletCards size={18} /></span><span>{tu("Billed — all time")}</span><strong>{money(summary.billed)}</strong><small>{tu("Confirmed bills raised on importers")}</small></div>
            <div className="report-card"><span className="report-icon"><TrendingUp size={18} /></span><span>{tu("Collected — all time")}</span><strong>{money(summary.collected)}</strong><small>{tu("Received against bills, net of refunds")}</small></div>
            <div className="report-card outstanding"><span className="report-icon"><AlertTriangle size={18} /></span><span>{tu("Outstanding now")}</span><strong>{money(summary.outstanding)}</strong><small>{tu("Still to collect")}</small></div>
            <div className="report-card"><span className="report-icon"><Users size={18} /></span><span>{tu("Importers owing")}</span><strong>{summary.importersOwing}</strong><small>{tu("With an unpaid balance")}</small></div>
        </div>

        <section className="panel">
            <div className="panel-head border-head">
                <div>
                    <h2>{tu("Volume — last")} {months} {tu("months")}</h2>
                    <p>{tu("Cargo read into the warehouse in China. Counted by the day it was received.")}</p>
                </div>
                <span className="report-total">{[`${moved.packages} ${tu("packages")}`, `${moved.cartons} ${tu("cartons")}`, moved.cbm > 0 ? `${moved.cbm.toFixed(3)} CBM` : null, `${moved.weight.toFixed(2)} kg`].filter(Boolean).join(" · ")}</span>
            </div>
            <div className="table-wrap">
                <table className="data-table">
                    <thead><tr><th>{tu("Month")}</th><th className="num">{tu("Packages")}</th><th className="num">{tu("Cartons")}</th><th className="num">CBM</th><th className="num">{tu("Weight (kg)")}</th></tr></thead>
                    <tbody>
                        {series.map(month => <tr key={month.period}>
                            <td><strong>{month.label}</strong></td>
                            <td className="num">{month.packages}</td>
                            <td className="num">{month.cartons}</td>
                            <td className="num">{month.cbm > 0 ? month.cbm.toFixed(3) : '—'}</td>
                            <td className="num">{month.weight.toFixed(2)}</td>
                        </tr>)}
                    </tbody>
                </table>
            </div>
        </section>

        <section className="panel">
            <div className="panel-head border-head">
                <div>
                    <h2>{tu("Billing and collections — last")} {months} {tu("months")}</h2>
                    <p>{tu("Each row is a month of billing: what was billed then, and how much of it has come in since — cash, mobile money, transfer or online checkout. It rises as older bills are paid.")}</p>
                </div>
            </div>
            <div className="table-wrap">
                <table className="data-table">
                    <thead><tr><th>{tu("Month")}</th><th className="num">{tu("Bills")}</th><th className="num">{tu("Billed")}</th><th className="num">{tu("Collected")}</th><th style={{ width: '24%' }}>{tu("Billed vs collected")}</th></tr></thead>
                    <tbody>
                        {series.map(month => <tr key={month.period}>
                            <td><strong>{month.label}</strong></td>
                            <td className="num">{month.bills}</td>
                            <td className="num">{money(month.billed)}</td>
                            <td className="num">{money(month.collected)}</td>
                            <td>
                                <div className="report-bars" aria-hidden="true">
                                    <span className="bar billed" style={{ width: `${Math.round((month.billed / peak) * 100)}%` }} />
                                    <span className="bar collected" style={{ width: `${Math.round((month.collected / peak) * 100)}%` }} />
                                </div>
                            </td>
                        </tr>)}
                    </tbody>
                    <tfoot>
                        <tr>
                            <td>{tu("Total")}</td>
                            <td className="num">{series.reduce((n, m) => n + m.bills, 0)}</td>
                            <td className="num">{money(series.reduce((n, m) => n + m.billed, 0))}</td>
                            <td className="num">{money(series.reduce((n, m) => n + m.collected, 0))}</td>
                            <td><span className="report-legend"><i className="billed" /> {tu("Billed")} <i className="collected" /> {tu("Collected")}</span></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </section>

        <section className="panel">
            <div className="panel-head border-head">
                <div>
                    <h2>{tu("Who owes us, and for how long")}</h2>
                    <p>{tu("Importers with money outstanding, largest debt first. Age is counted from when the bill was issued.")}</p>
                </div>
            </div>
            {balances.length ? <div className="table-wrap">
                <table className="data-table">
                    <thead><tr><th>{tu("Importer")}</th><th>{tu("Shipping mark")}</th><th className="num">{tu("Bills")}</th><th className="num">{tu("Billed")}</th><th className="num">{tu("Paid")}</th><th className="num">{tu("Outstanding")}</th><th className="num">{tu("Oldest unpaid")}</th></tr></thead>
                    <tbody>
                        {balances.map(row => <tr key={row.customer_id}>
                            <td><strong>{row.name}</strong><small className="muted-cell">{row.customer_code}{row.phone ? ` · ${row.phone}` : ''}</small></td>
                            <td>{row.shipping_mark || '—'}</td>
                            <td className="num">{row.bills}</td>
                            <td className="num">{money(row.billed)}</td>
                            <td className="num">{money(row.paid)}</td>
                            <td className="num"><strong>{money(row.outstanding)}</strong></td>
                            <td className="num">{row.oldest_days === null ? '—' : `${row.oldest_days} ${tu("days")}`}</td>
                        </tr>)}
                    </tbody>
                </table>
            </div> : <p className="muted-cell">{tu("Nothing is outstanding. Every confirmed bill has been paid in full.")}</p>}
        </section>

        <section className="panel">
            <div className="panel-head border-head">
                <div>
                    <h2>{tu("Ageing of outstanding money")}</h2>
                    <p>{tu("How long the unpaid money has been waiting. The oldest band is the one that needs a phone call.")}</p>
                </div>
            </div>
            <div className="ageing-grid">
                {ageing.map(bucket => <div key={bucket.bucket} className={`ageing-card ${bucket.bucket === 'Over 90 days' && bucket.amount > 0 ? 'overdue' : ''}`}>
                    <span>{bucket.bucket}</span>
                    <strong>{money(bucket.amount)}</strong>
                    <small>{bucket.bills} {tu("bill(s)")} · {bucket.importers} {tu("importer(s)")}</small>
                </div>)}
            </div>
        </section>

        <p className="report-foot">
            <Download size={14} /> {tu("The CSV export contains every importer with an outstanding balance, for your bookkeeper.")}
        </p>
    </OperationsLayout>;
}
