import OwnerLayout from '@/Layouts/OwnerLayout';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, Ban, Check, Plus, RotateCcw, X, Zap, MessageSquare, AlertTriangle } from 'lucide-react';
import { useState } from 'react';
import Pagination from '@/Components/Pagination';
import FormField from '@/Components/FormField';
import { PageHeading, PrimaryButton, SecondaryButton, StatusBadge } from '@/Components/ProductUI';
import { tu } from '@/Hooks/useI18n';

const PLANS = ['pilot', 'starter', 'growth', 'enterprise'];
const CYCLES = [['monthly', 'Monthly'], ['quarterly', 'Quarterly'], ['annual', 'Annual']];
const METHODS = [
    ['mobile_money', 'Mobile money'],
    ['bank_transfer', 'Bank transfer'],
    ['cash', 'Cash'],
    ['card', 'Card'],
    ['other', 'Other'],
];

const STATUS_LABEL = {
    paid: 'Paid',
    due_soon: 'Due soon',
    overdue: 'Overdue',
    not_billed: 'Not billed yet',
    cancelled: 'Cancelled',
};

/**
 * Subscription and payment records for one shipping company.
 *
 * Spanhaul collects the money itself — mobile money or bank transfer — and
 * whoever receives it records it here. Payments are voided rather than deleted
 * so the ledger always explains itself.
 */
const emptyUsage = {
    pricing: { units: {}, rebates: {}, topup_bonus: 0.1 },
    current: { currency: 'GHS', shipments: 0, sms_count: 0, whatsapp_count: 0, shipment_rate: 0, sms_amount: 0, whatsapp_amount: 0, total: 0 },
    creditBalance: 0, statements: [], topups: [],
};

export default function Billing({ company, smsPilot = {}, subscription, billingStatus, payments, summary, usage = emptyUsage, platform = null }) {
    const [showPayment, setShowPayment] = useState(false);
    const [showTopup, setShowTopup] = useState(false);
    const ghs = v => `${usage?.current?.currency || 'GHS'} ${Number(v || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
    const prevMonth = (() => { const d = new Date(); d.setDate(1); d.setMonth(d.getMonth() - 1); return d.toISOString().slice(0, 7); })();
    const [closeMonth, setCloseMonth] = useState(prevMonth);
    const money = (amount, currency = subscription?.currency || 'USD') =>
        `${currency} ${Number(amount || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;

    const planForm = useForm({
        plan: subscription?.plan || company.plan || 'starter',
        amount: subscription?.amount ?? '',
        currency: 'USD',
        billing_cycle: subscription?.billing_cycle || 'monthly',
        billing_start: subscription?.billing_start?.slice(0, 10) || '',
        renews_on: subscription?.renews_on?.slice(0, 10) || '',
        is_active: subscription ? subscription.is_active : true,
        notes: subscription?.notes || '',
        sync_plan: true,
    });

    const paymentForm = useForm({
        amount: '',
        currency: 'USD',
        paid_on: new Date().toISOString().slice(0, 10),
        method: 'mobile_money',
        reference: '',
        period_start: '',
        period_end: '',
        notes: '',
    });

    const closeForm = useForm({ period_start: `${prevMonth}-01` });
    const submitClose = () => closeForm.post(route('owner.billing.close', company.id), {
        data: { period_start: `${closeMonth}-01` },
    });
    const topupForm = useForm({ amount: '', reference: '', is_annual: false });

    return (
        <OwnerLayout>
            <Head title={tu("Billing — :company_name", { company_name: company.name })} />
            <PageHeading
                eyebrow={tu("Subscription")}
                title={tu("Billing — :company_name", { company_name: company.name })}
                description={tu("What this company pays, when it renews, and what has actually been collected.")}
                actions={
                    <>
                        <Link className="btn btn-secondary" href={route('owner.companies.show', company.id)}>
                            <ArrowLeft size={17} />{tu("Back to company")}{' '}</Link>
                        <PrimaryButton icon={Plus} onClick={() => setShowPayment(true)}>{tu("Record payment")}</PrimaryButton>
                    </>
                }
            />

            <div className="billing-summary">
                <div className="panel">
                    <span>{tu("Billing state")}</span>
                    <strong><span className={`status-pill ${billingStatus}`}>{STATUS_LABEL[billingStatus] || billingStatus}</span></strong>
                </div>
                <div className="panel">
                    <span>{tu("Collected this month")}</span>
                    <strong className="money">{money(summary.collected_this_month)}</strong>
                </div>
                <div className="panel">
                    <span>{tu("Collected all time")}</span>
                    <strong className="money">{money(summary.collected_total)}</strong>
                </div>
                <div className="panel">
                    <span>{tu("Payments recorded")}</span>
                    <strong>{summary.payment_count}{summary.voided_count ? tu(" (+:value1 voided)", { value1: summary.voided_count }) : ''}</strong>
                </div>
            </div>

            {/* SMS Pilot Cap Widget - NEW */}
            <section className="panel" style={{ padding: 16, marginBottom: 16, borderLeft: smsPilot.app_only ? '4px solid #A33A32' : smsPilot.remaining <= 20 ? '4px solid #C08A22' : '4px solid #1E8A63' }}>
                <div style={{ display: 'flex', gap: 16, alignItems: 'center', flexWrap: 'wrap' }}>
                    <div style={{ display: 'flex', alignItems: 'center', gap: 8 }}><Zap size={18} /><strong>{tu("SMS Pilot Cap")}</strong> {smsPilot.upgraded ? <span className="status-pill paid">{tu("Upgraded")}</span> : <span className="status-pill due_soon">{tu("Pilot")}</span>}</div>
                    <div style={{ display: 'flex', gap: 16, fontSize: 16 }}>
                        <span>{tu("Free:")} {smsPilot.free_limit} SMS</span>
                        <span>{tu("Used:")} {smsPilot.used} / {smsPilot.free_limit}</span>
                        <span style={{ fontWeight: 600, color: smsPilot.remaining <= 10 ? '#A33A32' : '#111' }}>{tu("Remaining:")} {smsPilot.remaining}</span>
                        <span>{tu("Window ends:")}{' '}{smsPilot.window_ends}</span>
                    </div>
                    {smsPilot.app_only && <span style={{ background: '#F1D9D6', color: '#8E2F28', padding: '4px 8px', borderRadius: 6, fontSize: 15, display: 'flex', alignItems: 'center', gap: 4 }}><AlertTriangle size={14} />{' '}{tu("App-only mode — SMS cap exceeded")}</span>}
                    <div style={{ marginLeft: 'auto', fontSize: 14.5, color: '#6F767D' }}>{tu("Metered via UsageBillingService · same numbers importer sees")}</div>
                </div>
                <div style={{ marginTop: 8, height: 6, background: '#E4DDD1', borderRadius: 3, overflow: 'hidden' }}>
                    <div style={{ width: `${Math.min(100, Math.round((smsPilot.used / Math.max(1, smsPilot.free_limit)) * 100))}%`, height: '100%', background: smsPilot.app_only ? '#A33A32' : smsPilot.remaining <= 20 ? '#C08A22' : '#1E8A63' }} />
                </div>
            </section>

            <section className="panel">
                <div className="panel-head border-head">
                    <div><h2>{tu("Usage-based billing")}</h2><p>{tu("Live metering at the published unit prices — the company sees the same figures in its own portal.")}</p></div>
                    <div className="simple-tools"><button className="btn btn-secondary btn-tiny" type="button" onClick={() => setShowTopup(true)}><Plus size={14} />{tu("Record top-up")}</button></div>
                </div>
                <div className="usage-stat-grid">
                    <div className="usage-stat"><strong>{usage.current.shipments}</strong><p>{tu("Billable shipments")}</p><small>{ghs(usage.current.shipments_amount)} at {ghs(usage.current.shipment_rate)}{tu("/unit ·")} {usage.current.packages_count}{' '}{tu("pkg +")}{' '}{usage.current.consolidations_count} {tu("consol.")}</small></div>
                    <div className="usage-stat"><strong>{usage.current.sms_count}</strong><p>{tu("SMS this month")}</p><small>{ghs(usage.current.sms_amount)}</small></div>
                    <div className="usage-stat"><strong>{usage.current.whatsapp_count}</strong><p>{tu("WhatsApp this month")}</p><small>{ghs(usage.current.whatsapp_amount)}</small></div>
                    <div className="usage-stat total"><strong>{ghs(usage.current.total)}</strong><p>{tu("Running total")}</p><small>{tu("Credit balance:")}{' '}{ghs(usage.creditBalance)}</small></div>
                    {platform && (
                        <div className="usage-stat"><strong>{ghs(platform.average_per_package)}</strong><p>{tu("Per package, this month")}</p><small>{tu("unit")} {ghs(platform.rate.rate)}{platform.rate.rebate_percent > 0 ? ` · −${platform.rate.rebate_percent}%` : ''} {tu("+ messages")}</small></div>
                    )}
                </div>
                <div className="usage-owner-actions">
                    <label>{tu("Issue statement for ")}<input type="month" value={closeMonth} onChange={event => setCloseMonth(event.target.value)} /></label>
                    <button className="btn btn-primary btn-tiny" type="button" onClick={submitClose}>{tu("Issue statement")}</button>
                </div>
                <div className="table-wrap">
                    <table className="data-table">
                        <thead><tr><th>{tu("Period")}</th><th>{tu("Shipments")}</th><th>SMS</th><th>{tu("WhatsApp")}</th><th>{tu("Total")}</th><th>{tu("Credits")}</th><th>{tu("Status")}</th></tr></thead>
                        <tbody>{(usage.statements || []).map(s => <tr key={s.id}><td><strong>{new Date(s.period_start).toLocaleString(undefined, { month: 'short', year: 'numeric' })}</strong></td><td>{s.shipments}</td><td>{s.sms_count}</td><td>{s.whatsapp_count}</td><td>{ghs(s.total)}</td><td>{ghs(s.credits_applied)}</td><td><StatusBadge status={s.status} /></td></tr>)}</tbody>
                    </table>
                    {!usage.statements?.length && <div className="empty-state"><p>{tu("No statements issued yet.")}</p></div>}
                </div>
            </section>

            <div className="owner-detail-grid">
                <section className="panel">
                    <div className="panel-head border-head">
                        <div>
                            <h2>{tu("Subscription")}</h2>
                            <p>{tu("Set the amount and the renewal date. Billing state is worked out from these.")}</p>
                        </div>
                        <StatusBadge status={company.status} />
                    </div>
                    <form className="form-body" onSubmit={(event) => { event.preventDefault(); planForm.post(route('owner.billing.subscription', company.id)); }}>
                        <div className="form-grid">
                            <FormField label={tu("Plan")} error={planForm.errors.plan}>
                                <select value={planForm.data.plan} onChange={(event) => planForm.setData('plan', event.target.value)}>
                                    {PLANS.map((plan) => <option key={plan} value={plan}>{plan[0].toUpperCase()}{plan.slice(1)}</option>)}
                                </select>
                            </FormField>
                            <FormField label={tu("Amount")} required error={planForm.errors.amount}>
                                <input type="number" step="0.01" min="0" value={planForm.data.amount} onChange={(event) => planForm.setData('amount', event.target.value)} />
                            </FormField>
                            <FormField label={tu("Currency")}>
                                <input value="USD — US dollar" disabled />
                            </FormField>
                            <FormField label={tu("Billing cycle")} error={planForm.errors.billing_cycle}>
                                <select value={planForm.data.billing_cycle} onChange={(event) => planForm.setData('billing_cycle', event.target.value)}>
                                    {CYCLES.map(([value, label]) => <option key={value} value={value}>{label}</option>)}
                                </select>
                            </FormField>
                            <FormField label={tu("Billing starts")} error={planForm.errors.billing_start}>
                                <input type="date" value={planForm.data.billing_start} onChange={(event) => planForm.setData('billing_start', event.target.value)} />
                            </FormField>
                            <FormField label={tu("Renews on")} error={planForm.errors.renews_on}>
                                <input type="date" value={planForm.data.renews_on} onChange={(event) => planForm.setData('renews_on', event.target.value)} />
                            </FormField>
                            <FormField label={tu("Notes")} className="span-2" error={planForm.errors.notes}>
                                <textarea rows="2" value={planForm.data.notes} onChange={(event) => planForm.setData('notes', event.target.value)} />
                            </FormField>
                        </div>

                        <label className="checkbox-line">
                            <input
                                type="checkbox"
                                checked={planForm.data.sync_plan}
                                onChange={(event) => planForm.setData('sync_plan', event.target.checked)}
                            />
                            <span>{tu("Also change the company's plan label to match")}</span>
                        </label>

                        <label className="checkbox-line">
                            <input
                                type="checkbox"
                                checked={planForm.data.is_active}
                                onChange={(event) => planForm.setData('is_active', event.target.checked)}
                            />
                            <span>{tu("Subscription is active")}</span>
                        </label>

                        <div className="modal-footer">
                            <PrimaryButton type="submit" icon={Check} disabled={planForm.processing}>{tu("Save subscription")}</PrimaryButton>
                        </div>
                    </form>
                </section>

                <section className="panel">
                    <div className="panel-head border-head">
                        <div>
                            <h2>{tu("Payments")}</h2>
                            <p>{tu("Record what the company actually paid. Void a mistake rather than deleting it.")}</p>
                        </div>
                    </div>
                    <div className="table-wrap">
                        <table className="data-table">
                            <thead>
                                <tr>
                                    <th>{tu("Date")}</th>
                                    <th className="num">{tu("Amount")}</th>
                                    <th>{tu("Method")}</th>
                                    <th>{tu("Reference")}</th>
                                    <th>{tu("Covers")}</th>
                                    <th>{tu("Recorded by")}</th>
                                    <th />
                                </tr>
                            </thead>
                            <tbody>
                                {payments.data.map((payment) => (
                                    <tr key={payment.id} style={payment.is_void ? { opacity: 0.5 } : undefined}>
                                        <td>{payment.paid_on?.slice(0, 10)}</td>
                                        <td className="num money">
                                            {money(payment.amount, payment.currency)}
                                            {payment.is_void ? tu("· voided") : ''}
                                        </td>
                                        <td>{METHODS.find(([value]) => value === payment.method)?.[1] || payment.method}</td>
                                        <td>{payment.reference || '—'}</td>
                                        <td>
                                            {payment.period_start
                                                ? `${payment.period_start.slice(0, 10)} → ${payment.period_end?.slice(0, 10) || '—'}`
                                                : '—'}
                                        </td>
                                        <td>{payment.recorder?.name || '—'}</td>
                                        <td>
                                            <button
                                                type="button"
                                                className="preview-account"
                                                onClick={() => {
                                                    if (payment.is_void || window.confirm(tu("Void payment :value1? It will stop counting toward collected revenue.", { value1: payment.reference || `#${payment.id}` }))) {
                                                        router.post(route('owner.billing.payments.toggle', payment.id));
                                                    }
                                                }}
                                            >
                                                {payment.is_void ? <RotateCcw size={13} /> : <Ban size={13} />}
                                                {payment.is_void ? tu("Restore") : tu("Void")}
                                            </button>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                        {!payments.data.length && (
                            <div className="empty-state">
                                <Plus size={28} />
                                <h3>{tu("No payments recorded")}</h3>
                                <p>{tu("Record the first payment when this company pays.")}</p>
                            </div>
                        )}
                    </div>
                    <Pagination paginator={payments} />
                </section>
            </div>

            {showTopup && (
                <div className="modal-layer">
                    <div className="modal-scrim" onClick={() => setShowTopup(false)} />
                    <form className="modal" onSubmit={event => {
                        event.preventDefault();
                        topupForm.post(route('owner.billing.topups.store', company.id), {
                            onSuccess: () => { setShowTopup(false); topupForm.reset(); },
                        });
                    }}>
                        <div className="modal-head">
                            <div>
                                <span className="eyebrow">{company.name}</span>
                                <h2>{tu("Record credit top-up")}</h2>
                                <p>{tu("The +")}{Math.round((usage.pricing?.topup_bonus || 0.1) * 100)}{tu("% Prepay Bonus applies only to a full-year prepay.")}</p>
                            </div>
                            <button type="button" className="icon-btn" aria-label={tu("Close dialog")} onClick={() => setShowTopup(false)}><X size={20} /></button>
                        </div>
                        <div className="modal-body">
                            <div className="form-grid">
                                <FormField label={tu("Amount (:usage_current_currency)", { usage_current_currency: usage.current.currency })} required error={topupForm.errors.amount}>
                                    <input type="number" min="1" step="0.01" value={topupForm.data.amount} onChange={event => topupForm.setData('amount', event.target.value)} />
                                </FormField>
                                <FormField label={tu("Reference")} error={topupForm.errors.reference}>
                                    <input value={topupForm.data.reference} onChange={event => topupForm.setData('reference', event.target.value)} placeholder={tu("MoMo / bank ref")} />
                                </FormField>
                                <FormField label={null} className="span-2">
                                    <label className="cb-check" style={{ display: 'flex', alignItems: 'center', gap: 8, fontSize: 13, color: '#526075', cursor: 'pointer' }}>
                                        <input type="checkbox" checked={topupForm.data.is_annual} onChange={event => topupForm.setData('is_annual', event.target.checked)} />{tu("Annual prepay — add the +")}{Math.round((usage.pricing?.topup_bonus || 0.1) * 100)}{tu("% bonus (pay a full year up front)")}{' '}</label>
                                </FormField>
                            </div>
                        </div>
                        <div className="modal-footer">
                            <SecondaryButton onClick={() => setShowTopup(false)}>{tu("Cancel")}</SecondaryButton>
                            <PrimaryButton type="submit">{tu("Record top-up")}</PrimaryButton>
                        </div>
                    </form>
                </div>
            )}

            {showPayment && (
                <div className="modal-layer">
                    <div className="modal-scrim" onClick={() => setShowPayment(false)} />
                    <form
                        className="modal"
                        onSubmit={(event) => {
                            event.preventDefault();
                            paymentForm.post(route('owner.billing.payments.store', company.id), {
                                onSuccess: () => { setShowPayment(false); paymentForm.reset('amount', 'reference', 'notes'); },
                            });
                        }}
                    >
                        <div className="modal-head">
                            <div>
                                <span className="eyebrow">{company.name}</span>
                                <h2>{tu("Record a payment")}</h2>
                                <p>{tu("For money already received by mobile money, bank transfer or cash.")}</p>
                            </div>
                            <button type="button" className="icon-btn" aria-label={tu("Close dialog")} onClick={() => setShowPayment(false)}><X size={20} /></button>
                        </div>
                        <div className="modal-body">
                            <div className="form-grid">
                                <FormField label={tu("Amount")} required error={paymentForm.errors.amount}>
                                    <input type="number" step="0.01" min="0.01" value={paymentForm.data.amount} onChange={(event) => paymentForm.setData('amount', event.target.value)} />
                                </FormField>
                                <FormField label={tu("Currency")}>
                                    <input value="USD — US dollar" disabled />
                                </FormField>
                                <FormField label={tu("Date paid")} required error={paymentForm.errors.paid_on}>
                                    <input type="date" max={new Date().toISOString().slice(0, 10)} value={paymentForm.data.paid_on} onChange={(event) => paymentForm.setData('paid_on', event.target.value)} />
                                </FormField>
                                <FormField label={tu("Method")} error={paymentForm.errors.method}>
                                    <select value={paymentForm.data.method} onChange={(event) => paymentForm.setData('method', event.target.value)}>
                                        {METHODS.map(([value, label]) => <option key={value} value={value}>{label}</option>)}
                                    </select>
                                </FormField>
                                <FormField label={tu("Reference")} error={paymentForm.errors.reference}>
                                    <input value={paymentForm.data.reference} onChange={(event) => paymentForm.setData('reference', event.target.value)} placeholder={tu("Mobile money or bank reference")} />
                                </FormField>
                                <FormField label={tu("Notes")} error={paymentForm.errors.notes}>
                                    <input value={paymentForm.data.notes} onChange={(event) => paymentForm.setData('notes', event.target.value)} />
                                </FormField>
                                <FormField label={tu("Covers from")} error={paymentForm.errors.period_start}>
                                    <input type="date" value={paymentForm.data.period_start} onChange={(event) => paymentForm.setData('period_start', event.target.value)} />
                                </FormField>
                                <FormField label={tu("Covers until")} error={paymentForm.errors.period_end}>
                                    <input type="date" value={paymentForm.data.period_end} onChange={(event) => paymentForm.setData('period_end', event.target.value)} />
                                </FormField>
                            </div>
                        </div>
                        <div className="modal-footer">
                            <SecondaryButton onClick={() => setShowPayment(false)}>{tu("Cancel")}</SecondaryButton>
                            <PrimaryButton type="submit" icon={Check} disabled={paymentForm.processing}>{tu("Record payment")}</PrimaryButton>
                        </div>
                    </form>
                </div>
            )}
        </OwnerLayout>
    );
}

