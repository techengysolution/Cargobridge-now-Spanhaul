import { Head, Link } from '@inertiajs/react';
import {
    ArrowRight,
    BellRing,
    CalendarClock,
    Check,
    Clock3,
    Container,
    FileText,
    Layers,
    MapPin,
    MessageCircle,
    PackageCheck,
    Palette,
    Plane,
    ScanLine,
    Search,
    ShieldCheck,
    Truck,
    Users,
    Warehouse,
} from 'lucide-react';
import { FaqList, RolloutGrid } from '@/Components/Marketing';
import {
    PublicFooter,
    PublicHeader,
    SectionHead,
    SupportCta,
    TrustBar,
    publicRoute,
    workflowReviewHref,
} from '@/Components/PublicSite';

/* ════════════════════════════════════════════════════════════════════
   Spanhaul — public marketing site.
   This replaces the stock Laravel scaffold page that shipped with the
   starter kit and was never wired to a route.
   ════════════════════════════════════════════════════════════════════ */

const STATS = [
    { value: '5', suffix: '', label: tu("receiving methods — scan, OCR, bulk paste, AI parse, offline") },
    { value: '7', suffix: '', label: tu("stage customs tracking, lodged to release") },
    { value: '1', suffix: '', label: tu("update per event, never a duplicate") },
];

const JOURNEY = [
    { key: 'expected', tag: 'Step 01', title: tu("Package expected"), body: tu("The customer registers what they are shipping and the courier tracking number."), state: 'done' },
    { key: 'received', tag: 'Step 02', title: tu("Received in China"), body: tu("Warehouse staff scan the number and record weight, dimensions and photos."), state: 'done' },
    { key: 'batch', tag: 'Step 03', title: tu("Assigned to a shipment"), body: tu("Cargo is grouped into an air or sea batch with a published loading date."), state: 'now' },
    { key: 'transit', tag: 'Step 04', title: tu("In transit to Ghana"), body: tu("A seven-stage customs record (lodged to release) and every stage change posts one clear importer update — never a duplicate."), state: 'todo' },
    { key: 'collect', tag: 'Step 05', title: tu("Ready for collection"), body: tu("The customer is told exactly when and where to collect in Ghana."), state: 'todo' },
];

const FEATURES = [
    {
        icon: Search, tone: 'gold', title: tu("Public tracking, no account needed"),
        body: tu("Anyone with a tracking number or package ID can follow a shipment from the China warehouse to collection in Ghana. Personal and internal details stay hidden."),
    },
    {
        icon: ShieldCheck, tone: 'teal', title: tu("Private importer access"),
        body: tu("Importers use their phone number or company-issued special ID plus a personal PIN. Knowing the phone number alone opens nothing."),
    },
    {
        icon: ScanLine, tone: 'blue', title: tu("Structured warehouse receiving"),
        body: tu("Scan a courier number, confirm the match, record weight and dimensions with photo evidence — one screen that keeps working when warehouse Wi-Fi drops, then syncs on reconnect."),
    },
    {
        icon: CalendarClock, tone: 'gold', title: tu("Loading schedules customers can see"),
        body: tu("Publish cutoff dates once and every affected customer is told their cargo deadline, with reminders before it closes."),
    },
    {
        icon: BellRing, tone: 'blue', title: tu("One update per event"),
        body: tu("Every importer sees a clean in-app update feed and gets an SMS the moment their status changes — WhatsApp joins as a third channel once the messaging channel is approved."),
    },
    {
        icon: Users, tone: 'ink', title: tu("Personalized shipping identity"),
        body: tu("Each importer gets a stable shipping mark and a copy-ready China warehouse address using the shipping company’s configured details."),
    },
    {
        icon: FileText, tone: 'gold', title: tu("Billing from the recorded proof"),
        body: tu("Bills build from the weights, CBM and photos your team records, with the exchange rate locked per bill — so importer balances and disputes rest on evidence, not chat threads."),
    },
    {
        icon: Palette, tone: 'ink', title: tu("Your brand, company-isolated"),
        body: tu("Run under your own company name, logo, accent colour and shipping prefix. Each agent gets a branded, company-isolated workspace and a private importer portal."),
    },
    {
        icon: Layers, tone: 'teal', title: tu("Group multi-supplier cargo"),
        body: tu("Group one importer’s boxes from many suppliers into one shipment — every carton keeps its tracking number, weight and audit history."),
    },
];

const LANES = [
    { from: 'Guangzhou', to: 'Accra', mode: 'Air freight', timing: 'Batch schedule', icon: Plane },
    { from: 'Yiwu', to: 'Tema', mode: 'Sea freight', timing: 'Batch schedule', icon: Container },
    { from: 'China warehouse', to: 'Ghana handover', mode: 'Consolidated cargo', timing: 'Live updates', icon: Truck },
];

const PORTALS = [
    {
        icon: PackageCheck, title: tu("For importers"),
        body: tu("One place for every shipment, with a private update feed and a public tracking link you can share."),
        points: ['Track by tracking number or package ID, no login', 'Sign in with phone or special ID + PIN', 'Register expected packages', 'Report a problem directly', 'See named-collector record and collection proof'],
        action: { label: tu("Track a package"), route: 'tracking.home' },
    },
    {
        icon: Warehouse, title: tu("For shipping companies"),
        body: tu("Run receiving, batches, loading schedules and importer communication from one staff portal."),
        points: ['Role-based China and Ghana teams', 'Batch and schedule publishing', 'Photo evidence on receipt', 'Bills and payment visibility', 'Named-collector and POD records'],
        action: { label: tu("Explore shipping-company tools"), route: 'marketing.companies' },
    },
];

const FAQ = [
    {
        question: 'Who is Spanhaul for?',
        answer: 'Spanhaul is bought and operated by China–Ghana shipping companies. Their importers use the tracking and private customer portals supplied as part of the platform.',
    },
    {
        question: 'Does Spanhaul move or clear cargo?',
        answer: 'No. Spanhaul is freight operations software. The shipping company remains responsible for the physical movement, customs decisions, published dates and customer service.',
    },
    {
        question: 'Can an importer see another customer’s goods?',
        answer: 'No. Private portal access is linked to the importer and company, while public tracking exposes only limited package journey information to someone holding the tracking number or package ID.',
    },
    {
        question: 'Does the website promise transit times?',
        answer: 'No. Shipping companies publish their actual batch loading and estimated arrival dates. Spanhaul displays what the operator records rather than inventing a generic guarantee.',
    },
    {
        question: 'How is Spanhaul priced?',
        answer: 'Pricing is tailored after reviewing package volume, staff workflow and rollout requirements. No unapproved public price or free-trial promise is implied.',
    },
    {
        question: 'Do we need online payments or WhatsApp to start?',
        answer: 'No. Core freight operations and importer portal updates work independently. Online checkout is enabled company by company once the settlement account is configured, while automatic WhatsApp updates stay in preparation until the channel is approved and end-to-end production testing is complete.',
    },
    {
        question: 'Does Spanhaul replace every tool on day one?',
        answer: 'Not necessarily. A workflow review identifies where Spanhaul becomes the operating record and which current practices should stay during a controlled rollout. No unsupported integration is promised.',
    },
    {
        question: 'Does it work offline in the warehouse?',
        answer: 'Yes. Receiving keeps capturing logs and photos when warehouse Wi-Fi drops, then syncs and resolves any conflicts once you reconnect.',
    },
    {
        question: 'Can we run it under our own brand?',
        answer: 'Yes. Each company runs from its own company-isolated workspace with its own name, logo, accent colour and shipping prefix, plus a private importer portal under that brand.',
    },
];

/** Decorative great-circle arc used behind the hero card. */
function RouteArc() {
    return (
        <svg className="cb-route-arc" viewBox="0 0 460 420" fill="none" aria-hidden="true" focusable="false">
            <defs>
                <linearGradient id="cbArc" x1="0" y1="0" x2="1" y2="0">
                    <stop offset="0%" stopColor="#F2B33D" stopOpacity=".15" />
                    <stop offset="45%" stopColor="#F2B33D" stopOpacity=".85" />
                    <stop offset="100%" stopColor="#12b98c" stopOpacity=".25" />
                </linearGradient>
            </defs>
            <path
                d="M18 336C96 300 128 132 232 96c104-36 152 62 210 26"
                stroke="url(#cbArc)"
                strokeWidth="1.6"
                strokeDasharray="5 7"
                strokeLinecap="round"
            />
            <circle cx="18" cy="336" r="5" fill="#F2B33D" />
            <circle cx="18" cy="336" r="11" stroke="#F2B33D" strokeOpacity=".35" />
            <circle cx="442" cy="122" r="5" fill="#12b98c" />
            <circle cx="442" cy="122" r="11" stroke="#12b98c" strokeOpacity=".35" />
            <circle cx="232" cy="96" r="3.5" fill="#fff" fillOpacity=".55" />
        </svg>
    );
}

/** The animated shipment card in the hero — pure CSS/SVG, no image assets. */
function HeroShipmentCard() {
    return (
        <div className="cb-shipment-card">
            <div className="cb-shipment-card-head">
                <div>
                    <small>{tu("Journey preview")}</small>
                    <strong>{tu("CGH-260831-001")}</strong>
                </div>
                <span className="cb-chip cb-chip-live"><span className="dot" /> {tu("In transit")}</span>
            </div>

            <div className="cb-progress">
                <div className="cb-progress-track"><div className="cb-progress-fill" /></div>
                <div className="cb-progress-meta">
                    <span>Guangzhou <strong>→</strong> Accra</span>
                    <span>ETA <strong>{tu("08 Sep")}</strong></span>
                </div>
            </div>

            <div className="cb-legs">
                <div className="cb-leg done">
                    <span className="cb-leg-icon"><Check size={15} /></span>
                    <div><strong>{tu("Received & verified")}</strong><small>{tu("Guangzhou warehouse")}</small></div>
                    <time>{tu("18 Aug")}</time>
                </div>
                <div className="cb-leg done">
                    <span className="cb-leg-icon"><Check size={15} /></span>
                    <div><strong>{tu("Assigned to batch")}</strong><small>{tu("Air · GZ-ACC-118")}</small></div>
                    <time>{tu("22 Aug")}</time>
                </div>
                <div className="cb-leg now">
                    <span className="cb-leg-icon"><Plane size={15} /></span>
                    <div><strong>{tu("Departed China")}</strong><small>{tu("Customs cleared")}</small></div>
                    <time>{tu("Now")}</time>
                </div>
                <div className="cb-leg">
                    <span className="cb-leg-icon"><MapPin size={15} /></span>
                    <div><strong>{tu("Arrived Ghana")}</strong><small>{tu("Kotoka handling")}</small></div>
                    <time>{tu("Pending")}</time>
                </div>
            </div>
        </div>
    );
}
import { tu } from '@/Hooks/useI18n';

export default function Welcome() {
    return (
        <div className="cb-site">
            <Head>
                <title>{tu("Spanhaul — China–Ghana freight operations software")}</title>
                <meta head-key="description" name="description" content="Spanhaul gives China–Ghana shipping companies one clear operating record for warehouse receiving, consolidations, importer tracking, bills and updates." />
                <meta property="og:title" content="Spanhaul — China–Ghana freight operations software" />
                <meta property="og:description" content="One operating record for China and Ghana freight teams, with a private shipment portal for every importer." />
                <meta property="og:type" content="website" />
                <meta property="og:url" content={publicRoute('marketing.home')} />
                <meta property="og:image" content={`${publicRoute('marketing.home').replace(/\/$/, '')}/images/spanhaul-og.png`} />
                <meta property="og:image:width" content="1200" />
                <meta property="og:image:height" content="630" />
                <meta property="og:image:alt" content="Spanhaul — China to Ghana shipment visibility" />
                <meta name="twitter:card" content="summary_large_image" />
                <meta name="twitter:image" content={`${publicRoute('marketing.home').replace(/\/$/, '')}/images/spanhaul-og.png`} />
                <link head-key="canonical" rel="canonical" href={publicRoute('marketing.home')} />
                <script type="application/ld+json">{JSON.stringify({
                    '@context': 'https://schema.org',
                    '@type': 'SoftwareApplication',
                    name: 'Spanhaul',
                    applicationCategory: 'BusinessApplication',
                    operatingSystem: 'Web',
                    description: tu("Freight operations software for China–Ghana shipping companies."),
                    url: publicRoute('marketing.home'),
                    provider: { '@type': 'Organization', name: 'Techengy Solutions', address: { '@type': 'PostalAddress', addressLocality: 'Accra', addressCountry: 'GH' } },
                })}</script>
            </Head>

            {/* The marketing page also serves shipping companies, so this is the
                one public surface that signposts the staff portal. */}
            <PublicHeader active="marketing.about" showStaffLink marketing />

            <main id="main-content">
            {/* ── Hero ─────────────────────────────────────────────── */}
            <section className="cb-hero" id="track">
                <div className="cb-shell cb-hero-grid">
                    <div className="cb-hero-copy">
                        <span className="cb-hero-badge"><span className="dot" />{' '}{tu("Freight operations software · China → Ghana")}</span>

                        <h1 className="cb-h1">{tu("Every shipment.")}<br />
                            <span className="cb-mark">{tu("One clear record.")}</span>
                        </h1>

                        <p className="cb-lead"> {tu("Spanhaul connects China warehouse receiving, air and sea consolidations, Ghana operations, importer visibility and billing—without the spreadsheet handoffs and scattered update threads.")} </p>

                        <div className="cb-hero-actions">
                            <Link className="cb-btn cb-btn-gold cb-btn-lg" href={workflowReviewHref('about-hero')}>{tu("Book a workflow review")}{' '}<ArrowRight size={17} />
                            </Link>
                            <Link className="cb-btn cb-btn-ghost-dark cb-btn-lg" href={publicRoute('marketing.companies')}>{tu("See it for shipping companies")}{' '}</Link>
                        </div>
                        <p className="cb-hero-importer-path">{tu("Looking for your cargo?")}{' '}<Link href={publicRoute('tracking.home')}>{tu("Track a package")}</Link> or <Link href={publicRoute('customer.login')}>{tu("open your importer portal")}</Link>.</p>

                        <div className="cb-hero-stats">
                            {STATS.map(stat => (
                                <div className="cb-hero-stat" key={stat.label}>
                                    <strong>{stat.value}<em>{stat.suffix}</em></strong>
                                    <span>{tu(stat.label)}</span>
                                </div>
                            ))}
                        </div>
                    </div>

                    <div className="cb-hero-visual">
                        <RouteArc />
                        <HeroShipmentCard />
                        <span className="cb-float-chip cb-float-chip-a">
                            <MessageCircle size={15} /> <span>{tu("Importer update")}{' '}<b>{tu("ready in-app")}</b></span>
                        </span>
                        <span className="cb-float-chip cb-float-chip-b">
                            <ShieldCheck size={15} /> <span>{tu("WhatsApp updates")}{' '}<b>{tu("coming soon")}</b></span>
                        </span>
                    </div>
                </div>
            </section>

            <TrustBar />

            {/* ── How it works ─────────────────────────────────────── */}
            <section className="cb-section cb-on-paper" id="how">
                <div className="cb-shell">
                    <SectionHead
                        eyebrow={tu("The journey")}
                        title={tu("From a courier number in China to collection in Ghana")}
                        lead="Every package moves through the same five stages. Staff record each one, and the importer’s private timeline reflects the confirmed event once."
                    />
                    <div className="cb-journey">
                        {JOURNEY.map(step => (
                            <div className={`cb-journey-step ${step.state}`} key={step.key}>
                                <span className="cb-journey-node">
                                    {step.state === 'done' ? <Check size={14} /> : <Clock3 size={14} />}
                                </span>
                                <div>
                                    <small>{step.tag}</small>
                                    <h4>{tu(step.title)}</h4>
                                    <p>{tu(step.body)}</p>
                                </div>
                            </div>
                        ))}
                    </div>
                </div>
            </section>

            {/* ── Features ─────────────────────────────────────────── */}
            <section className="cb-section cb-on-white" id="features">
                <div className="cb-shell">
                    <SectionHead
                        eyebrow={tu("What you get")}
                        title={tu("Built around the way China–Ghana cargo actually moves")}
                        lead="No spreadsheets, no group-chat updates, no “call us and we’ll check”. Just one record of truth that customers can read themselves."
                        center
                    />
                    <div className="cb-card-grid">
                        {FEATURES.map(({ icon: Icon, tone, title, body }) => (
                            <article className="cb-card" key={title}>
                                <span className={`cb-card-icon ${tone}`}><Icon size={22} /></span>
                                <h3>{title}</h3>
                                <p>{body}</p>
                            </article>
                        ))}
                    </div>
                </div>
            </section>

            {/* ── Routes ───────────────────────────────────────────── */}
            <section className="cb-section cb-on-paper" id="routes">
                <div className="cb-shell cb-lanes">
                    <div className="cb-col" style={{ gap: 18 }}>
                        <SectionHead
                            eyebrow={tu("Routes")}
                            title={tu("The lanes your customers ship on")}
                            lead="Shipping companies publish the real loading and arrival estimate for each batch. Spanhaul shows the dates they record instead of promising a generic transit time."
                        />
                        <Link className="cb-link" href={publicRoute('customer.login')}>{tu("View my loading dates")}{' '}<ArrowRight size={16} />
                        </Link>
                    </div>

                    <div className="cb-lane-list">
                        {LANES.map(({ from, to, mode, timing, icon: Icon }) => (
                            <div className="cb-lane" key={`${from}-${to}-${mode}`}>
                                <div className="cb-lane-route">
                                    <Icon size={20} />
                                    <div>
                                        <strong>{from} → {to}</strong>
                                        <span>{mode}</span>
                                    </div>
                                </div>
                                <div className="cb-lane-meta">
                                    <strong>{timing}</strong>
                                    <span>{tu("Timing")}</span>
                                </div>
                            </div>
                        ))}
                    </div>
                </div>
            </section>

            {/* ── Portals ──────────────────────────────────────────── */}
            <section className="cb-section cb-on-white">
                <div className="cb-shell">
                    <SectionHead
                        eyebrow={tu("Two doors in")}
                        title={tu("One platform, built for both sides of the shipment")}
                        center
                    />
                    <div className="cb-card-grid cb-card-grid-2">
                        {PORTALS.map(({ icon: Icon, title, body, points, action }) => (
                            <article className="cb-card" key={title}>
                                <span className="cb-card-icon gold"><Icon size={22} /></span>
                                <h3>{title}</h3>
                                <p>{body}</p>
                                <ul>
                                    {points.map(point => (
                                        <li key={point}><Check size={15} /> {point}</li>
                                    ))}
                                </ul>
                                <div style={{ marginTop: 20 }}>
                                    <Link className="cb-btn cb-btn-ghost-light cb-btn-sm" href={publicRoute(action.route)}>
                                        {tu(action.label)} <ArrowRight size={15} />
                                    </Link>
                                </div>
                            </article>
                        ))}
                    </div>
                </div>
            </section>

            <section className="cb-section cb-on-paper">
                <div className="cb-shell">
                    <SectionHead
                        eyebrow={tu("Built-in separation")}
                        title={tu("Public visibility stays useful. Private operations stay private.")}
                        lead="The product exposes only what each audience needs, with company boundaries and role permissions applied throughout the operating workflow."
                        center
                    />
                    <div className="cb-privacy-layer-grid">
                        <article>
                            <span>{tu("Public layer")}</span>
                            <h3>{tu("Package journey only")}</h3>
                            <p>{tu("A holder of a tracking number or package ID can see limited shipment stages—not customer contact details, bills or internal evidence.")}</p>
                        </article>
                        <article>
                            <span>{tu("Importer layer")}</span>
                            <h3>{tu("That importer’s own records")}</h3>
                            <p>{tu("Phone or special ID plus a private PIN opens linked packages, warehouse details, bills and problem reporting.")}</p>
                        </article>
                        <article>
                            <span>{tu("Company layer")}</span>
                            <h3>{tu("Role-scoped operations")}</h3>
                            <p>{tu("Administrators, China receiving and Ghana operations work inside their own shipping company’s records and permissions — in English and Chinese, on one live record.")}</p>
                        </article>
                    </div>
                </div>
            </section>

            <section className="cb-section cb-on-white">
                <div className="cb-shell">
                    <SectionHead
                        eyebrow={tu("Transparent rollout")}
                        title={tu("Available now, controlled activation, and coming soon.")}
                        lead="Core operations are kept distinct from payment and messaging integrations so the website never presents an approval or production test that has not happened."
                        center
                    />
                    <RolloutGrid compact />
                </div>
            </section>

            <section className="cb-section cb-on-paper" id="faq">
                <div className="cb-shell cb-narrow">
                    <SectionHead
                        eyebrow={tu("Frequently asked questions")}
                        title={tu("Clear answers before you take the next step.")}
                        lead="Spanhaul separates the software from the physical freight service and is explicit about launch-state integrations."
                        center
                    />
                    <FaqList items={FAQ} />
                </div>
            </section>

            <SupportCta marketing />
            </main>
            <PublicFooter showStaffLink marketing />
            <Link className="cb-mobile-sales-cta" href={workflowReviewHref('mobile-sticky-cta')}>{tu("Book a 30-minute workflow review")}</Link>
        </div>
    );
}
