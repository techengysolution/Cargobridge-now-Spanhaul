import OperationsLayout from '@/Layouts/OperationsLayout';
import { Head } from '@inertiajs/react';
import { MessageCircle, Package, Smartphone, WalletCards } from 'lucide-react';
import { PageHeading, StatusBadge } from '@/Components/ProductUI';

/**
 * The shipping company's own view of platform usage and billing. Read-only:
 * the live counts, the running estimate at the published unit prices, issued
 * statements and prepaid credit. Issuing and top-ups happen in the control portal.
 */
export default function Index({ company, usage }) {
    const { pricing, current, creditBalance, statements, topups } = usage;
    const money = v => `${current.currency} ${Number(v || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
    const tiers = Object.entries(pricing.rebates || {}).sort((a, b) => Number(a[0]) - Number(b[0]));
    const nextTier = tiers.find(([threshold]) => Number(threshold) > current.shipments);

    return <OperationsLayout>
        <Head title="Usage & billing" />
        <PageHeading eyebrow="Platform billing" title="Usage & billing"
            description={`Live platform usage for ${company.name} — the same counts and unit prices Techengy bills on. Nothing here is estimated by hand.`} />

        <div className="usage-stat-grid">
            <div className="usage-stat"><span className="usage-icon"><Package size={19} /></span><strong>{current.shipments}</strong><p>Shipments this month</p><small>{money(current.shipments_amount)} at {money(current.shipment_rate)}/shipment</small></div>
            <div className="usage-stat"><span className="usage-icon"><Smartphone size={19} /></span><strong>{current.sms_count}</strong><p>SMS sent</p><small>{money(current.sms_amount)} at {money(current.sms_rate)}/SMS</small></div>
            <div className="usage-stat"><span className="usage-icon"><MessageCircle size={19} /></span><strong>{current.whatsapp_count}</strong><p>WhatsApp sent</p><small>{money(current.whatsapp_amount)} at {money(current.whatsapp_rate)}/message</small></div>
            <div className="usage-stat total"><span className="usage-icon"><WalletCards size={19} /></span><strong>{money(current.total)}</strong><p>Running total this month</p><small>Credit balance: {money(creditBalance)}</small></div>
        </div>

        {current.rebate_percent > 0 && <p className="usage-note green">Volume rebate active this month: −{current.rebate_percent}% on the shipment unit.</p>}
        {nextTier && <p className="usage-note">Next rebate at {Number(nextTier[0]).toLocaleString()} shipments/month — {Number(nextTier[0]) - current.shipments} to go.</p>}

        <section className="panel">
            <div className="panel-head border-head"><div><h2>Statements</h2><p>Issued monthly by the platform operator; credits are applied automatically at issue time.</p></div></div>
            <div className="table-wrap">
                <table className="data-table">
                    <thead><tr><th>Period</th><th>Shipments</th><th>SMS</th><th>WhatsApp</th><th>Total</th><th>Credits</th><th>Balance due</th><th>Status</th></tr></thead>
                    <tbody>
                        {statements.map(s => <tr key={s.id}>
                            <td><strong>{new Date(s.period_start).toLocaleString(undefined, { month: 'short', year: 'numeric' })}</strong></td>
                            <td>{s.shipments}</td><td>{s.sms_count}</td><td>{s.whatsapp_count}</td>
                            <td>{money(s.total)}</td><td>{money(s.credits_applied)}</td><td>{money(Math.max(0, s.total - s.credits_applied))}</td>
                            <td><StatusBadge status={s.status} /></td>
                        </tr>)}
                    </tbody>
                </table>
                {!statements.length && <div className="empty-state"><WalletCards size={30} /><h3>No statements yet</h3><p>Your first statement is issued at the end of the first billing month.</p></div>}
            </div>
        </section>

        <section className="panel">
            <div className="panel-head border-head"><div><h2>Credit top-ups</h2><p>Prepaid usage credit, with the +{Math.round((pricing.topup_bonus || 0) * 100)}% bonus added on recording.</p></div></div>
            <div className="table-wrap">
                <table className="data-table">
                    <thead><tr><th>Date</th><th>Amount</th><th>Bonus</th><th>Reference</th></tr></thead>
                    <tbody>
                        {topups.map(t => <tr key={t.id}>
                            <td>{new Date(t.created_at).toLocaleDateString()}</td>
                            <td>{money(t.amount)}</td><td>{money(t.bonus)}</td><td>{t.reference || '—'}</td>
                        </tr>)}
                    </tbody>
                </table>
                {!topups.length && <div className="empty-state"><WalletCards size={30} /><h3>No top-ups yet</h3><p>Top up usage credit through the platform operator and it appears here instantly.</p></div>}
            </div>
        </section>

        <section className="panel">
            <div className="panel-head border-head"><div><h2>Published unit prices</h2><p>What each billable unit costs; rebates apply automatically by monthly shipment volume.</p></div></div>
            <div className="usage-price-list">
                <div><strong>{money(pricing.units.shipment)}</strong><span>per shipment (any size)</span></div>
                <div><strong>{money(pricing.units.sms)}</strong><span>per SMS (updates + OTP)</span></div>
                <div><strong>{money(pricing.units.whatsapp)}</strong><span>per WhatsApp message</span></div>
                {tiers.map(([threshold, rate]) => <div key={threshold}><strong>{money(rate)}</strong><span>per shipment at {Number(threshold).toLocaleString()}/month</span></div>)}
            </div>
        </section>
    </OperationsLayout>;
}
