import LanguageToggle from '@/Components/LanguageToggle';
import { Logo } from '@/Components/ProductUI';
import { Link } from '@inertiajs/react';
import { ShieldCheck } from 'lucide-react';

export default function GuestLayout({ children }) {
    const ownerPortal = typeof window !== 'undefined' && window.location.hostname.startsWith('control.');

    return (
        <main className="internal-guest-page">
            <section className="internal-guest-brand">
                <Link href="/" aria-label="Spanhaul portal home"><Logo /></Link>
                <div>
                    <span className="eyebrow">{ownerPortal ? 'SPANHAUL CONTROL' : 'CHINA–GHANA OPERATIONS'}</span>
                    <h2>{ownerPortal ? 'Secure owner access' : 'Secure staff access'}</h2>
                    <p>{ownerPortal
                        ? 'Protected access to platform-wide controls and support tools.'
                        : 'Protected access to your company’s operational workspace.'}</p>
                </div>
                <div className="internal-guest-foot">
                    <small><ShieldCheck size={15} /> Encrypted session · role-based access</small>
                    {/* Language first: a reader who cannot read the English sign-in
                        screen must not have to log in to change it. */}
                    <LanguageToggle className="app-lang-toggle internal-guest-lang" />
                </div>
            </section>
            <section className="internal-guest-content">
                <div className="internal-guest-mobile-logo"><Logo dark={false} /></div>
                <div className="internal-guest-card">{children}</div>
                <Link className="internal-guest-back" href="/login">Return to sign in</Link>
                <div className="internal-guest-lang-mobile">
                    <span>界面语言 / Interface language</span>
                    <LanguageToggle className="app-lang-toggle" />
                </div>
            </section>
        </main>
    );
}
