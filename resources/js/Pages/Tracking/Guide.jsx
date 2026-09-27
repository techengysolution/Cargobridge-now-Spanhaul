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
            {next && <div className="cb-guide-next"><ArrowRight size={14} /> <strong>{t('guide.what_next', null, 'What happens next')}</strong> {next}</div>}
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
        { q: t('guide.track.faq1.q', null, 'Where do I find my tracking number?'), a: t('guide.track.faq1.a', null, 'The supplier or shipping company provides it when the cargo is booked, usually the courier number (for example YT7939342259138) or a container reference. Check the invoice, the airway bill, or the supplier’s WhatsApp message. If the expected package was registered, the internal ID (such as CGH-260831-001) also works.') },
        { q: t('guide.track.faq2.q', null, 'The page reports “not found”. What should I do?'), a: t('guide.track.faq2.a', null, 'Check the spelling: tracking numbers are case-sensitive. A number issued in the last 2–4 hours may not yet be registered at the warehouse. If it is still not found after 24 hours, contact your shipping company with the supplier name and shipping mark (e.g. C-0042).') },
        { q: t('guide.track.faq3.q', null, 'How accurate are estimated dates?'), a: t('guide.track.faq3.a', null, 'Dates come from the shipping company’s published loading schedule and from each status entry they record: cutoff, loading, departure, arrival, customs, ready for collection. They change when the cargo changes; no third-party estimates are used.') },
        { q: t('guide.track.faq4.q', null, 'Can someone else collect my goods?'), a: t('guide.track.faq4.a', null, 'Yes. Share your tracking link (read-only). The person collecting needs your tracking number and shipping mark (for example DCL(AMA-ACCRA-021)). No additional permission is required. Keep your PIN private.') },
        { q: t('guide.track.faq5.q', null, 'Why is the package “Received” but not yet shipped?'), a: t('guide.track.faq5.a', null, 'It is verified at the China warehouse and awaiting the next shipment. Check the loading dates for the next cargo cutoff. Air moves weekly and sea monthly; the package joins the first batch after the cutoff. An SMS follows when it is loaded.') },
        { q: t('guide.track.faq6.q', null, 'How do I know how much to pay?'), a: t('guide.track.faq6.a', null, 'Bills appear in the customer portal once the shipping company confirms the charges, showing the charge, the amount paid and the balance. Pay online where enabled, or contact the company for a manual payment. The China and Ghana desks see the same balance.') },
        { q: t('guide.track.faq7.q', null, 'No SMS update was received. What should I check?'), a: t('guide.track.faq7.a', null, 'Check that the phone number in your profile is correct and that communication consent was given. Every update also appears in the customer portal: sign in with your phone number and PIN to see all updates even without SMS.') },
    ];

    return (
        <>
            <Head title={t('guide.track.title', null, 'How to track a package — Spanhaul guide')} />
            <PublicHeader active="tracking.home" />

            <main className="cb-page">
                {/* Hero */}
                <section className="cb-hero cb-hero-compact">
                    <div className="cb-hero-inner">
                        <span className="cb-kicker">{t('guide.track.eyebrow', null, 'Customer guide')}</span>
                        <h1>{t('guide.track.hero_title', null, 'How to track your cargo from China to Ghana')}</h1>
                        <p>{t('guide.track.hero_body', null, 'Find the tracking number, understand each status, and see what happens next. No calls required.')}</p>
                        <div className="cb-hero-actions">
                            <Link href={publicRoute('tracking.home')} className="cb-btn cb-btn-primary"><Search size={18} /> {t('guide.track.cta_track', null, 'Track a package')}</Link>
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
                            <p>{t('guide.track.task1.description', null, 'Your tracking number is the one ID every step depends on. Find it in the places below.')}</p>
                        </div>

                        <div className="cb-guide-grid">
                            <StepCard
                                num="1"
                                icon={PackageSearch}
                                title={t('guide.track.task1.step1.title', null, 'In the supplier’s message')}
                                body={t('guide.track.task1.step1.body', null, 'The supplier sends the tracking number when the goods ship, usually a courier number (YT, SF, YTO) or a container reference. Check WhatsApp, email, or the invoice.')}
                                example="YT7939342259138"
                                next={t('guide.track.task1.step1.next', null, 'Copy it for the tracking page.')}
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
                                body={t('guide.track.task1.step3.body', null, 'Without a tracking number yet, contact your shipping company with the supplier name, the date and the shipping mark. They can confirm whether the package is expected or already received.')}
                                next={t('guide.track.task1.step3.next', null, 'They will confirm the booking and send the tracking link.')}
                            />
                        </div>

                        <div className="cb-guide-tip">
                            <ShieldCheck size={18} />
                            <div>
                                <strong>{t('guide.tip', null, 'Tip:')}</strong> {t('guide.track.task1.tip', null, 'The tracking number is issued by the supplier or the platform you bought from; the shipping company does not create it. Until the supplier ships, no tracking number exists.')}
                            </div>
                        </div>
                    </div>
                </section>

                {/* Task 2: Track */}
                <section className="cb-section cb-section-alt">
                    <div className="cb-section-inner">
                        <div className="cb-section-head">
                            <span className="cb-step-kicker">{t('guide.task2.kicker', null, 'Task 2')}</span>
                            <h2>{t('guide.track.task2.title', null, 'Track a package in three steps')}</h2>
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
                                <StepCard num="1" icon={Search} title={t('guide.track.task2.step1.title', null, 'Go to tracking page')} body={t('guide.track.task2.step1.body', null, 'Open track.techengysolutions.com. No sign-in is required for tracking, and it works on any phone.')} />
                                <StepCard num="2" icon={PackageSearch} title={t('guide.track.task2.step2.title', null, 'Paste tracking number')} body={t('guide.track.task2.step2.body', null, 'Paste the full number, for example YT7939342259138. The field shows the expected format. Then select Track package.')} />
                                <StepCard num="3" icon={Check} title={t('guide.track.task2.step3.title', null, 'Read the status and timeline')} body={t('guide.track.task2.step3.body', null, 'The page shows the current status, the five-stage journey, the full history, the estimated arrival, and the shipping company’s contact details if help is needed.')} />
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
                            <p>{t('guide.track.task3.description', null, 'Each status has a specific meaning. The list below gives the meaning and the next stage.')}</p>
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
                            <StatusExplain icon={Box} status="Expected" meaning={t('guide.track.status.expected.meaning', null, 'The package was registered by you or your shipping company, and has not yet arrived at the China warehouse.')} next={t('guide.track.status.expected.next', null, 'The supplier delivers to the warehouse. An SMS follows on receipt.')} />
                            <StatusExplain icon={Warehouse} status="China warehouse — verified" meaning={t('guide.track.status.china.meaning', null, 'The China warehouse has received and verified the package: weight, condition and location are recorded.')} next={t('guide.track.status.china.next', null, 'The package is added to the next air or sea shipment. Check the loading dates for the cutoff.')} />
                            <StatusExplain icon={Ship} status="Ready to ship / Loaded" meaning={t('guide.track.status.ready.meaning', null, 'The package is assigned to an air or sea batch and is awaiting departure.')} next={t('guide.track.status.ready.next', null, 'A “Departed China” update follows when the flight or vessel leaves.')} />
                            <StatusExplain icon={Plane} status="In transit" meaning={t('guide.track.status.transit.meaning', null, 'The package has left China and is on the way to Ghana. Air takes days; sea takes weeks.')} next={t('guide.track.status.transit.next', null, 'The next update is “Arrived Ghana”, followed by customs clearance. The estimated arrival is on the tracking page.')} />
                            <StatusExplain icon={MapPin} status="Arrived Ghana / Customs" meaning={t('guide.track.status.arrived.meaning', null, 'The package has landed in Ghana and is in customs clearance and release.')} next={t('guide.track.status.arrived.next', null, 'After clearance, a “Ready for collection” update follows, with the collection point and contact.')} />
                            <StatusExplain icon={Check} status="Ready for collection / Collected" meaning={t('guide.track.status.ready_col.meaning', null, 'The package has cleared customs and is ready for collection at the Ghana office, or has already been collected.')} next={t('guide.track.status.ready_col.next', null, 'Contact the Ghana office to arrange collection. Bring the tracking number and identification. The record remains for history.')} />
                        </div>
                    </div>
                </section>

                {/* What happens next */}
                <section className="cb-section cb-section-alt">
                    <div className="cb-section-inner">
                        <h2>{t('guide.track.next.title', null, 'What happens next, by status')}</h2>
                        <div className="cb-guide-next-grid">
                            <div className="cb-guide-next-card">
                                <Clock3 size={20} />
                                <h3>{t('guide.track.next.expected.title', null, 'If Expected')}</h3>
                                <p>{t('guide.track.next.expected.body', null, 'Supplier delivers to the China warehouse. Staff verify weight and condition. A “Received” text message follows. No action is required: the warehouse scan is next.')}</p>
                            </div>
                            <div className="cb-guide-next-card">
                                <Plane size={20} />
                                <h3>{t('guide.track.next.china.title', null, 'If China received')}</h3>
                                <p>{t('guide.track.next.china.body', null, 'The package joins the next shipment. Check the loading dates for the cargo cutoff and prepare any remaining goods before it. “Loaded” and “Departed” updates follow.')}</p>
                            </div>
                            <div className="cb-guide-next-card">
                                <MapPin size={20} />
                                <h3>{t('guide.track.next.transit.title', null, 'If In transit')}</h3>
                                <p>{t('guide.track.next.transit.body', null, 'The estimated arrival is on the tracking page; no call is required. “Arrived Ghana” follows on landing, then “Ready for collection” with the Ghana office address and phone number.')}</p>
                            </div>
                            <div className="cb-guide-next-card">
                                <MessageCircle size={20} />
                                <h3>{t('guide.track.next.ready.title', null, 'If Ready for collection')}</h3>
                                <p>{t('guide.track.next.ready.body', null, 'Contact the Ghana office to arrange collection. Bring the tracking number, the shipping mark and identification. If someone else collects, share the tracking link. Settle any outstanding bill first where required.')}</p>
                            </div>
                        </div>
                    </div>
                </section>

                {/* FAQ */}
                <section className="cb-section">
                    <div className="cb-section-inner">
                        <div className="cb-section-head">
                            <h2>{t('guide.track.faq.title', null, 'Common tracking questions')}</h2>
                            <p>{t('guide.track.faq.description', null, 'Direct answers to the questions importers ask most often.')}</p>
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
                        <h2>{t('guide.track.cta.title', null, 'Ready to track')}</h2>
                        <p>{t('guide.track.cta.body', null, 'A tracking number is all that is required. No account and no password: enter it to see the live status.')}</p>
                        <div className="cb-hero-actions">
                            <Link href={publicRoute('tracking.home')} className="cb-btn cb-btn-primary"><Search size={18} /> {t('guide.track.cta_track', null, 'Track a package')}</Link>
                            <Link href={publicRoute('customer.login')} className="cb-btn cb-btn-secondary"><Box size={18} /> {t('guide.track.cta_portal', null, 'Open the customer portal for all shipments')}</Link>
                        </div>
                    </div>
                </section>
            </main>

            <PublicFooter />
        </>
    );
}
