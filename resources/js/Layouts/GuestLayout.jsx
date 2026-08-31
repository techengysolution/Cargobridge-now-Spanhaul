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
                <small><ShieldCheck size={15} /> Encrypted session · role-based access</small>
            </section>
            <section className="internal-guest-content">
                <div className="internal-guest-mobile-logo"><Logo dark={false} /></div>
                <div className="internal-guest-card">{children}</div>
                <Link className="internal-guest-back" href="/login">Return to sign in</Link>
            </section>
        </main>
    );
}
