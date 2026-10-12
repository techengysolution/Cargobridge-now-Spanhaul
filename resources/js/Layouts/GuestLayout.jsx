import InstallAppButton from '@/Components/InstallAppButton';
import LanguageToggle from '@/Components/LanguageToggle';
import { Logo } from '@/Components/ProductUI';
import { Link } from '@inertiajs/react';
import { ShieldCheck } from 'lucide-react';
import { tu } from '@/Hooks/useI18n';

export default function GuestLayout({ children }) {
    const ownerPortal = typeof window !== 'undefined' && window.location.hostname.startsWith('control.');

    return (
        <main className="internal-guest-page">
            <section className="internal-guest-brand">
                <Link href="/" aria-label={tu("Spanhaul portal home")}><Logo /></Link>
                <div>
                    <span className="eyebrow">{ownerPortal ? tu("SPANHAUL CONTROL") : tu("CHINA–GHANA OPERATIONS")}</span>
                    <h2>{ownerPortal ? tu("Secure owner access") : tu("Secure staff access")}</h2>
                    <p>{ownerPortal
                        ? tu("Protected access to platform-wide controls and support tools.")
                        : tu("Protected access to your company’s operational workspace.")}</p>
                </div>
                <div className="internal-guest-foot">
                    <small><ShieldCheck size={15} />{' '}{tu("Encrypted session · role-based access")}</small>
                    {/* Language first: a reader who cannot read the English sign-in
                        screen must not have to log in to change it. */}
                    <LanguageToggle className="app-lang-toggle internal-guest-lang" />
                </div>
            </section>
            <section className="internal-guest-content">
                <div className="internal-guest-mobile-logo"><Logo dark={false} /></div>
                <div className="internal-guest-card">{children}</div>
                {/* The sign-in screen is where this portal's app points (its
                    manifest start_url), so the install offer belongs here — a
                    person who installs before signing in gets the app, not a
                    shortcut. It renders itself away on the marketing site and
                    inside the installed app. */}
                <div className="internal-guest-install"><InstallAppButton className="on-light" companyOnly /></div>
                <Link className="internal-guest-back" href="/login">{tu("Return to sign in")}</Link>
                <div className="internal-guest-lang-mobile">
                    <span>{tu("界面语言 / Interface language")}</span>
                    <LanguageToggle className="app-lang-toggle" />
                </div>
            </section>
        </main>
    );
}
