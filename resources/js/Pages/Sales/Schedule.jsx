import { MarketingPage, PageHero } from '@/Components/Marketing';
import { PublicMethodBadge, SectionHead, SupportCta, formatWhen, publicRoute, workflowReviewHref } from '@/Components/PublicSite';
import { Link } from '@inertiajs/react';
import { ArrowRight, BellRing, CalendarClock, Info } from 'lucide-react';
import { tu } from '@/Hooks/useI18n';

export default function Schedule({ schedules = [] }) {
    return (
        <MarketingPage
            active="marketing.schedule"
            routeName="marketing.schedule"
            title={tu("Loading & cutoff calendar")}
            description={tu("Upcoming cargo cutoffs and loading dates published by shipping companies running their China-to-Ghana operations on Spanhaul — air consolidations and sea LCL in one calendar.")}
        >
            <PageHero
                eyebrow={tu("Cut-off calendar")}
                title={tu("When the next flight leaves is")}
                highlight="not a WhatsApp rumour."
                lead="Shipping companies running on Spanhaul publish their loading schedules here. Cutoff, loading and estimated arrival sit on one board — the same board their importers plan against."
                actions={(
                    <>
                        <Link className="cb-btn cb-btn-gold" href={publicRoute('customer.login')}>{tu("Sign in to see your cargo")}{' '}<ArrowRight size={17} />
                        </Link>
                        <Link className="cb-btn cb-btn-ghost-dark" href={workflowReviewHref('schedule-hero')}>{tu("Publish your schedule")}{' '}</Link>
                    </>
                )}
                aside={(
                    <div className="cb-quote-card">
                        <span className="cb-quote-kicker">{tu("How to read it")}</span>
                        <ul className="cb-check-list">
                            <li><CalendarClock size={15} /> <span>{tu("Cutoff — last moment cartons can be confirmed in.")}</span></li>
                            <li><BellRing size={15} /> <span>{tu("Everyone registered on that lane gets an SMS at each move.")}</span></li>
                            <li><Info size={15} /> <span>{tu("Empty board means companies keep schedules private for now.")}</span></li>
                        </ul>
                    </div>
                )}
            />

            <section className="cb-section cb-on-white">
                <div className="cb-shell">
                    <SectionHead
                        eyebrow={tu("Published departures")}
                        title={tu("Next departures, straight from the operators.")}
                        center
                    />

                    {schedules.length === 0 ? (
                        <div className="cb-form-card" style={{ textAlign: 'center' }}>
                            <CalendarClock size={34} aria-hidden="true" />
                            <h3>{tu("No cutoffs are on the public board right now")}</h3>
                            <p>{tu("Companies publish what they want importers to see — nothing here is scraped, guessed or filled with placeholders. Run your operation on Spanhaul and your schedule appears on this page within the hour.")}</p>
                            <p>
                                <Link className="cb-btn cb-btn-gold" href={workflowReviewHref('schedule-empty')}>{tu("Put your schedule on the board")}{' '}<ArrowRight size={17} />
                                </Link>
                            </p>
                        </div>
                    ) : (
                        <div className="cb-ops-rows">
                            {schedules.map((s) => (
                                <div className="cb-ops-row" key={s.id}>
                                    <span className="cb-result-badges">
                                        <PublicMethodBadge method={s.method} />
                                        <span className="cb-chip">{s.company}</span>
                                    </span>
                                    <strong>{s.origin} → {s.destination}</strong>
                                    <span>
                                        <span className="cb-eyebrow">{tu("Cutoff")}</span>{' '}
                                        <time>{formatWhen(s.cutoff_at, true)}</time>
                                        {' · '}ETA <time>{formatWhen(s.eta)}</time>
                                    </span>
                                    <span className="cb-chip cb-chip-live">{s.reference}</span>
                                </div>
                            ))}
                        </div>
                    )}
                </div>
            </section>

            <SupportCta id="cta" marketing />
        </MarketingPage>
    );
}
