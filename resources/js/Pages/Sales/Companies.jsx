import { CheckList, FaqList, MarketingPage, PageHero, RolloutGrid } from '@/Components/Marketing';
import { SectionHead, SupportCta, publicRoute, workflowReviewHref } from '@/Components/PublicSite';
import { Link } from '@inertiajs/react';
import {
    ArrowRight, Boxes, Building2, ClipboardCheck,
    LockKeyhole, MapPin, PackageCheck, Ship, Users,
} from 'lucide-react';

const PROOF = [
    { src: '/images/screens/01-staff-dashboard.jpg', caption: tu("Staff dashboard — receiving, batches and updates on one operating record") },
    { src: '/images/screens/03-staff-packages.jpg', caption: tu("Packages — every carton keeps its tracking number, weight and history") },
    { src: '/images/screens/07-staff-loading-schedules.jpg', caption: tu("Loading schedules — published once, every importer told their deadline") },
];

const outcomes = [
    {
        icon: ClipboardCheck,
        title: tu("Replace handoff guesswork"),
        body: tu("China receipt, consolidation, departure, Ghana arrival and collection stay on one ordered record instead of scattered chats."),
    },
    {
        icon: Users,
        title: tu("Give each team the right view"),
        body: tu("Administrators, China warehouse staff and Ghana operations get role-specific workspaces without crossing company boundaries."),
    },
    {
        icon: PackageCheck,
        title: tu("Make importer updates self-service"),
        body: tu("Every importer gets a private portal for their packages, loading schedule, bills and problem reports."),
    },
];

const workflowStages = [
    { number: '01', title: tu("Expected package"), body: tu("The importer registers a courier reference before it reaches the China warehouse.") },
    { number: '02', title: tu("China verification"), body: tu("The warehouse confirms physical receipt, measurements, evidence and discrepancies.") },
    { number: '03', title: tu("Shipment assignment"), body: tu("Verified cargo is assigned to an air or sea consolidation and loading plan.") },
    { number: '04', title: tu("Transit visibility"), body: tu("Departure and movement updates stay connected to the same package record.") },
    { number: '05', title: tu("Ghana handover"), body: tu("Arrival, importer billing, release and collection complete the operating history.") },
];

const preArrivalChecks = [
    'Every package has an importer, shipping mark and courier reference',
    'Weights, dimensions, quantities, photos and discrepancies are reviewed',
    'Packages are assigned to the correct air or sea consolidation',
    'Loading, departure and arrival milestones have named owners',
    'Confirmed importer bills and payment status are visible to Ghana operations',
];

const faq = [
    {
        question: 'Is Spanhaul a freight forwarder?',
        answer: 'No. Spanhaul is operating software for independent shipping companies. Your company keeps its customer relationships, operational decisions and freight services.',
    },
    {
        question: 'Can staff from another shipping company see our records?',
        answer: 'No. Company data is separated throughout the platform, and staff access is limited by both company and role.',
    },
    {
        question: 'Does it support both air and sea freight?',
        answer: 'Yes. Packages and consolidations can be managed as air or sea freight, with separate loading schedules and milestone histories.',
    },
    {
        question: 'How do importers join?',
        answer: 'A staff member shares a company-specific invitation link. The importer registers and receives a stable shipping mark plus a personalized China warehouse address to copy.',
    },
    {
        question: 'Are WhatsApp updates already automatic?',
        answer: 'The notification workflow and launch controls are built, but automatic WhatsApp delivery is marked coming soon until provider approval and a genuine end-to-end activation test are complete. In-portal updates remain available.',
    },
    {
        question: 'Can you quote before we commit?',
        answer: 'Yes. Pricing is tailored to your operation. A demo conversation covers volume, team roles, setup and the customer experience before a commercial proposal is made.',
    },
];

function WorkflowCard() {
    const rows = [
        ['Courier reference received', 'Expected'],
        ['China warehouse checked', 'Verified'],
        ['Assigned to sea consolidation', 'Loaded'],
        ['Importer timeline updated', 'Visible'],
    ];

    return (
        <div className="cb-ops-card" aria-label={tu("Example operating workflow")}>
            <div className="cb-ops-top">
                <span><Boxes size={17} /> {tu("Cargo workflow")}</span>
                <small>{tu("One live record")}</small>
            </div>
            <div className="cb-ops-package">
                <div><strong>{tu("SPH-AK-1042")}</strong><span>{tu("Personalized shipping mark")}</span></div>
                <Ship size={22} />
            </div>
            <div className="cb-ops-rows">
                {rows.map(([label, status], index) => (
                    <div className="cb-ops-row" key={label}>
                        <span className={`cb-ops-dot ${index < 3 ? 'done' : ''}`} />
                        <span>{label}</span>
                        <b>{status}</b>
                    </div>
                ))}
            </div>
        </div>
    );
}
import { tu } from '@/Hooks/useI18n';

export default function Companies() {
    return (
        <MarketingPage
            active="marketing.companies"
            title={tu("Freight operations software for China–Ghana shipping companies")}
            description={tu("Spanhaul gives China and Ghana freight teams one operating record, role-based workspaces and a private shipment portal for every importer.")}
            routeName="marketing.companies"
        >
            <PageHero
                eyebrow={<><Building2 size={14} />{' '}{tu("For shipping companies")}</>}
                title={tu("Run China–Ghana freight without the")}
                highlight="dark moments."
                lead="Spanhaul is the operating record for China warehouse receipt, consolidation, Ghana operations, importer visibility and billing — one place where nothing goes dark, and no one has to call to find out."
                actions={(
                    <>
                        <Link className="cb-btn cb-btn-gold" href={workflowReviewHref('shipping-companies-hero')}>{tu("Walk through how it fits your operation")}{' '}<ArrowRight size={17} /></Link>
                        <Link className="cb-btn cb-btn-ghost-dark" href={publicRoute('marketing.pricing')}>{tu("How pricing works")}</Link>
                        <small className="cb-hero-microcopy">{tu("For shipping-company operators—not consumer freight quotes.")}</small>
                    </>
                )}
                aside={<WorkflowCard />}
            />

            <section className="cb-proof-strip" aria-label={tu("Spanhaul platform scope")}>
                <div className="cb-shell cb-proof-grid">
                    <div><strong>{tu("China ↔ Ghana")}</strong><span>{tu("Purpose-built lane workflow")}</span></div>
                    <div><strong>{tu("3 workspaces")}</strong><span>{tu("Admin, China and Ghana roles")}</span></div>
                    <div><strong>{tu("One portal")}</strong><span>{tu("Private importer visibility")}</span></div>
                    <div><strong>{tu("Your company")}</strong><span>{tu("Isolated records and branding")}</span></div>
                </div>
            </section>

            <section className="cb-section cb-on-paper">
                <div className="cb-shell">
                    <SectionHead
                        eyebrow={tu("Operational outcomes")}
                        title={tu("Clearer operations for staff. A visible journey for importers.")}
                        lead="Spanhaul keeps each physical freight event connected to the people who need to act on it or see it."
                    />
                    <div className="cb-card-grid">
                        {outcomes.map(({ icon: Icon, title, body }) => (
                            <article className="cb-card" key={title}>
                                <div className="cb-card-icon"><Icon size={22} /></div>
                                <h3>{title}</h3>
                                <p>{body}</p>
                            </article>
                        ))}
                    </div>
                </div>
            </section>

            <section className="cb-section cb-on-white" id="proof">
                <div className="cb-shell">
                    <SectionHead
                        eyebrow={tu("The operating record")}
                        title={tu("This is what clarity looks like")}
                        lead={tu("Not a stock mockup. These are the actual screens your teams use — one record, readable from the warehouse floor to the importer's phone.")}
                        center
                    />
                    <div className="cb-proof-grid">
                        {PROOF.map((shot, i) => (
                            <figure className="cb-proof-card" key={shot.src}>
                                <div className="cb-proof-frame">
                                    <img src={shot.src} alt={tu(shot.caption)} loading={i === 0 ? 'eager' : 'lazy'} width="1280" height="720" />
                                    <span className="cb-proof-badge"><Boxes size={13} /> {tu("Live product")}</span>
                                </div>
                                <figcaption>{tu(shot.caption)}</figcaption>
                            </figure>
                        ))}
                    </div>
                </div>
            </section>

            <section className="cb-section cb-on-white">
                <div className="cb-shell cb-before-after">
                    <div>
                        <SectionHead
                            eyebrow={tu("One source of truth")}
                            title={tu("Replace memory and message threads with one operating record.")}
                            lead="The platform does not replace operational judgement. It gives every handoff an explicit owner, state and history."
                        />
                        <div className="cb-compare-grid">
                            <article className="cb-compare-card before">
                                <span>{tu("Before")}</span>
                                <h3>{tu("Teams piece the record together")}</h3>
                                <ul>
                                    <li>{tu("Warehouse receipts sit in chat threads")}</li>
                                    <li>{tu("Loading sheets diverge from package records")}</li>
                                    <li>{tu("Importers ask staff for every update")}</li>
                                    <li>{tu("Payment status is hard to see across teams")}</li>
                                </ul>
                            </article>
                            <article className="cb-compare-card after">
                                <span>{tu("With Spanhaul")}</span>
                                <h3>{tu("The shipment record carries the history")}</h3>
                                <CheckList items={[
                                    tu("Receipt evidence and discrepancies stay attached"),
                                    tu("Packages are assigned to named consolidations"),
                                    tu("Confirmed events reach the importer portal"),
                                    tu("China and Ghana teams can see bill status"),
                                ]} />
                            </article>
                        </div>
                    </div>
                </div>
            </section>

            <section className="cb-section cb-on-paper" id="workflow">
                <div className="cb-shell">
                    <SectionHead
                        eyebrow={tu("One five-stage operating record")}
                        title={tu("From expected package to Ghana handover.")}
                        lead="Each stage carries forward the same package identity, evidence and history, so handoffs do not depend on reconstructing a message thread."
                        center
                    />
                    <ol className="cb-workflow-stage-grid">
                        {workflowStages.map(({ number, title, body }) => (
                            <li key={number}>
                                <span>{number}</span>
                                <h3>{title}</h3>
                                <p>{body}</p>
                            </li>
                        ))}
                    </ol>
                </div>
            </section>

            <section className="cb-section cb-on-white">
                <div className="cb-shell">
                    <SectionHead
                        eyebrow={tu("Role-based workflow")}
                        title={tu("Each team sees the work in front of them.")}
                        lead="Permissions are designed around the real handoff from customer administration to China receiving and Ghana release."
                        center
                    />
                    <div className="cb-role-grid">
                        {[
                            { icon: Building2, role: 'Company administrators', text: tu("Invite importers, manage staff, configure warehouse details, review operations and manage billing.") },
                            { icon: PackageCheck, role: 'China warehouse', text: tu("Find expected packages, verify physical receipt, record evidence or discrepancies, and prepare loading.") },
                            { icon: MapPin, role: 'Ghana operations', text: tu("Follow inbound consolidations, record customs and arrival milestones, manage bills, release and collection.") },
                            { icon: LockKeyhole, role: 'Importers', text: tu("Track only their own cargo, copy their personal warehouse address, review bills and report a problem privately.") },
                        ].map(({ icon: Icon, role, text }) => (
                            <article className="cb-role-card" key={role}>
                                <Icon size={22} />
                                <h3>{role}</h3>
                                <p>{text}</p>
                            </article>
                        ))}
                    </div>
                </div>
            </section>

            <section className="cb-section cb-on-paper">
                <div className="cb-shell cb-prearrival-grid">
                    <div>
                        <SectionHead
                            eyebrow={tu("Pre-arrival controls")}
                            title={tu("Ghana operations receive a complete handoff before the cargo lands.")}
                            lead="A practical review surface makes missing ownership, evidence, assignment or billing information visible while the team can still act."
                        />
                        <CheckList items={preArrivalChecks} />
                    </div>
                    <aside className="cb-prearrival-card">
                        <span>{tu("Shipment readiness")}</span>
                        <strong>{tu("Five checks on one operating record")}</strong>
                        <p>{tu("Teams still make the freight decisions. Spanhaul makes the evidence, ownership and next action easier to verify.")}</p>
                        <Link className="cb-link" href={workflowReviewHref('pre-arrival-checklist')}>{tu("Map this to your process")}{' '}<ArrowRight size={16} /></Link>
                    </aside>
                </div>
            </section>

            <section className="cb-section cb-on-white">
                <div className="cb-shell">
                    <SectionHead
                        eyebrow={tu("Transparent rollout")}
                        title={tu("What is available today, and what remains gated")}
                        lead="Payments and automatic messaging are presented separately from the core product, with no live claim before provider setup and end-to-end acceptance."
                        center
                    />
                    <RolloutGrid />
                    <div className="cb-section-action">
                        <Link className="cb-link" href={workflowReviewHref('rollout-plan')}>{tu("Discuss your rollout plan")}{' '}<ArrowRight size={16} /></Link>
                    </div>
                </div>
            </section>

            <section className="cb-section cb-on-paper" id="faq">
                <div className="cb-shell cb-narrow">
                    <SectionHead eyebrow={tu("Questions, answered")} title={tu("What shipping companies ask before a demo.")} center />
                    <FaqList items={faq} />
                </div>
            </section>

            <SupportCta marketing />
        </MarketingPage>
    );
}
