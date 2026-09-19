import OperationsLayout from '@/Layouts/OperationsLayout';
import { Head, Link } from '@inertiajs/react';
import {
    ArrowRight,
    Bell,
    Boxes,
    Check,
    CheckCircle2,
    CircleHelp,
    ClipboardList,
    Clock3,
    MapPin,
    Package,
    Plane,
    ScanLine,
    Search,
    Ship,
    Users,
    WalletCards,
    AlertTriangle,
    MessageCircle,
    FileText,
    Phone,
} from 'lucide-react';
import { PageHeading } from '@/Components/ProductUI';
import { t, tu } from '@/Hooks/useI18n';
import { useState } from 'react';

function TaskCard({ icon: Icon, color = 'blue', kicker, title, scenario, steps, next, faqs, children }) {
    const [openFaq, setOpenFaq] = useState(null);
    return (
        <section className="panel guide-task-card">
            <div className="guide-task-head">
                <span className={`guide-icon guide-${color}`}><Icon size={22} /></span>
                <div>
                    <span className="eyebrow">{kicker}</span>
                    <h2>{title}</h2>
                    {scenario && <div className="guide-scenario"><span className="guide-scenario-label">{t('guide.scenario', null, 'Real situation:')}</span> {scenario}</div>}
                </div>
            </div>

            <div className="guide-task-body">
                {children}

                {steps && steps.length > 0 && (
                    <div className="guide-steps">
                        <h3>{t('guide.steps', null, 'Short steps')}</h3>
                        <ol>
                            {steps.map((step, i) => (
                                <li key={i}>
                                    <span className="guide-step-num">{i + 1}</span>
                                    <span>{step}</span>
                                </li>
                            ))}
                        </ol>
                    </div>
                )}

                {next && (
                    <div className="guide-next">
                        <h4><ArrowRight size={16} /> {t('guide.what_next', null, 'What happens next?')}</h4>
                        <p>{next}</p>
                    </div>
                )}

                {faqs && faqs.length > 0 && (
                    <div className="guide-faqs">
                        <h4><CircleHelp size={16} /> {t('guide.faq', null, 'Common questions')}</h4>
                        {faqs.map((faq, i) => (
                            <div key={i} className={`guide-faq ${openFaq === i ? 'open' : ''}`}>
                                <button type="button" onClick={() => setOpenFaq(openFaq === i ? null : i)}>
                                    <span>{faq.q}</span>
                                    <span className="guide-faq-toggle">{openFaq === i ? '−' : '+'}</span>
                                </button>
                                {openFaq === i && <p>{faq.a}</p>}
                            </div>
                        ))}
                    </div>
                )}
            </div>
        </section>
    );
}

function StatusRow({ status, meaning, next }) {
    return (
        <div className="guide-status-row">
            <span className="guide-status-badge">{status}</span>
            <div>
                <strong>{meaning}</strong>
                <small>{t('guide.next', null, 'Next:')} {next}</small>
            </div>
        </div>
    );
}

export default function Guide() {
    return (
        <OperationsLayout>
            <Head title={t('guide.staff.title', null, 'How to Use Spanhaul — Staff Guide')} />
            <PageHeading
                eyebrow={t('guide.staff.eyebrow', null, 'Staff guide')}
                title={t('guide.staff.title', null, 'How to Use Spanhaul')}
                description={t('guide.staff.description', null, 'Task-based guide for your daily cargo and warehouse work. No formal training needed — just follow the real situations below.')}
            />

            {/* Overview - Visual Journey */}
            <section className="panel guide-overview">
                <div className="panel-head border-head">
                    <div>
                        <h2>{t('guide.overview.title', null, 'How a package moves — 5 steps')}</h2>
                        <p>{t('guide.overview.description', null, 'Every package follows this same journey. Your job is to record each step once, clearly.')}</p>
                    </div>
                </div>
                <div className="guide-journey">
                    {[
                        { icon: Package, label: t('guide.journey.expected', null, 'Expected'), hint: t('guide.journey.expected_hint', null, 'Importer registers'), color: 'blue' },
                        { icon: ScanLine, label: t('guide.journey.china', null, 'China received'), hint: t('guide.journey.china_hint', null, 'You verify it'), color: 'green' },
                        { icon: Boxes, label: t('guide.journey.ready', null, 'Ready to ship'), hint: t('guide.journey.ready_hint', null, 'Add to batch'), color: 'amber' },
                        { icon: Plane, label: t('guide.journey.transit', null, 'In transit'), hint: t('guide.journey.transit_hint', null, 'Update status'), color: 'blue' },
                        { icon: MapPin, label: t('guide.journey.ghana', null, 'Ghana handover'), hint: t('guide.journey.ghana_hint', null, 'Collection'), color: 'green' },
                    ].map((step, i) => (
                        <div key={step.label} className="guide-journey-step">
                            <span className={`guide-journey-icon guide-${step.color}`}><step.icon size={20} /></span>
                            <strong>{step.label}</strong>
                            <small>{step.hint}</small>
                            {i < 4 && <span className="guide-journey-line" />}
                        </div>
                    ))}
                </div>
                <div className="guide-tip">
                    <CheckCircle2 size={18} />
                    <span><strong>{t('guide.tip', null, 'Tip:')}</strong> {t('guide.overview.tip', null, 'Record only what you physically see. Courier “delivered” ≠ warehouse verified.')}</span>
                </div>
            </section>

            {/* Task 1: Receive */}
            <TaskCard
                icon={ScanLine}
                color="green"
                kicker={t('guide.task1.kicker', null, 'Task 1 — China warehouse')}
                title={t('guide.task1.title', null, 'Receive packages')}
                scenario={t('guide.task1.scenario', null, 'A truck arrives with 50 cartons from 3 suppliers. You have a packing list with tracking numbers and shipping marks.')}
                steps={[
                    t('guide.task1.step1', null, 'Open Fast Receive — paste one tracking number per line, or copy tracking + mark columns from your sheet.'),
                    t('guide.task1.step2', null, 'System matches shipping marks to importers automatically. Review matched vs unmatched.'),
                    t('guide.task1.step3', null, 'For single packages: search tracking number, verify weight, dimensions, condition, location.'),
                    t('guide.task1.step4', null, 'Confirm receipt — customer gets SMS + in-app notification instantly.'),
                ]}
                next={t('guide.task1.next', null, 'Package moves to “Received & verified” and appears in “Awaiting shipment”. Customer sees “China warehouse — physically verified”.')}
                faqs={[
                    { q: t('guide.task1.faq1.q', null, 'What if shipping mark doesn’t match any importer?'), a: t('guide.task1.faq1.a', null, 'It goes to “Awaiting owner” with flag “Not in system”. Open it and use “Match to importer” — the name on the carton tells you whose it is.') },
                    { q: t('guide.task1.faq2.q', null, 'What if package is damaged?'), a: t('guide.task1.faq2.a', null, 'Record condition as “Damaged” with a note and photo. Status still moves to received, but exception is visible to Ghana team and customer support.') },
                    { q: t('guide.task1.faq3.q', null, 'Can I receive without a packing list?'), a: t('guide.task1.faq3.a', null, 'Yes — use “Or verify one package in detail” below the bulk box. Search one tracking number and record full details.') },
                ]}
            >
                <div className="guide-illustration">
                    <div className="guide-illust-box">
                        <ClipboardList size={28} />
                        <div>
                            <strong>{t('guide.task1.illust.title', null, 'Bulk paste example')}</strong>
                            <code>{'YT893472501CN\tC-0042\nCN000000000893472502\tC-0007'}</code>
                            <small>{t('guide.task1.illust.hint', null, 'Tracking + mark — system assigns owner automatically')}</small>
                        </div>
                    </div>
                </div>
            </TaskCard>

            {/* Task 2: Update shipment status */}
            <TaskCard
                icon={Plane}
                color="blue"
                kicker={t('guide.task2.kicker', null, 'Task 2 — Shipments')}
                title={t('guide.task2.title', null, 'Update shipment statuses')}
                scenario={t('guide.task2.scenario', null, 'Flight TK6492 departed Guangzhou with 120 packages. Or container TEMU1234567 is loaded at Shenzhen.')}
                steps={[
                    t('guide.task2.step1', null, 'Go to Shipments — find your batch by reference (AIR-2609-01).'),
                    t('guide.task2.step2', null, 'Click Actions → “Advance stage” for normal flow, or “Set exact status” to correct.'),
                    t('guide.task2.step3', null, 'Add optional note: flight number, container, or reason for correction.'),
                    t('guide.task2.step4', null, 'Confirm — all packages in batch update + customers notified in one action.'),
                ]}
                next={t('guide.task2.next', null, 'Customers see new status in timeline + SMS. If you moved backward (correction), packages move backward too and customers are notified — audit trail records everything.')}
            >
                <div className="guide-status-list">
                    <h3>{t('guide.status.title', null, 'Status meanings — what customers see')}</h3>
                    <StatusRow status={t('statuses.package_expected', null, 'Expected')} meaning={t('guide.status.expected', null, 'Importer registered, not yet arrived at warehouse')} next={t('guide.status.expected_next', null, 'Waiting for China warehouse')} />
                    <StatusRow status={t('statuses.received_verified_china', null, 'Received & verified')} meaning={t('guide.status.received', null, 'You physically verified it in China')} next={t('guide.status.received_next', null, 'Ready to add to shipment')} />
                    <StatusRow status={t('statuses.loaded_for_shipment', null, 'Loaded')} meaning={t('guide.status.loaded', null, 'Placed on air/sea batch, awaiting departure')} next={t('guide.status.loaded_next', null, 'Departed China → In transit')} />
                    <StatusRow status={t('statuses.in_transit', null, 'In transit')} meaning={t('guide.status.transit', null, 'On the way China → Ghana')} next={t('guide.status.transit_next', null, 'Arrived Ghana')} />
                    <StatusRow status={t('statuses.arrived_ghana', null, 'Arrived Ghana')} meaning={t('guide.status.arrived', null, 'Landed in Ghana, customs next')} next={t('guide.status.arrived_next', null, 'Customs clearance → Ready for collection')} />
                    <StatusRow status={t('statuses.ready_for_collection', null, 'Ready for collection')} meaning={t('guide.status.ready', null, 'Cleared, ready to pick up')} next={t('guide.status.ready_next', null, 'Delivered / Collected')} />
                </div>
            </TaskCard>

            {/* Task 3: Search */}
            <TaskCard
                icon={Search}
                color="amber"
                kicker={t('guide.task3.kicker', null, 'Task 3 — Find anything')}
                title={t('guide.task3.title', null, 'Search packages & customers')}
                scenario={t('guide.task3.scenario', null, 'Importer Ama calls: “Where is YT7939342259138?” Or you need all packages with mark C-0042.')}
                steps={[
                    t('guide.task3.step1', null, 'Top bar search — type tracking number, internal ID, or customer name. Works everywhere.'),
                    t('guide.task3.step2', null, 'Packages page — use filters: status, air/sea, date range, awaiting owner.'),
                    t('guide.task3.step3', null, 'Click package → full timeline, weight, location, history, audit trail.'),
                    t('guide.task3.step4', null, 'Customers page — search by name, shipping mark, code, phone. Edit, deactivate, reset PIN.'),
                ]}
                next={t('guide.task3.next', null, 'You can copy tracking link (for customer), assign to importer, record details, or add to shipment directly from search results.')}
                faqs={[
                    { q: t('guide.task3.faq1.q', null, 'What is shipping mark?'), a: t('guide.task3.faq1.a', null, 'Importer’s unique code on carton, e.g. C-0042 or DCL(AMA-ACCRA-021). It links package to owner automatically when pasted.') },
                    { q: t('guide.task3.faq2.q', null, 'How to find unidentified packages?'), a: t('guide.task3.faq2.a', null, 'Packages → filter “Awaiting owner” or click the orange alert on Receive page. Shows count of packages with no owner yet.') },
                ]}
            />

            {/* Task 4: Manage arrivals */}
            <TaskCard
                icon={MapPin}
                color="green"
                kicker={t('guide.task4.kicker', null, 'Task 4 — Ghana operations')}
                title={t('guide.task4.title', null, 'Manage arrivals in Ghana')}
                scenario={t('guide.task4.scenario', null, 'Shipment AIR-2609-01 landed at Kotoka. 85 packages need customs and handover.')}
                steps={[
                    t('guide.task4.step1', null, 'Dashboard → Ghana overview shows arrivals needing attention.'),
                    t('guide.task4.step2', null, 'Shipments → advance to “Arrived Ghana” → “Customs clearance” → “Released” → “Ready for collection”.'),
                    t('guide.task4.step3', null, 'For each status, customers get automatic SMS + in-app update with pickup location.'),
                    t('guide.task4.step4', null, 'When importer collects, advance to “Delivered”. Record stays for history.'),
                ]}
                next={t('guide.task4.next', null, 'Customer sees “Ready for collection — contact [Ghana office] to arrange pickup” with phone and address from Company Settings.')}
            />

            {/* Task 5: Notifications */}
            <TaskCard
                icon={Bell}
                color="blue"
                kicker={t('guide.task5.kicker', null, 'Task 5 — Communication')}
                title={t('guide.task5.title', null, 'Send & understand notifications')}
                scenario={t('guide.task5.scenario', null, 'You received 30 packages. Customers should know instantly, but you don’t want to send duplicate messages.')}
                steps={[
                    t('guide.task5.step1', null, 'Notifications are automatic — triggered by status changes, not manual sending.'),
                    t('guide.task5.step2', null, 'Check Notification log — see every message: recipient, event, channel (SMS/app), status.'),
                    t('guide.task5.step3', null, 'If failed → Retry button. System prevents duplicates even if you advance twice.'),
                    t('guide.task5.step4', null, 'Simulation mode? Provider connections enabled after template approval (owner portal).'),
                ]}
                next={t('guide.task5.next', null, 'Customer gets message in their own language (English/中文) based on their preference, not yours. WhatsApp follows after approval.')}
                faqs={[
                    { q: t('guide.task5.faq1.q', null, 'Why SMS + app?'), a: t('guide.task5.faq1.a', null, 'SMS is primary for Ghana (reliable). App is backup and for Chinese warehouse. Pilot has free SMS limit, then app-only until upgraded.') },
                    { q: t('guide.task5.faq2.q', null, 'What does “Need retry” mean?'), a: t('guide.task5.faq2.a', null, 'SMS provider failed or phone invalid. Check number, then retry. Monitor shows delivery rate.') },
                ]}
            />

            {/* Task 6: Billing */}
            <TaskCard
                icon={WalletCards}
                color="amber"
                kicker={t('guide.task6.kicker', null, 'Task 6 — Billing')}
                title={t('guide.task6.title', null, 'Manage billing & payment status')}
                scenario={t('guide.task6.scenario', null, 'Importer Ama has 5 packages grouped as one CBM charge. She asks “How much and how to pay?”')}
                steps={[
                    t('guide.task6.step1', null, 'Bills & consolidations — shows grouped packages charged as one (CBM).'),
                    t('guide.task6.step2', null, 'Confirm for billing → charge calculated from dimensions. Add notes if overridden.'),
                    t('guide.task6.step3', null, 'Send bill — customer gets bill SMS + in-app with amount, due date, Paystack link if enabled.'),
                    t('guide.task6.step4', null, 'Payment status: Unpaid → Part-paid → Paid. Record manual payment or Paystack auto-updates. Reminders follow until paid.'),
                ]}
                next={t('guide.task6.next', null, 'Both China and Ghana desks see same balance: charge, paid, outstanding. Ready for collection only after payment clear (if policy).')}
                faqs={[
                    { q: t('guide.task6.faq1.q', null, 'What is consolidation?'), a: t('guide.task6.faq1.a', null, 'Several packages of one importer grouped into single CBM charge. Saves cost vs per-carton. Shows as “:name · :count packages charged as one”.') },
                    { q: t('guide.task6.faq2.q', null, 'How to handle payment question?'), a: t('guide.task6.faq2.a', null, 'Check bill status, show charge breakdown (CBM × rate), confirm if payment recorded. If Paystack enabled, share payment link. Never promise platform fee — “No Spanhaul platform fee at launch”.') },
                ]}
            />

            {/* Task 7: Customer questions */}
            <TaskCard
                icon={CircleHelp}
                color="blue"
                kicker={t('guide.task7.kicker', null, 'Task 7 — Support')}
                title={t('guide.task7.title', null, 'Handle common customer questions')}
                scenario={t('guide.task7.scenario', null, 'Typical calls: “Where is my package?”, “Why not yet shipped?”, “How much to pay?”, “Can someone else collect?”')}
            >
                <div className="guide-qa-grid">
                    {[
                        { q: t('guide.qa.q1', null, '“Where is my package?”'), a: t('guide.qa.a1', null, 'Search tracking number → tell current status + next step + ETA from loading schedule. Copy tracking link and send via WhatsApp.') },
                        { q: t('guide.qa.q2', null, '“Why not yet shipped?”'), a: t('guide.qa.a2', null, 'Check if package is “Received & verified” but not in batch. Add to next shipment, or explain cargo cutoff missed — next cutoff date from Loading dates page.') },
                        { q: t('guide.qa.q3', null, '“Can someone else collect?”'), a: t('guide.qa.a3', null, 'Yes — share tracking link (read-only). Collector needs tracking number + importer code. No extra permission needed in system.') },
                        { q: t('guide.qa.q4', null, '“Tracking number not found”'), a: t('guide.qa.a4', null, 'Check if importer registered expected package. If not, register as unidentified with shipping mark. If supplier hasn’t shipped, explain supplier provides tracking, not forwarder.') },
                    ].map((item, i) => (
                        <div key={i} className="guide-qa-card">
                            <strong>{item.q}</strong>
                            <p>{item.a}</p>
                        </div>
                    ))}
                </div>
            </TaskCard>

            {/* Quick links */}
            <section className="panel guide-links">
                <h2>{t('guide.links.title', null, 'Quick links — where to do it')}</h2>
                <div className="guide-links-grid">
                    <Link href={route('receive.index')} className="guide-link-card"><ScanLine size={20} /><span><strong>{t('guide.links.receive', null, 'Fast receive')}</strong><small>{t('guide.links.receive_hint', null, 'Bulk paste + single verify')}</small></span></Link>
                    <Link href={route('packages.index')} className="guide-link-card"><Package size={20} /><span><strong>{t('guide.links.packages', null, 'Packages')}</strong><small>{t('guide.links.packages_hint', null, 'Search, filter, assign')}</small></span></Link>
                    <Link href={route('batches.index')} className="guide-link-card"><Plane size={20} /><span><strong>{t('guide.links.shipments', null, 'Shipments')}</strong><small>{t('guide.links.shipments_hint', null, 'Update status, advance')}</small></span></Link>
                    <Link href={route('customers.index')} className="guide-link-card"><Users size={20} /><span><strong>{t('guide.links.customers', null, 'Customers')}</strong><small>{t('guide.links.customers_hint', null, 'Directory, marks, PIN')}</small></span></Link>
                    <Link href={route('notifications.index')} className="guide-link-card"><Bell size={20} /><span><strong>{t('guide.links.notifications', null, 'Notifications')}</strong><small>{t('guide.links.notifications_hint', null, 'Delivery log, retry')}</small></span></Link>
                    <Link href={route('consolidations.index')} className="guide-link-card"><Boxes size={20} /><span><strong>{t('guide.links.bills', null, 'Bills & consolidations')}</strong><small>{t('guide.links.bills_hint', null, 'CBM, charges, payments')}</small></span></Link>
                </div>
            </section>
        </OperationsLayout>
    );
}
