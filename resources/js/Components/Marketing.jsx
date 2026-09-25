import { PublicFooter, PublicHeader, publicRoute, workflowReviewHref } from '@/Components/PublicSite';
import { Head, Link } from '@inertiajs/react';
import { Check, CheckCircle2, ChevronDown, LockKeyhole, MessageCircle } from 'lucide-react';
import { tu } from '@/Hooks/useI18n';

export function MarketingPage({ children, active, title, description, routeName, schema = null }) {
    const canonical = publicRoute(routeName);
    const structuredData = schema || {
        '@context': 'https://schema.org',
        '@type': 'SoftwareApplication',
        name: 'Spanhaul',
        applicationCategory: 'BusinessApplication',
        operatingSystem: 'Web',
        description,
        url: canonical,
        provider: {
            '@type': 'Organization',
            name: 'Techengy Solutions',
            address: {
                '@type': 'PostalAddress',
                addressLocality: 'Accra',
                addressRegion: 'Greater Accra',
                addressCountry: 'GH',
            },
        },
    };

    return (
        <div className="cb-site">
            <Head title={title}>
                <meta head-key="description" name="description" content={description} />
                <meta property="og:title" content={tu(":title | Spanhaul", { title: title })} />
                <meta property="og:description" content={description} />
                <meta property="og:type" content="website" />
                <meta property="og:url" content={canonical} />
                <meta property="og:image" content="https://track.techengysolutions.com/images/spanhaul-og.png" />
                <meta property="og:image:width" content="1200" />
                <meta property="og:image:height" content="630" />
                <meta property="og:image:alt" content="Spanhaul — China to Ghana shipment visibility" />
                <meta name="twitter:card" content="summary_large_image" />
                <meta name="twitter:image" content="https://track.techengysolutions.com/images/spanhaul-og.png" />
                <link head-key="canonical" rel="canonical" href={canonical} />
                <script type="application/ld+json">{JSON.stringify(structuredData)}</script>
            </Head>
            <PublicHeader active={active} showStaffLink marketing />
            <main id="main-content">{children}</main>
            <PublicFooter showStaffLink marketing />
            {routeName !== 'marketing.contact' && (
                <Link className="cb-mobile-sales-cta" href={workflowReviewHref('mobile-sticky-cta')}>{tu("Book a 30-minute workflow review")}{' '}</Link>
            )}
        </div>
    );
}

export function CheckList({ items, dark = false }) {
    return (
        <ul className={`cb-check-list ${dark ? 'dark' : ''}`}>
            {items.map(item => (
                <li key={item}><Check size={17} aria-hidden="true" /><span>{item}</span></li>
            ))}
        </ul>
    );
}

const ROLLOUT_GROUPS = [
    {
        tone: 'available',
        icon: CheckCircle2,
        label: tu("Available now"),
        title: tu("Core operations"),
        items: [
            'Expected-package registration and warehouse receiving',
            'China–Ghana shipment stages and importer tracking',
            'Company-isolated roles, records and exports',
            'Confirmed importer bills and shared payment status',
        ],
    },
    {
        tone: 'controlled',
        icon: LockKeyhole,
        label: tu("Controlled activation"),
        title: tu("Instant online payment"),
        items: [
            'Enabled only after the shipping company subaccount is configured',
            'Payments settle to the named shipping company',
            'No Spanhaul platform fee is deducted at launch',
        ],
    },
    {
        tone: 'controlled',
        icon: MessageCircle,
        label: tu("Gated launch"),
        title: tu("Automatic WhatsApp updates"),
        items: [
            'SMS and the portal already deliver every update to every importer',
            'WhatsApp layers on top the moment Meta approves the templates',
            'Activated only after an end-to-end production test succeeds',
        ],
    },
];

export function RolloutGrid({ compact = false }) {
    return (
        <div className={`cb-rollout-grid ${compact ? 'compact' : ''}`} aria-label={tu("Spanhaul product rollout status")}>
            {ROLLOUT_GROUPS.map(({ tone, icon: Icon, label, title, items }) => (
                <article className={`cb-rollout-card ${tone}`} key={label}>
                    <span className="cb-rollout-label"><Icon size={16} aria-hidden="true" />{label}</span>
                    <h3>{title}</h3>
                    <ul>
                        {items.map(item => <li key={item}><Check size={15} aria-hidden="true" />{item}</li>)}
                    </ul>
                </article>
            ))}
        </div>
    );
}

export function FaqList({ items }) {
    return (
        <div className="cb-faq-list">
            {items.map(({ question, answer }) => (
                /* The lists live at module scope, where tu() would freeze the
                   language at import time — translate at render instead. */
                <details className="cb-faq" key={question}>
                    <summary>{tu(question)}<ChevronDown size={18} aria-hidden="true" /></summary>
                    <div><p>{tu(answer)}</p></div>
                </details>
            ))}
        </div>
    );
}

export function PageHero({ eyebrow, title, highlight, lead, actions, aside }) {
    return (
        <section className="cb-sales-hero cb-on-dark">
            <div className="cb-shell cb-sales-hero-grid">
                <div className="cb-col cb-sales-hero-copy">
                    <span className="cb-eyebrow cb-eyebrow-on-dark">{eyebrow}</span>
                    <h1 className="cb-h1">{title} {highlight && <span className="cb-mark">{highlight}</span>}</h1>
                    <p className="cb-lead">{lead}</p>
                    {actions && <div className="cb-hero-actions">{actions}</div>}
                </div>
                {aside && <div className="cb-sales-hero-aside">{aside}</div>}
            </div>
        </section>
    );
}
