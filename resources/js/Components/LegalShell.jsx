import { Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { PublicFooter, PublicHeader, publicRoute } from '@/Components/PublicSite';

/* Shared shell for the legal pages so both read as part of the site
   rather than as loose documents. */
export default function LegalShell({ title, updated, children }) {
    return (
        <div className="cb-site">
            <Head title={title} />
            <PublicHeader showNav={false} />

            <main className="cb-legal">
                <div className="cb-shell cb-legal-inner">
                    <Link className="cb-link cb-legal-back" href={publicRoute('tracking.home')}>
                        <ArrowLeft size={15} /> Back to tracking
                    </Link>

                    <span className="cb-eyebrow">Legal</span>
                    <h1 className="cb-h2 cb-legal-title">{title}</h1>
                    <p className="cb-legal-updated">Last updated {updated}</p>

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
