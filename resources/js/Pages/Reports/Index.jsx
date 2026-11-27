import { tu } from '@/Hooks/useI18n';
import OperationsLayout from '@/Layouts/OperationsLayout';
import { Head, Link } from '@inertiajs/react';
import { AlertTriangle, ArrowDownToLine, Info, TrendingUp, Users, WalletCards } from 'lucide-react';
import { PageHeading } from '@/Components/ProductUI';

/**
 * The shipping company's own books.
 *
 * Four questions an owner asks: how much moved, how much was billed, how much
 * came in, and who still owes, and for how long. Every figure is counted from
 * the records the office already keeps, so nothing here is typed in twice.
 *
 * Money is shown in one currency: adding cedis to dollars would produce a
 * number that is simply wrong, so where an account has used more than one the
 * page says so instead.
 *
 * Bento layout: the outstanding amount is the hero, the rest are short tiles and
 * lists, and the explanations live in (i) tooltips rather than paragraphs.
 */
export default function Index({ company, months, periodChoices, currency, currenciesExcluded = [], series = [], summary, balances = [], ageing = [] }) {
    const money = value => `${currency} ${Number(value || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
    const moved = series.reduce((carry, month) => ({ packages: carry.packages + month.packages, cartons: carry.cartons + month.cartons, cbm: carry.cbm + month.cbm, weight: carry.weight + month.weight }), { packages: 0, cartons: 0, cbm: 0, weight: 0 });

    // Bars are drawn from the same numbers as the list, so the two can never
    // disagree. The tallest billed month sets the scale.
    const peak = Math.max(1, ...series.map(month => Math.max(month.billed, month.collected)));
    // The volume card shows the three most recent months, newest last.
    const recent = series.slice(-3);

    const explainer = tu(":company_name — volume, billing, collections and outstanding balances, counted from the records in this system. Age is counted from when each bill was issued. CSV export contains every importer with an outstanding balance, for your bookkeeper.", { company_name: company.name });

    return <OperationsLayout>
        <Head title={tu("Reports")} />
        <PageHeading eyebrow={tu("Your books")} title={tu("Reports")}
            actions={
                <span className="rp-head-actions">
                    <span className="bill-info" title={explainer} aria-label={explainer} tabIndex={0}><Info size={16} /></span>
                    <a className="rp-icon-btn" href={route('reports.export')} aria-label={tu("Export importer balances (CSV)")} title={tu("Export importer balances (CSV)")}><ArrowDownToLine size={18} /></a>
                </span>
            } />

        <div className="rp-periods" role="group" aria-label={tu("Period")}>
            {periodChoices.map(choice => (
                <Link key={choice} className={choice === months ? 'on' : ''} aria-current={choice === months ? 'page' : undefined} href={route('reports.index', { months: choice })}>
                    {choice} {tu("months")}
                </Link>
            ))}
        </div>

        {currenciesExcluded.length > 0 && (
            <div className="usage-note amber">
                <strong>{tu("More than one currency on this account.")}</strong>{' '}{tu("These figures cover")}{' '}{currency}{' '}{tu("only. Consolidations in")}{' '}{currenciesExcluded.join(', ')}{' '}{tu("are counted separately and never added to")}{' '}{currency} {tu("totals.")}
            </div>
        )}

        {/* Hero: what is owed now. */}
        <section className="rp-hero">
            <span className="rp-hero-icon"><AlertTriangle size={20} /></span>
            <div>
                <span className="rp-eyebrow">{tu("Outstanding now")}</span>
                <strong className="rp-hero-amount">{money(summary.outstanding)}</strong>
                <small>{tu("Still to collect")}</small>
            </div>
        </section>

        <div className="rp-stats">
            <div className="rp-tile"><span className="rp-eyebrow"><WalletCards size={14} /> {tu("Billed — all time")}</span><strong>{money(summary.billed)}</strong></div>
            <div className="rp-tile"><span className="rp-eyebrow"><TrendingUp size={14} /> {tu("Collected — all time")}</span><strong>{money(summary.collected)}</strong></div>
            <div className="rp-tile wide"><span className="rp-eyebrow"><Users size={14} /> {tu("Importers owing")}</span><strong>{summary.importersOwing}</strong></div>
        </div>

        {/* Volume: the three most recent months, as a short list. */}
        <section className="rp-block">
            <div className="rp-block-head">
                <h2>{tu("Volume")}</h2>
                <span className="rp-muted">{[`${moved.packages} ${moved.packages === 1 ? tu("package") : tu("packages")}`, `${moved.cartons} ${moved.cartons === 1 ? tu("carton") : tu("cartons")}`].join(' · ')}</span>
            </div>
            {recent.map(month => (
                <div key={month.period} className="rp-row">
                    <strong>{month.label}</strong>
                    <span>{month.packages} {month.packages === 1 ? tu("package") : tu("packages")}</span>
                    <span>{month.cartons} {month.cartons === 1 ? tu("carton") : tu("cartons")}</span>
                </div>
            ))}
        </section>

        {/* Billing and collections: each month as a row with two bars. */}
        <section className="rp-block">
            <div className="rp-block-head"><h2>{tu("Billed vs collected")}</h2><span className="rp-legend"><i className="billed" /> {tu("Billed")} <i className="collected" /> {tu("Collected")}</span></div>
            {series.map(month => (
                <div key={month.period} className="rp-bill-row">
                    <div className="rp-bill-top">
                        <strong>{month.label}</strong>
                        <span>{money(month.billed)} · {money(month.collected)}</span>
                    </div>
                    <div className="report-bars" aria-hidden="true">
                        <span className="bar billed" style={{ width: `${Math.round((month.billed / peak) * 100)}%` }} />
                        <span className="bar collected" style={{ width: `${Math.round((month.collected / peak) * 100)}%` }} />
                    </div>
                </div>
            ))}
        </section>

        {/* Who owes us: one card per importer, largest debt first. */}
        <section className="rp-block">
            <div className="rp-block-head"><h2>{tu("Who owes us")}</h2></div>
            {balances.length ? balances.map(row => (
                <article key={row.customer_id} className="rp-owe">
                    <div className="rp-owe-top">
                        <strong>{row.name}</strong>
                        <span className="rp-owe-amount">{money(row.outstanding)}</span>
                    </div>
                    <small className="rp-muted">{row.shipping_mark || row.customer_code}{row.oldest_days !== null ? ` · ${row.oldest_days} ${tu("days")}` : ''}</small>
                    {row.phone && <a className="rp-call" href={`tel:${row.phone}`}>{tu("Call")} · {row.phone}</a>}
                </article>
            )) : <p className="rp-muted">{tu("Nothing is outstanding. Every confirmed bill has been paid in full.")}</p>}
        </section>

        {/* Ageing: short tiles, the oldest band flagged. */}
        <section className="rp-block">
            <div className="rp-block-head"><h2>{tu("Ageing")}</h2></div>
            <div className="rp-ageing">
                {ageing.map(bucket => <div key={bucket.bucket} className={`rp-age ${bucket.bucket === 'Over 90 days' && bucket.amount > 0 ? 'overdue' : ''}`}>
                    <span>{bucket.bucket}</span>
                    <strong>{money(bucket.amount)}</strong>
                    <small>{bucket.bills} {tu("bill(s)")} · {bucket.importers} {tu("importer(s)")}</small>
                </div>)}
            </div>
        </section>
    </OperationsLayout>;
}
