import { Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { PublicFooter, PublicHeader, publicRoute } from '@/Components/PublicSite';
import { tu } from '@/Hooks/useI18n';

/* Shared shell for the legal pages so both read as part of the site
   rather than as loose documents. */
export default function LegalShell({ title, updated, children }) {
    const isPrivacy = title.toLowerCase().includes('privacy');
    const description = isPrivacy
        ? 'How Spanhaul and Techengy Solutions collect, use, protect and retain account, shipment and sales enquiry information.'
        : 'The terms governing access to and use of the Spanhaul freight operations platform and public shipment tracking service.';

    return (
        <div className="cb-site">
            <Head title={title}>
                <meta head-key="description" name="description" content={description} />
                <meta property="og:title" content={tu(":title | Spanhaul", { title: title })} />
                <meta property="og:description" content={description} />
                <meta property="og:type" content="website" />
                <meta property="og:image" content="https://track.techengysolutions.com/images/spanhaul-og.png" />
                <meta name="twitter:card" content="summary_large_image" />
                <link head-key="canonical" rel="canonical" href={publicRoute(isPrivacy ? 'marketing.privacy' : 'marketing.terms')} />
            </Head>
            <PublicHeader showNav={false} />

            <main id="main-content" className="cb-legal">
                <div className="cb-shell cb-legal-inner">
                    <Link className="cb-link cb-legal-back" href={publicRoute('tracking.home')}>
                        <ArrowLeft size={15} />{' '}{tu("Back to tracking")}{' '}</Link>

                    <span className="cb-eyebrow">{tu("Legal")}</span>
                    <h1 className="cb-h2 cb-legal-title">{title}</h1>
                    <p className="cb-legal-updated">{tu("Last updated")}{' '}{updated}</p>

                    <div className="cb-legal-body">{children}</div>
                </div>
            </main>

            <PublicFooter />
        </div>
    );
}

export function LegalSection({ heading, children }) {
    return (
        <section className="cb-legal-section">
            <h2>{heading}</h2>
            {children}
        </section>
    );
}
