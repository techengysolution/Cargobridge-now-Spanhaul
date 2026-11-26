import CustomerLayout from '@/Layouts/CustomerLayout';
import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, CalendarDays, Download, FileSpreadsheet, FileText, IdCard, Plane, Printer, Receipt, Ship, WalletCards } from 'lucide-react';
import { tu } from '@/Hooks/useI18n';
import { useState } from 'react';

/**
 * The importer's own paperwork, in one place (owner's item D, 26 September
 * 2026: *"Statement and receipts as downloads, with a date range, so an
 * importer can keep their own records without asking your office"*).
 *
 * Three things live here, all of them the importer's own:
 *
 *   · the statement — every bill and payment in the period they choose, on
 *     screen and as a print view or a CSV file. A period statement opens with
 *     the balance brought forward, so the arithmetic still closes;
 *   · the receipts — the payments made in the same period, each keeping the
 *     reference its own receipt carries, printable as one sheet or one file;
 *   · the supplier card — their shipping mark and the China address, ready to
 *     send to whoever ships their goods (owner's item H).
 *
 * Mobile first: the period is two date fields on one row, the presets are
 * buttons rather than a dropdown, and every download is a full-width row.
 */
const money = (amount, currency) => `${currency} ${Number(amount || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
const day = value => (value ? new Date(value).toLocaleDateString() : '—');
const iso = date => date.toISOString().slice(0, 10);

export default function Documents({ companies = [], selected = null, statement = null, receipts = [], shipments = [], filters = {} }) {
    const active = companies.find(company => String(company.customer_id) === String(selected)) || companies[0] || null;
    const [from, setFrom] = useState(filters.from || '');
    const [to, setTo] = useState(filters.to || '');

    const look = next => router.get(route('customer.documents.index'), {
        customer_id: active?.customer_id,
        from: next.from === undefined ? from : next.from,
        to: next.to === undefined ? to : next.to,
    }, { preserveState: true, preserveScroll: true, replace: true });

    const preset = months => {
        const end = new Date();
        const start = new Date();
        start.setMonth(start.getMonth() - months);
        setFrom(iso(start));
        setTo(iso(end));
        look({ from: iso(start), to: iso(end) });
    };

    const params = { customer_id: active?.customer_id, from: from || undefined, to: to || undefined };
    const rows = statement?.rows || [];
    const totals = Object.entries(statement?.totals || {});
    const opening = Object.entries(statement?.period?.opening || {});
    const ranged = Boolean(statement?.period);

    return (
        <CustomerLayout>
            <Head title={tu("Documents & receipts")} />

            <div className="customer-page-head">
                <div>
                    <Link className="customer-back" href={route('customer.dashboard')} aria-label={tu("Back to my shipments")}><ArrowLeft size={15} /><span className="customer-back-text">{tu("Back to my shipments")}</span></Link>
                    <h1>{tu("Documents & receipts")}</h1>
                    <p>{tu("Your account with each shipping company, and every piece of paper that goes with it. Choose a period, then print it or download it — you do not need to ask the office.")}</p>
                </div>
            </div>

            {companies.length > 1 && (
                <div className="customer-filter-row" role="group" aria-label={tu("Which shipping company")}>
                    {companies.map(company => (
                        <button
                            key={company.customer_id}
                            type="button"
                            className={active?.customer_id === company.customer_id ? 'active' : ''}
                            onClick={() => router.get(route('customer.documents.index'), { customer_id: company.customer_id, from: from || undefined, to: to || undefined }, { preserveScroll: true })}
                        >
                            {company.name}{company.customer_code ? ` · ${company.customer_code}` : ''}
                        </button>
                    ))}
                </div>
            )}

            {/* ── the period ───────────────────────────────────────────── */}
            <section className="customer-statement-card">
                <div className="customer-section-head">
                    <div>
                        <h2><CalendarDays size={16} style={{ display: 'inline', marginRight: 6 }} />{tu("Choose a period")}</h2>
                        <p>{tu("Leave both fields empty for the whole history. Anything that moved before the period appears as the balance brought forward, so the statement still adds up.")}</p>
                    </div>
                </div>
                <div className="customer-filter-row customer-period-row">
                    <label>
                        {tu("From")}
                        <input type="date" value={from} onChange={event => setFrom(event.target.value)} />
                    </label>
                    <label>
                        {tu("To")}
                        <input type="date" value={to} onChange={event => setTo(event.target.value)} />
                    </label>
                    <button type="button" onClick={() => look({})}>{tu("Show this period")}</button>
                </div>
                <div className="customer-period-presets">
                    <button type="button" onClick={() => preset(1)}>{tu("Last month")}</button>
                    <button type="button" onClick={() => preset(3)}>{tu("Last 3 months")}</button>
                    <button type="button" onClick={() => preset(12)}>{tu("Last 12 months")}</button>
                    <button type="button" onClick={() => { setFrom(''); setTo(''); look({ from: '', to: '' }); }}>{tu("Everything")}</button>
                </div>
            </section>

            {/* ── downloads ────────────────────────────────────────────── */}
            <section className="customer-statement-card">
                <div className="customer-section-head">
                    <div>
                        <h2><Download size={16} style={{ display: 'inline', marginRight: 6 }} />{tu("Print or download")}</h2>
                        <p>{tu("A printable page opens in a new tab — use your browser's print button to save it as a PDF.")}</p>
                    </div>
                </div>
                <div className="customer-download-list">
                    <a className="customer-doc-link customer-download" href={route('customer.documents.statement', params)} target="_blank" rel="noreferrer noopener">
                        <FileText size={16} /><span>{tu("Account statement (print)")}<small>{tu("Every bill and payment in this period, with the running balance.")}</small></span>
                    </a>
                    <a className="customer-doc-link customer-download" href={route('customer.documents.statement.csv', params)}>
                        <FileSpreadsheet size={16} /><span>{tu("Account statement (spreadsheet)")}<small>{tu("The same lines as a CSV file your accountant can open.")}</small></span>
                    </a>
                    <a className="customer-doc-link customer-download" href={route('customer.documents.receipts', params)} target="_blank" rel="noreferrer noopener">
                        <Receipt size={16} /><span>{tu("Payment receipts (print)")}<small>{tu("Every payment in this period on one sheet, in date order.")}</small></span>
                    </a>
                    <a className="customer-doc-link customer-download" href={route('customer.documents.receipts.csv', params)}>
                        <FileSpreadsheet size={16} /><span>{tu("Payment receipts (spreadsheet)")}<small>{tu("The same payments as a CSV file.")}</small></span>
                    </a>
                    {active?.has_separate_sea_warehouse ? (
                        <>
                            <a className="customer-doc-link customer-download" href={route('customer.documents.supplier-card', { customer_id: active?.customer_id, method: 'air' })} target="_blank" rel="noreferrer noopener">
                                <Plane size={16} /><span>{tu("Air warehouse card for supplier")}<small>{tu("Dedicated China Air warehouse address, receiver phone and your shipping mark.")}</small></span>
                            </a>
                            <a className="customer-doc-link customer-download" href={route('customer.documents.supplier-card', { customer_id: active?.customer_id, method: 'sea' })} target="_blank" rel="noreferrer noopener">
                                <Ship size={16} /><span>{tu("Sea warehouse card for supplier")}<small>{tu("Dedicated China Sea warehouse address, receiver phone and your shipping mark.")}</small></span>
                            </a>
                            <a className="customer-doc-link customer-download" href={route('customer.documents.supplier-card', { customer_id: active?.customer_id })} target="_blank" rel="noreferrer noopener">
                                <IdCard size={16} /><span>{tu("Combined Air & Sea supplier card")}<small>{tu("Both China warehouse addresses and your shipping mark on one sheet.")}</small></span>
                            </a>
                        </>
                    ) : (
                        <a className="customer-doc-link customer-download" href={route('customer.documents.supplier-card', { customer_id: active?.customer_id })} target="_blank" rel="noreferrer noopener">
                            <IdCard size={16} /><span>{tu("Card for your supplier")}<small>{tu("Your shipping mark, the China address and the phone number, on one page.")}</small></span>
                        </a>
                    )}
                </div>
            </section>

            {/* ── the shipment papers ──────────────────────────────────────
                 The proof of delivery, the delivery note and the waybill are
                 printed by the office every time a shipment is released. They
                 were never linked from here, so an importer had to ask for a
                 copy. One card per shipment, the three papers as rows a thumb
                 can hit, the print view and the PDF side by side. */}
            {shipments.length > 0 && (
                <section className="customer-statement-card">
                    <div className="customer-section-head">
                        <div>
                            <h2><Printer size={16} style={{ display: 'inline', marginRight: 6 }} />{tu("Shipment papers")}</h2>
                            <p>{tu("Proof of delivery, delivery note and waybill for each shipment released to you. Print view opens in a new tab; the PDF is the file to keep.")}</p>
                        </div>
                    </div>
                    <div className="customer-shipment-docs">
                        {shipments.map(shipment => (
                            <article key={shipment.id} className="customer-shipment-doc-card">
                                <div className="customer-shipment-doc-head">
                                    <strong>{shipment.reference}</strong>
                                    {shipment.confirmed_at && <small>{tu("Shipment closed")} {day(shipment.confirmed_at)}</small>}
                                </div>
                                <div className="customer-download-list">
                                    <a className="customer-doc-link customer-download" href={shipment.pod_url} target="_blank" rel="noreferrer noopener">
                                        <FileText size={16} /><span>{tu("Proof of delivery")}<small>{tu("Who collected the goods, and when.")}</small></span>
                                    </a>
                                    <a className="customer-doc-link customer-download" href={shipment.pod_pdf_url}>
                                        <Download size={16} /><span>{tu("Proof of delivery (PDF)")}<small>{tu("The same page as a file.")}</small></span>
                                    </a>
                                    <a className="customer-doc-link customer-download" href={shipment.delivery_note_url} target="_blank" rel="noreferrer noopener">
                                        <FileText size={16} /><span>{tu("Delivery note")}<small>{tu("What was handed over, package by package.")}</small></span>
                                    </a>
                                    <a className="customer-doc-link customer-download" href={shipment.delivery_note_pdf_url}>
                                        <Download size={16} /><span>{tu("Delivery note (PDF)")}<small>{tu("The same page as a file.")}</small></span>
                                    </a>
                                    <a className="customer-doc-link customer-download" href={shipment.waybill_url} target="_blank" rel="noreferrer noopener">
                                        <FileText size={16} /><span>{tu("Waybill")}<small>{tu("The carrier's paper for this shipment.")}</small></span>
                                    </a>
                                    <a className="customer-doc-link customer-download" href={shipment.waybill_pdf_url}>
                                        <Download size={16} /><span>{tu("Waybill (PDF)")}<small>{tu("The same page as a file.")}</small></span>
                                    </a>
                                </div>
                            </article>
                        ))}
                    </div>
                </section>
            )}

            {/* ── the statement on screen ──────────────────────────────── */}
            <section className="customer-statement-card">
                <div className="customer-section-head">
                    <div>
                        <h2><WalletCards size={16} style={{ display: 'inline', marginRight: 6 }} />{tu("Statement")}</h2>
                        <p>
                            {ranged && statement?.period
                                ? `${day(statement.period.from)} — ${day(statement.period.to)}`
                                : tu("The whole history on this account.")}
                            {active?.name ? ` · ${active.name}` : ''}
                        </p>
                    </div>
                </div>
                {rows.length === 0 && opening.length === 0 ? (
                    <div className="customer-empty"><FileText size={30} /><h3>{tu("Nothing in this period")}</h3><p>{tu("Try a wider period, or leave the dates empty to see everything.")}</p></div>
                ) : (
                    <>
                    <div className="table-wrap">
                        <table className="customer-statement-table data-table">
                            <thead>
                                <tr>
                                    <th>{tu("Date")}</th><th>{tu("What it was")}</th><th>{tu("Charged")}</th><th>{tu("Paid")}</th><th>{tu("Balance")}</th>
                                </tr>
                            </thead>
                            <tbody>
                                {opening.map(([currency, amount]) => (
                                    <tr key={`opening-${currency}`}>
                                        <td>—</td>
                                        <td>{tu("Balance brought forward")}</td>
                                        <td className="num" />
                                        <td className="num" />
                                        <td className="num">{money(amount, currency)}</td>
                                    </tr>
                                ))}
                                {rows.map((row, index) => (
                                    <tr key={`${row.reference}-${index}`}>
                                        <td>{day(row.at)}</td>
                                        <td>{row.description}{row.note ? <small className="cell-note">{row.note}</small> : null}</td>
                                        <td className="num">{row.debit !== null ? money(row.debit, row.currency) : ''}</td>
                                        <td className="num">{row.credit !== null ? money(row.credit, row.currency) : ''}</td>
                                        <td className="num">{money(row.balance, row.currency)}</td>
                                    </tr>
                                ))}
                            </tbody>
                            <tfoot>
                                {totals.map(([currency, figures]) => (
                                    <tr key={currency}>
                                        <td colSpan={2}>
                                            {tu("Billed")} {money(figures.billed, currency)} · {tu("paid")} {money(figures.paid, currency)}
                                        </td>
                                        <td colSpan={3} className="num">
                                            {figures.closing !== undefined
                                                ? `${tu("Closing balance")} ${money(figures.closing, currency)}`
                                                : `${tu("Outstanding")} ${money(figures.outstanding, currency)}`}
                                        </td>
                                    </tr>
                                ))}
                            </tfoot>
                        </table>
                    </div>
                    {/* Phone: the same lines as a compact ledger, because five
                        columns of money do not belong on a 390px screen. The
                        table stays for tablets and print (owner rule: mobile
                        display comes first). */}
                    <ul className="mobile-card-list customer-statement-cards">
                        {opening.map(([currency, amount]) => (
                            <li key={`opening-${currency}`}>
                                <div className="ledger-line">
                                    <strong>{tu("Balance brought forward")}</strong>
                                    <span className="num">{money(amount, currency)}</span>
                                </div>
                                <small>{tu("Everything before this period")}</small>
                            </li>
                        ))}
                        {rows.map((row, index) => (
                            <li key={`card-${row.reference}-${index}`}>
                                <div className="ledger-line">
                                    <strong>{row.description}</strong>
                                    <span className="num">{money(row.balance, row.currency)}</span>
                                </div>
                                <small>
                                    {day(row.at)}
                                    {row.debit !== null ? ` · ${tu("Charged")} ${money(row.debit, row.currency)}` : ''}
                                    {row.credit !== null ? ` · ${tu("Paid")} ${money(row.credit, row.currency)}` : ''}
                                </small>
                                {row.note ? <small className="cell-note">{row.note}</small> : null}
                            </li>
                        ))}
                        {totals.map(([currency, figures]) => (
                            <li key={`total-${currency}`} className="ledger-total">
                                <div className="ledger-line">
                                    <strong>{figures.closing !== undefined ? tu("Closing balance") : tu("Outstanding")}</strong>
                                    <span className="num">{money(figures.closing !== undefined ? figures.closing : figures.outstanding, currency)}</span>
                                </div>
                                <small>{tu("Billed")} {money(figures.billed, currency)} · {tu("paid")} {money(figures.paid, currency)}</small>
                            </li>
                        ))}
                    </ul>
                    </>
                )}
            </section>

            {/* ── the receipts in the same period ──────────────────────── */}
            <section className="customer-statement-card">
                <div className="customer-section-head">
                    <div>
                        <h2><Receipt size={16} style={{ display: 'inline', marginRight: 6 }} />{tu("Payments in this period")}</h2>
                        <p>{tu("Each payment keeps the reference its own receipt carries, so a line here and a receipt there are the same document.")}</p>
                    </div>
                </div>
                {receipts.length === 0 ? (
                    <div className="customer-empty"><Receipt size={30} /><h3>{tu("No payments in this period")}</h3><p>{tu("Payments appear here once they have settled.")}</p></div>
                ) : (
                    <div className="customer-payment-list">
                        {receipts.map(payment => (
                            <div key={payment.id}>
                                <span>
                                    <strong>{money(payment.amount, payment.currency)}</strong>
                                    {payment.bill ? ` · ${payment.bill}` : ` · ${tu("Payment on account")}`}
                                    {payment.refunded > 0 ? ` · ${tu("refunded")} ${money(payment.refunded, payment.currency)}` : ''}
                                </span>
                                <small>{day(payment.paid_at)} · {payment.reference}</small>
                                <a className="customer-doc-link" href={payment.receipt_url} target="_blank" rel="noreferrer noopener"><Printer size={14} /> {tu("Receipt")}</a>
                            </div>
                        ))}
                    </div>
                )}
            </section>
        </CustomerLayout>
    );
}
