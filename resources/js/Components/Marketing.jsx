import { PublicFooter, PublicHeader, publicRoute } from '@/Components/PublicSite';
import { Head } from '@inertiajs/react';
import { Check, ChevronDown } from 'lucide-react';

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
                <meta property="og:title" content={`${title} | Spanhaul`} />
                <meta property="og:description" content={description} />
                <meta property="og:type" content="website" />
                <meta property="og:url" content={canonical} />
                <meta name="twitter:card" content="summary" />
                <link head-key="canonical" rel="canonical" href={canonical} />
                <script type="application/ld+json">{JSON.stringify(structuredData)}</script>
            </Head>
            <PublicHeader active={active} showStaffLink marketing />
            <main>{children}</main>
            <PublicFooter showStaffLink marketing />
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

export function FaqList({ items }) {
    return (
        <div className="cb-faq-list">
            {items.map(({ question, answer }) => (
                <details className="cb-faq" key={question}>
                    <summary>{question}<ChevronDown size={18} aria-hidden="true" /></summary>
                    <div><p>{answer}</p></div>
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
