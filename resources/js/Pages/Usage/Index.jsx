import { tu } from '@/Hooks/useI18n';
import OperationsLayout from '@/Layouts/OperationsLayout';
import { Head } from '@inertiajs/react';
import { useState } from 'react';
import { Info, MessageCircle, Package, Smartphone, WalletCards } from 'lucide-react';
import { PageHeading, StatusBadge } from '@/Components/ProductUI';
import WarningStrip from '@/Components/WarningStrip';

/**
 * The shipping company's own view of platform usage and billing. Read-only:
 * the live counts, the running estimate at the published unit prices, issued
 * statements and prepaid credit. Issuing and top-ups happen in the control portal.
 *
 * Bento layout: the running total is the hero, the counts sit in a 2-column
 * grid, the rebate is a progress bar, statements and top-ups are short lists,
 * and the reference text lives in one collapsed section at the bottom.
 */
export default function Index({ company, usage, warnings = [], smsAccount = null, platform = null }) {
    const { pricing, current, creditBalance, statements, topups, pilot } = usage;
    const [showAllStatements, setShowAllStatements] = useState(false);
    const [showTopupInfo, setShowTopupInfo] = useState(false);
    const money = v => `${current.currency} ${Number(v || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
    const tiers = Object.entries(pricing.rebates || {}).sort((a, b) => Number(a[0]) - Number(b[0]));
    const nextTier = tiers.find(([threshold]) => Number(threshold) > current.shipments);
    const progress = nextTier ? Math.min(100, Math.round((current.shipments / Number(nextTier[0])) * 100)) : 100;
    const bonusPct = Math.round((pricing.topup_bonus || 0) * 100);
    const latestStatement = statements[0];
    const shownStatements = showAllStatements ? statements : statements.slice(0, 1);

    return <OperationsLayout>
        <Head title={tu("Usage & billing")} />
        <PageHeading eyebrow={tu("Platform billing")} title={tu("Usage & billing")}
            actions={
                <span className="bill-info" title={tu("Live platform usage for :company_name — the same counts and unit prices Techengy bills on. Nothing here is estimated by hand.", { company_name: company.name })} aria-label={tu("About this page")} tabIndex={0}><Info size={16} /></span>
            } />

        <WarningStrip warnings={warnings} title={tu("Before it costs you")} />

        {/* Hero: the one number that matters, with the pilot warning inside it. */}
        <section className="ub-hero">
            <span className="ub-eyebrow">{tu("Running total this month")}</span>
            <strong className="ub-total">{money(current.total)}</strong>
            <span className="ub-sub">{tu("Credit balance:")} {money(creditBalance)}</span>
            {pilot && (pilot.upgraded
                ? <span className="ub-chip green">{tu("Paid plan. SMS messaging is active.")}</span>
                : pilot.app_only
                    ? <span className="ub-chip amber">{tu("Free pilot used up. Upgrades resume SMS.")}</span>
                    : <span className="ub-chip">{tu("Free pilot:")} {pilot.used} / {pilot.free_limit} {tu("free SMS used")}</span>)}
            {smsAccount && smsAccount.state !== 'unknown' && smsAccount.state !== 'ok' && (
                <span className="ub-chip amber">{tu("Customer text updates are low. TechEngy has been alerted.")}</span>
            )}
        </section>

        {/* Dense counts: 2 across, the rebate progress spans the full width. */}
        <div className="ub-stats">
            <div className="ub-tile"><span className="usage-icon"><Package size={17} /></span><strong>{current.shipments}</strong><p>{tu("Billable shipments")}</p><small>{money(current.shipments_amount)}</small></div>
            <div className="ub-tile"><span className="usage-icon"><Smartphone size={17} /></span><strong>{current.sms_count}</strong><p>{tu("SMS billed")}</p><small>{money(current.sms_amount)}{current.sms_free_count > 0 ? ` · ${current.sms_free_count} ${tu("free")}` : ''}</small></div>
            <div className="ub-tile wide"><span className="usage-icon"><MessageCircle size={17} /></span><strong>{current.whatsapp_count}</strong><p>{tu("WhatsApp sent")}</p><small>{money(current.whatsapp_amount)}</small></div>
        </div>

        <section className="ub-rebate">
            <div className="ub-rebate-top">
                <span className="ub-eyebrow">{tu("Volume rebate")}</span>
                {current.rebate_percent > 0 && <span className="ub-chip green">−{current.rebate_percent}% {tu("active")}</span>}
            </div>
            {nextTier ? <>
                <div className="ub-bar" role="progressbar" aria-valuemin={0} aria-valuemax={Number(nextTier[0])} aria-valuenow={current.shipments}><span style={{ width: `${progress}%` }} /></div>
                <div className="ub-rebate-meta">
                    <span><strong>{current.shipments.toLocaleString()}</strong> / {Number(nextTier[0]).toLocaleString()} {tu("shipments")}</span>
                    <span>{Number(nextTier[0]) - current.shipments} {tu("to go")} · {money(nextTier[1])} {tu("per unit")}</span>
                </div>
            </> : <p className="ub-sub">{tu("Top volume tier reached.")}</p>}
        </section>

        {/* Statements: the latest as one tile, the rest on request. */}
        <section className="ub-block">
            <div className="ub-block-head"><h2>{tu("Statements")}</h2>{statements.length > 1 && <button type="button" className="ub-link" onClick={() => setShowAllStatements(v => !v)}>{showAllStatements ? tu("Show latest") : tu("View All")}</button>}</div>
            {shownStatements.length ? shownStatements.map(s => (
                <div key={s.id} className="ub-row">
                    <div>
                        <strong>{new Date(s.period_start).toLocaleString(undefined, { month: 'long', year: 'numeric' })} {tu("Statement")}</strong>
                        <small>{s.shipments} {tu("shipments")} · {s.sms_count} SMS · {s.whatsapp_count} WhatsApp</small>
                    </div>
                    <div className="ub-row-end">
                        <strong>{money(Math.max(0, s.total - s.credits_applied))}</strong>
                        <StatusBadge status={s.status} />
                    </div>
                </div>
            )) : <div className="ub-tile"><p>{tu("No statements yet")}</p><small>{tu("Your first statement is issued at the end of the first billing month.")}</small></div>}
        </section>

        {/* Top-ups: a small tile when empty, the list when there are some. */}
        <section className="ub-block">
            <div className="ub-block-head"><h2>{tu("Credit top-ups")}</h2></div>
            {topups.length ? topups.map(t => (
                <div key={t.id} className="ub-row">
                    <div>
                        <strong>{t.is_annual ? tu("Annual prepay") : tu("Top-up")}</strong>
                        <small>{new Date(t.created_at).toLocaleDateString()}{t.reference ? ` · ${t.reference}` : ''}</small>
                    </div>
                    <div className="ub-row-end">
                        <strong>{money(t.amount)}</strong>
                        {t.bonus > 0 && <small>+{money(t.bonus)} {tu("bonus")}</small>}
                    </div>
                </div>
            )) : <div className="ub-tile ub-topup">
                <p>{tu("No top-ups yet")}</p>
                <button type="button" className="ub-link" onClick={() => setShowTopupInfo(v => !v)}>{tu("+ Top up")}</button>
                {showTopupInfo && <small>{tu("Top up usage credit through the platform operator and it appears here instantly.")} {tu("The +")}{bonusPct}{tu("% Prepay Bonus is added only when you record a full-year prepay.")}</small>}
            </div>}
        </section>

        {/* Reference material, collapsed so the page stays clean for everyday visits. */}
        <details className="ub-accordion">
            <summary>{tu("Pricing Rules & Unit Prices")}</summary>
            <div className="ub-accordion-body">
                <h3>{tu("Published unit prices")}</h3>
                <div className="ub-prices">
                    <div><strong>{money(pricing.units.shipment)}</strong><span>{tu("per billable shipment (a consolidation counts as one unit)")}</span></div>
                    <div><strong>{money(pricing.units.sms)}</strong><span>{tu("per SMS (updates + OTP)")}</span></div>
                    <div><strong>{money(pricing.units.whatsapp)}</strong><span>{tu("per WhatsApp message")}</span></div>
                    {tiers.map(([threshold, rate]) => <div key={threshold}><strong>{money(rate)}</strong><span>{tu("per shipment at")} {Number(threshold).toLocaleString()}/month</span></div>)}
                </div>
                <h3>{tu("How they stack")}</h3>
                <p>{tu("The volume rebate and the prepay bonus combine. A big volume tier lowers every unit, then an annual prepay adds +")}{bonusPct}{tu("% credit for the whole year.")}</p>
                <p>{tu("Billable shipments this month:")} {current.packages_count} {tu("package(s) +")} {current.consolidations_count} {tu("consolidation(s) =")} <strong>{current.shipments}</strong>. {tu("A consolidation groups several packages of one importer into a single unit, so it is metered and reported as one.")}</p>
                {platform && <p>{tu("Per package so far this month:")} <strong>{money(platform.average_per_package)}</strong> — {tu("the shipment unit at")} {money(platform.rate.rate)}{tu("/unit plus the messages sent about that package, in cedis.")}{platform.rate.provisional && <> {tu("The volume tier is provisional until the month closes.")}</>}</p>}
            </div>
        </details>
    </OperationsLayout>;
}
