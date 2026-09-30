import { tu } from '@/Hooks/useI18n';
import OperationsLayout from '@/Layouts/OperationsLayout';
import { Head } from '@inertiajs/react';
import { MessageCircle, Package, Smartphone, WalletCards } from 'lucide-react';
import { PageHeading, StatusBadge } from '@/Components/ProductUI';
import WarningStrip from '@/Components/WarningStrip';

/**
 * The shipping company's own view of platform usage and billing. Read-only:
 * the live counts, the running estimate at the published unit prices, issued
 * statements and prepaid credit. Issuing and top-ups happen in the control portal.
 */
export default function Index({ company, usage, warnings = [], smsAccount = null, platform = null }) {
    const { pricing, current, creditBalance, statements, topups, pilot } = usage;
    const money = v => `${current.currency} ${Number(v || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
    const tiers = Object.entries(pricing.rebates || {}).sort((a, b) => Number(a[0]) - Number(b[0]));
    const nextTier = tiers.find(([threshold]) => Number(threshold) > current.shipments);

    return <OperationsLayout>
        <Head title={tu("Usage & billing")} />
        <PageHeading eyebrow={tu("Platform billing")} title={tu("Usage & billing")}
            description={tu("Live platform usage for :company_name — the same counts and unit prices Techengy bills on. Nothing here is estimated by hand.", { company_name: company.name })} />

        <WarningStrip warnings={warnings} title={tu("Before it costs you")} />

        {smsAccount && smsAccount.state !== 'unknown' && (
            <div className={`usage-note ${smsAccount.state === 'ok' ? '' : smsAccount.state === 'low' ? 'amber' : 'amber'}`}>
                <strong>{tu("Customer text updates.")}</strong> {Number(smsAccount.balance).toLocaleString()}{' '}{tu("message credits left on the sending account")}{' '}{smsAccount.age_hours !== null ? tu("(last checked :value1)", { value1: smsAccount.age_hours < 1 ? 'just now' : `${smsAccount.age_hours}h ago` }) : ''}.
                {smsAccount.state !== 'ok' && ` ${tu("TechEngy has been alerted.")}`}
            </div>
        )}

        {pilot && (
            pilot.upgraded
                ? <div className="usage-note green"><strong>{tu("Paid plan.")}</strong>{' '}{tu("SMS messaging is active and uncapped.")}</div>
                : pilot.app_only
                    ? <div className="usage-note amber"><strong>{tu("Free pilot used up.")}</strong>{' '}{tu("Updates are now delivered inside the app only. SMS resumes automatically once this account is upgraded to a paid plan.")}</div>
                    : <div className="usage-note"><strong>{tu("Free pilot.")}</strong> {pilot.used} of {pilot.free_limit}{' '}{tu("free SMS used. After")}{' '}{pilot.remaining}{' '}{tu("more (or when your pilot ends on")}{' '}{pilot.window_ends}{tu("), updates switch to the app only — until you upgrade to a paid plan.")}</div>
        )}

        <div className="usage-stat-grid">
            <div className="usage-stat"><span className="usage-icon"><Package size={19} /></span><strong>{current.shipments}</strong><p>{tu("Billable shipments")}</p><small>{money(current.shipments_amount)} at {money(current.shipment_rate)}/unit</small></div>
            <div className="usage-stat"><span className="usage-icon"><Smartphone size={19} /></span><strong>{current.sms_count}</strong><p>{tu("SMS billed")}</p><small>{money(current.sms_amount)} at {money(current.sms_rate)}/SMS{current.sms_free_count > 0 ? ` · ${current.sms_free_count} ${tu("free pilot")}` : ''}</small></div>
            <div className="usage-stat"><span className="usage-icon"><MessageCircle size={19} /></span><strong>{current.whatsapp_count}</strong><p>{tu("WhatsApp sent")}</p><small>{money(current.whatsapp_amount)} at {money(current.whatsapp_rate)}/message</small></div>
            <div className="usage-stat total"><span className="usage-icon"><WalletCards size={19} /></span><strong>{money(current.total)}</strong><p>{tu("Running total this month")}</p><small>{tu("Credit balance:")}{' '}{money(creditBalance)}</small></div>
        </div>

        <div className="usage-note">{tu("Billable shipments this month:")}{' '}{current.packages_count}{' '}{tu("package(s) +")}{' '}{current.consolidations_count}{' '}{tu("consolidation(s) =")}{' '}<strong>{current.shipments}</strong>{tu(". A consolidation groups several packages of one importer into a single unit, so it is metered and reported as one — not a hundred.")}{' '}</div>
        {current.rebate_percent > 0 && <p className="usage-note green">{tu("Volume rebate active this month: −")}{current.rebate_percent}{tu("% on the shipment unit.")}</p>}
        {platform && (
            <p className="usage-note">
                {tu("Per package so far this month:")}{' '}<strong>{money(platform.average_per_package)}</strong>
                {tu(" — the shipment unit at")}{' '}{money(platform.rate.rate)}{tu("/unit plus the messages sent about that package, in cedis. Every package in a shipment carries the same rebated rate.")}
                {platform.service_messages > 0 && <> {tu("Sign-in codes sent:")}{' '}{platform.service_messages}{' '}{tu("Free: a person asking for a code is never charged for it, and it never spends the free message allowance.")}</>}
                {platform.unattached_messages - (platform.service_messages || 0) > 0 && <> {tu("Other messages that name no parcel (announcements):")}{' '}{platform.unattached_messages - platform.service_messages}{' '}—{' '}{money(platform.unattached_amount)}{tu(", carried by the company rather than charged to a package.")}</>}
                {platform.rate.provisional && <> {tu("The volume tier is provisional until the month closes.")}</>}
            </p>
        )}
        {nextTier && <p className="usage-note">{tu("Next rebate at")}{' '}{Number(nextTier[0]).toLocaleString()}{' '}{tu("shipments/month —")}{' '}{Number(nextTier[0]) - current.shipments}{' '}{tu("to go.")}</p>}

        <section className="panel">
            <div className="panel-head border-head"><div><h2>{tu("How they stack")}</h2><p>{tu("The volume rebate and the prepay bonus combine — there is no hidden catch.")}</p></div></div>
            <div className="usage-price-list">
                <div><strong>{money(current.shipment_rate)}</strong><span>{tu("per shipment at")}{' '}{current.shipments.toLocaleString()}/month</span></div>
                <div><strong>+{Math.round((pricing.topup_bonus || 0) * 100)}%</strong><span>{tu("extra credit on an annual prepay")}</span></div>
                <div><strong>{tu("Both")}</strong><span>{tu("apply together — a big volume tier lowers every unit, then an annual prepay adds +")}{Math.round((pricing.topup_bonus || 0) * 100)}{tu("% credit for the whole year. No hidden catches.")}</span></div>
            </div>
            {tiers.map(([threshold, rate]) => <p key={threshold} className="usage-note">{tu("Move")} {Number(threshold).toLocaleString()}{tu("+ shipments/month and the unit drops to")}{' '}{money(rate)}.</p>)}
        </section>

        <section className="panel">
            <div className="panel-head border-head"><div><h2>{tu("Statements")}</h2><p>{tu("Issued monthly by the platform operator; credits are applied automatically at issue time.")}</p></div></div>
            <div className="table-wrap">
                <table className="data-table">
                    <thead><tr><th>{tu("Period")}</th><th>{tu("Shipments")}</th><th>SMS</th><th>WhatsApp</th><th>{tu("Total")}</th><th>{tu("Credits")}</th><th>{tu("Balance due")}</th><th>{tu("Status")}</th></tr></thead>
                    <tbody>
                        {statements.map(s => <tr key={s.id}>
                            <td><strong>{new Date(s.period_start).toLocaleString(undefined, { month: 'short', year: 'numeric' })}</strong></td>
                            <td>{s.shipments}</td><td>{s.sms_count}</td><td>{s.whatsapp_count}</td>
                            <td>{money(s.total)}</td><td>{money(s.credits_applied)}</td><td>{money(Math.max(0, s.total - s.credits_applied))}</td>
                            <td><StatusBadge status={s.status} /></td>
                        </tr>)}
                    </tbody>
                </table>
                {!statements.length && <div className="empty-state"><WalletCards size={30} /><h3>{tu("No statements yet")}</h3><p>{tu("Your first statement is issued at the end of the first billing month.")}</p></div>}
            </div>
        </section>

        <section className="panel">
            <div className="panel-head border-head"><div><h2>{tu("Credit top-ups")}</h2><p>{tu("Prepaid usage credit. The +")}{Math.round((pricing.topup_bonus || 0) * 100)}{tu("% Prepay Bonus is added only when you record a full-year prepay.")}</p></div></div>
            <div className="table-wrap">
                <table className="data-table">
                    <thead><tr><th>{tu("Date")}</th><th>{tu("Type")}</th><th>{tu("Amount")}</th><th>{tu("Bonus")}</th><th>{tu("Reference")}</th></tr></thead>
                    <tbody>
                        {topups.map(t => <tr key={t.id}>
                            <td>{new Date(t.created_at).toLocaleDateString()}</td>
                            <td>{t.is_annual ? <strong>{tu("Annual prepay")}</strong> : tu("Top-up")}</td>
                            <td>{money(t.amount)}</td>
                            <td>{t.bonus > 0 ? money(t.bonus) : '—'}</td>
                            <td>{t.reference || '—'}</td>
                        </tr>)}
                    </tbody>
                </table>
                {!topups.length && <div className="empty-state"><WalletCards size={30} /><h3>{tu("No top-ups yet")}</h3><p>{tu("Top up usage credit through the platform operator and it appears here instantly.")}</p></div>}
            </div>
        </section>

        <section className="panel">
            <div className="panel-head border-head"><div><h2>{tu("Published unit prices")}</h2><p>{tu("What each billable unit costs; rebates apply automatically by monthly shipment volume.")}</p></div></div>
            <div className="usage-price-list">
                <div><strong>{money(pricing.units.shipment)}</strong><span>{tu("per billable shipment (a consolidation counts as one unit)")}</span></div>
                <div><strong>{money(pricing.units.sms)}</strong><span>{tu("per SMS (updates + OTP)")}</span></div>
                <div><strong>{money(pricing.units.whatsapp)}</strong><span>{tu("per WhatsApp message")}</span></div>
                {tiers.map(([threshold, rate]) => <div key={threshold}><strong>{money(rate)}</strong><span>{tu("per shipment at")}{' '}{Number(threshold).toLocaleString()}/month</span></div>)}
            </div>
        </section>
    </OperationsLayout>;
}
