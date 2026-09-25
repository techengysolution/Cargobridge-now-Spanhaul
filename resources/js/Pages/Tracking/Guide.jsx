import { Head, Link } from '@inertiajs/react';
import {
    ArrowRight,
    Box,
    Check,
    CircleHelp,
    MapPin,
    PackageSearch,
    Phone,
    Plane,
    Search,
    Ship,
    Warehouse,
    Clock3,
    MessageCircle,
    ShieldCheck,
    Copy,
    AlertTriangle,
} from 'lucide-react';
import { useState } from 'react';
import { PublicFooter, PublicHeader, PublicStatusBadge, publicRoute } from '@/Components/PublicSite';
import { t, tu } from '@/Hooks/useI18n';
import LanguageToggle from '@/Components/LanguageToggle';

function StepCard({ num, icon: Icon, title, body, example, next }) {
    return (
        <div className="cb-guide-step">
            <div className="cb-guide-step-head">
                <span className="cb-guide-num">{num}</span>
                <span className="cb-guide-icon"><Icon size={22} /></span>
                <h3>{title}</h3>
            </div>
            <p>{body}</p>
            {example && <div className="cb-guide-example"><strong>{t('guide.track.example', null, 'Example:')}</strong> {example}</div>}
            {next && <div className="cb-guide-next"><ArrowRight size={14} /> <strong>{t('guide.what_next', null, 'What happens next?')}</strong> {next}</div>}
        </div>
    );
}

function StatusExplain({ status, meaning, next, icon: Icon }) {
    return (
        <div className="cb-guide-status">
            <span className="cb-guide-status-icon"><Icon size={18} /></span>
            <div>
                <div className="cb-guide-status-head">
                    <PublicStatusBadge status={status} />
                    <span className="cb-guide-status-name">{status}</span>
                </div>
                <p><strong>{meaning}</strong></p>
                <small><ArrowRight size={12} /> {t('guide.next', null, 'Next:')} {next}</small>
            </div>
        </div>
    );
}

function FaqItem({ q, a, open, onToggle }) {
    return (
        <div className={`cb-faq ${open ? 'open' : ''}`}>
            <button type="button" onClick={onToggle} className="cb-faq-q">
                <span>{q}</span>
                <span>{open ? '−' : '+'}</span>
            </button>
            {open && <div className="cb-faq-a"><p>{a}</p></div>}
        </div>
    );
}

export default function Guide() {
    const [openFaq, setOpenFaq] = useState(null);

    const faqs = [
        { q: t('guide.track.faq1.q', null, 'Where do I find my tracking number?'), a: t('guide.track.faq1.a', null, 'Your supplier or shipping company gives it when cargo is booked — usually the courier number like YT7939342259138 or container reference. Check your invoice, airway bill, or WhatsApp from supplier. If you registered expected package, use your internal ID like CGH-260831-001.') },
        { q: t('guide.track.faq2.q', null, 'Tracking says “not found” — what to do?'), a: t('guide.track.faq2.a', null, 'Check spelling — tracking numbers are case-sensitive. If you just got it from supplier, wait 2-4 hours for warehouse to receive and verify. If still not found after 24h, contact your shipping company with supplier name and shipping mark (e.g. C-0042).') },
        { q: t('guide.track.faq3.q', null, 'How accurate are estimated dates?'), a: t('guide.track.faq3.a', null, 'Dates come from your shipping company’s published loading schedule and every status update they enter — cutoff, loading, departure, arrival, customs, ready for collection. They change honestly when cargo changes; no third-party guesswork.') },
        { q: t('guide.track.faq4.q', null, 'Can someone else collect my goods?'), a: t('guide.track.faq4.a', null, 'Yes — share your tracking link (read-only). The collector needs your tracking number + shipping mark (e.g. DCL(AMA-ACCRA-021)). No extra permission needed. Keep your PIN private.') },
        { q: t('guide.track.faq5.q', null, 'Why is my package “Received” but not shipped yet?'), a: t('guide.track.faq5.a', null, 'It’s verified in China warehouse and waiting for next shipment. Check Loading Dates for next cargo cutoff. Air moves weekly, sea monthly. Your package joins the next batch after cutoff. You’ll get SMS when loaded.') },
        { q: t('guide.track.faq6.q', null, 'How do I know how much to pay?'), a: t('guide.track.faq6.a', null, 'Bills appear in your customer portal when your shipping company confirms charges. You’ll see charge, paid, outstanding. Pay online if enabled, or contact the company for manual payment. Both China and Ghana desks see the same balance.') },
        { q: t('guide.track.faq7.q', null, 'I didn’t get SMS update?'), a: t('guide.track.faq7.a', null, 'Check if your phone number is correct in your profile and if you gave communication consent. Every update is also in your customer portal — sign in with phone + PIN to see all updates even without SMS.') },
    ];

    return (
        <>
            <Head title={t('guide.track.title', null, 'How to Track Your Package — Spanhaul Guide')} />
            <PublicHeader active="tracking.home" />

            <main className="cb-page">
                {/* Hero */}
                <section className="cb-hero cb-hero-compact">
                    <div className="cb-hero-inner">
                        <span className="cb-kicker">{t('guide.track.eyebrow', null, 'Customer guide')}</span>
                        <h1>{t('guide.track.hero_title', null, 'How to track your cargo from China to Ghana')}</h1>
                        <p>{t('guide.track.hero_body', null, 'Find your tracking number, understand every status, and know exactly what happens next — no calls needed.')}</p>
                        <div className="cb-hero-actions">
                            <Link href={publicRoute('tracking.home')} className="cb-btn cb-btn-primary"><Search size={18} /> {t('guide.track.cta_track', null, 'Track a package now')}</Link>
                            <Link href={publicRoute('customer.login')} className="cb-btn cb-btn-secondary"><Box size={18} /> {t('guide.track.cta_portal', null, 'Open customer portal')}</Link>
                        </div>
                    </div>
                </section>

                {/* Task 1: Find tracking number */}
                <section className="cb-section">
                    <div className="cb-section-inner">
                        <div className="cb-section-head">
                            <span className="cb-step-kicker">{t('guide.task1.kicker', null, 'Task 1')}</span>
                            <h2>{t('guide.track.task1.title', null, 'Find your tracking number')}</h2>
                            <p>{t('guide.track.task1.description', null, 'Your tracking number is the one ID every step hangs on. Here’s where to find it.')}</p>
                        </div>

                        <div className="cb-guide-grid">
                            <StepCard
                                num="1"
                                icon={PackageSearch}
                                title={t('guide.track.task1.step1.title', null, 'Check supplier message')}
                                body={t('guide.track.task1.step1.body', null, 'Supplier sends tracking number when they ship — usually courier number (YT, SF, YTO) or container reference. Check WhatsApp, email, or invoice.')}
                                example="YT7939342259138"
                                next={t('guide.track.task1.step1.next', null, 'Copy it — you’ll paste it on tracking page.')}
                            />
                            <StepCard
                                num="2"
                                icon={Copy}
                                title={t('guide.track.task1.step2.title', null, 'Or use your importer code in customer portal')}
                                body={t('guide.track.task1.step2.body', null, 'If you registered expected package before, use your internal ID like CGH-260831-001 in public tracking, or your shipping mark like C-0042 or DCL(AMA-ACCRA-021) when you sign in to customer portal (phone + PIN). Shipping marks work in customer login, not public tracking, for privacy.')}
                                example="DCL(AMA-ACCRA-021) → customer portal sign-in"
                                next={t('guide.track.task1.step2.next', null, 'System finds it even without courier number when signed in. Public tracking uses tracking number or package ID or secure link.')}
                            />
                            <StepCard
                                num="3"
                                icon={Phone}
                                title={t('guide.track.task1.step3.title', null, 'Ask your shipping company')}
                                body={t('guide.track.task1.step3.body', null, 'If you don’t have tracking yet, contact your shipping company with supplier name + date + shipping mark. They can check if package is expected or received.')}
                                next={t('guide.track.task1.step3.next', null, 'They’ll confirm if cargo is booked and share tracking link.')}
                            />
                        </div>

                        <div className="cb-guide-tip">
                            <ShieldCheck size={18} />
                            <div>
                                <strong>{t('guide.tip', null, 'Tip:')}</strong> {t('guide.track.task1.tip', null, 'Tracking number comes from supplier or platform you bought from, not from shipping company inventing it. If supplier hasn’t shipped, there’s no tracking yet. Public tracking uses courier tracking number, package ID, or secure link /track/{token}. Shipping marks like DCL(AMA-ACCRA-021) work in customer portal sign-in (phone or mark + PIN), not public tracking, for privacy.')}
                            </div>
                        </div>
                    </div>
                </section>

                {/* Task 2: Track */}
                <section className="cb-section cb-section-alt">
                    <div className="cb-section-inner">
                        <div className="cb-section-head">
                            <span className="cb-step-kicker">{t('guide.task2.kicker', null, 'Task 2')}</span>
                            <h2>{t('guide.track.task2.title', null, 'Track your package in 10 seconds')}</h2>
                        </div>

                        <div className="cb-guide-steps-visual">
                            <div className="cb-guide-illust">
                                <div className="cb-guide-illust-box">
                                    <Search size={32} />
                                    <div>
                                        <strong>{t('guide.track.task2.illust.title', null, 'Tracking page')}</strong>
                                        <code>track.techengysolutions.com</code>
                                        <div className="cb-guide-input-mock"><span>{tu("YT7939342259138")}</span><button>{t('tracking.submit', null, 'Track package')}</button></div>
                                    </div>
                                </div>
                            </div>
                            <div className="cb-guide-steps-list">
                                <StepCard num="1" icon={Search} title={t('guide.track.task2.step1.title', null, 'Go to tracking page')} body={t('guide.track.task2.step1.body', null, 'Open track.techengysolutions.com — no login needed for tracking. Works on any phone.')} />
                                <StepCard num="2" icon={PackageSearch} title={t('guide.track.task2.step2.title', null, 'Paste tracking number')} body={t('guide.track.task2.step2.body', null, 'Paste full number like YT7939342259138. Placeholder shows example. Click Track package.')} />
                                <StepCard num="3" icon={Check} title={t('guide.track.task2.step3.title', null, 'See live status + timeline')} body={t('guide.track.task2.step3.body', null, 'You’ll see current status, 5-stage journey rail, full history, ETA, and shipping company contact if you need help.')} />
                            </div>
                        </div>
                    </div>
                </section>

                {/* Task 3: Understand statuses */}
                <section className="cb-section">
                    <div className="cb-section-inner">
                        <div className="cb-section-head">
                            <span className="cb-step-kicker">{t('guide.task3.kicker', null, 'Task 3')}</span>
                            <h2>{t('guide.track.task3.title', null, 'Understand every shipment status')}</h2>
                            <p>{t('guide.track.task3.description', null, 'Each status means something specific. Here’s what it means and what happens next.')}</p>
                        </div>

                        <div className="cb-guide-journey">
                            <div className="cb-journey">
                                {[
                                    { label: t('stages.expected.label', null, 'Expected'), hint: t('stages.expected.hint', null, 'Registered by importer') },
                                    { label: t('stages.china.label', null, 'China warehouse'), hint: t('stages.china.hint', null, 'Physically verified') },
                                    { label: t('stages.ready.label', null, 'Ready to ship'), hint: t('stages.ready.hint', null, 'Batch & loading') },
                                    { label: t('stages.transit.label', null, 'In transit'), hint: t('stages.transit.hint', null, 'China → Ghana') },
                                    { label: t('stages.handover.label', null, 'Ghana handover'), hint: t('stages.handover.hint', null, 'Arrival to collection') },
                                ].map((stage, i) => (
                                    <div key={stage.label} className={`cb-journey-step ${i === 0 ? 'now' : ''}`}>
                                        <span className="cb-journey-node">{i + 1}</span>
                                        <strong>{stage.label}</strong>
                                        <small>{stage.hint}</small>
                                    </div>
                                ))}
                            </div>
                        </div>

                        <div className="cb-guide-status-grid">
                            <StatusExplain icon={Box} status="Expected" meaning={t('guide.track.status.expected.meaning', null, 'You or your shipping company registered the package, but it hasn’t arrived at China warehouse yet.')} next={t('guide.track.status.expected.next', null, 'Waiting for supplier to deliver to warehouse. You’ll get SMS when received.')} />
                            <StatusExplain icon={Warehouse} status="China warehouse — verified" meaning={t('guide.track.status.china.meaning', null, 'China warehouse physically received and verified your package — weight, condition, location recorded.')} next={t('guide.track.status.china.next', null, 'Package will be added to next air/sea shipment. Check Loading Dates for cutoff.')} />
                            <StatusExplain icon={Ship} status="Ready to ship / Loaded" meaning={t('guide.track.status.ready.meaning', null, 'Your package is placed on a shipment batch — air or sea — and waiting for departure.')} next={t('guide.track.status.ready.next', null, 'You’ll get “Departed China” update when flight/sailing leaves.')} />
                            <StatusExplain icon={Plane} status="In transit" meaning={t('guide.track.status.transit.meaning', null, 'Package left China and is on the way to Ghana. Air: days. Sea: weeks.')} next={t('guide.track.status.transit.next', null, 'Next update: “Arrived Ghana” + customs. Check ETA on tracking page.')} />
                            <StatusExplain icon={MapPin} status="Arrived Ghana / Customs" meaning={t('guide.track.status.arrived.meaning', null, 'Package landed in Ghana. Now in customs clearance and release process.')} next={t('guide.track.status.arrived.next', null, 'After clearing, you’ll get “Ready for collection” with pickup location and contact.')} />
                            <StatusExplain icon={Check} status="Ready for collection / Delivered" meaning={t('guide.track.status.ready_col.meaning', null, 'Package cleared customs and is ready to pick up at Ghana office, or already collected.')} next={t('guide.track.status.ready_col.next', null, 'Contact Ghana office to arrange pickup. Bring tracking number + ID. Record stays for history.')} />
                        </div>
                    </div>
                </section>

                {/* What happens next */}
                <section className="cb-section cb-section-alt">
                    <div className="cb-section-inner">
                        <h2>{t('guide.track.next.title', null, 'What happens next? — for each status')}</h2>
                        <div className="cb-guide-next-grid">
                            <div className="cb-guide-next-card">
                                <Clock3 size={20} />
                                <h3>{t('guide.track.next.expected.title', null, 'If Expected')}</h3>
                                <p>{t('guide.track.next.expected.body', null, 'Supplier delivers to China warehouse. Staff verifies weight and condition. You get “Received” SMS. No action needed — just wait for warehouse scan.')}</p>
                            </div>
                            <div className="cb-guide-next-card">
                                <Plane size={20} />
                                <h3>{t('guide.track.next.china.title', null, 'If China received')}</h3>
                                <p>{t('guide.track.next.china.body', null, 'Package joins next shipment. Check Loading Dates page for cargo cutoff. Prepare any remaining goods before cutoff. You’ll get “Loaded” then “Departed” updates.')}</p>
                            </div>
                            <div className="cb-guide-next-card">
                                <MapPin size={20} />
                                <h3>{t('guide.track.next.transit.title', null, 'If In transit')}</h3>
                                <p>{t('guide.track.next.transit.body', null, 'Track ETA on page. No need to call. You’ll get “Arrived Ghana” SMS when landed, then “Ready for collection” with Ghana office address and phone.')}</p>
                            </div>
                            <div className="cb-guide-next-card">
                                <MessageCircle size={20} />
                                <h3>{t('guide.track.next.ready.title', null, 'If Ready for collection')}</h3>
                                <p>{t('guide.track.next.ready.body', null, 'Contact Ghana office to arrange pickup. Bring tracking number + shipping mark + ID. If someone else collects, share tracking link. Pay any outstanding bill first if required.')}</p>
                            </div>
                        </div>
                    </div>
                </section>

                {/* FAQ */}
                <section className="cb-section">
                    <div className="cb-section-inner">
                        <div className="cb-section-head">
                            <h2>{t('guide.track.faq.title', null, 'Common tracking questions')}</h2>
                            <p>{t('guide.track.faq.description', null, 'Quick answers to what importers ask most.')}</p>
                        </div>
                        <div className="cb-faq-list">
                            {faqs.map((faq, i) => (
                                <FaqItem key={i} q={faq.q} a={faq.a} open={openFaq === i} onToggle={() => setOpenFaq(openFaq === i ? null : i)} />
                            ))}
                        </div>
                    </div>
                </section>

                {/* CTA */}
                <section className="cb-section cb-section-cta">
                    <div className="cb-section-inner cb-cta-box">
                        <h2>{t('guide.track.cta.title', null, 'Ready to track?')}</h2>
                        <p>{t('guide.track.cta.body', null, 'Your tracking number is all you need. No app, no password for tracking — just paste and see live status.')}</p>
                        <div className="cb-hero-actions">
                            <Link href={publicRoute('tracking.home')} className="cb-btn cb-btn-primary"><Search size={18} /> {t('guide.track.cta_track', null, 'Track a package now')}</Link>
                            <Link href={publicRoute('customer.login')} className="cb-btn cb-btn-secondary"><Box size={18} /> {t('guide.track.cta_portal', null, 'Open customer portal for all shipments')}</Link>
                        </div>
                    </div>
                </section>
            </main>

            <PublicFooter />
        </>
    );
}
