import { Link } from '@inertiajs/react';
import {
    ArrowRight,
    Building2,
    Globe2,
    Headphones,
    Lock,
    Menu,
    PackageCheck,
    Plane,
    Route,
    ShieldCheck,
    Ship,
    X,
} from 'lucide-react';
import { useEffect, useState } from 'react';

/* ════════════════════════════════════════════════════════════════════
   CargoBridge — shared public-site chrome.
   Used by Welcome.jsx (marketing), Tracking/Show.jsx and the customer
   OTP screens so every public surface looks like one product.
   ════════════════════════════════════════════════════════════════════ */

/** Resolve a named route, but never throw if Ziggy is not booted
 *  (static previews, Storybook-style harnesses, unit renders). */
export function publicRoute(name, params) {
    try {
        if (typeof route === 'function') return route(name, params);
    } catch {
        /* route not registered on this host — fall through */
    }
    return '#';
}

export function CargobridgeLogo({ dark = true, href = null }) {
    const mark = (
        <>
            <span className="cb-logo-mark" aria-hidden="true">
                <span className="cb-logo-crate cb-logo-crate-a" />
                <span className="cb-logo-crate cb-logo-crate-b" />
                <Route size={17} strokeWidth={2.6} />
            </span>
            <span className="cb-logo-text">
                <strong>CargoBridge</strong>
                <small>China · Ghana</small>
            </span>
        </>
    );

    const className = `cb-logo ${dark ? 'cb-logo-on-dark' : 'cb-logo-on-light'}`;

    return href
        ? <Link href={href} className={className}><span className="sr-only" style={{ position: 'absolute', width: 1, height: 1, overflow: 'hidden', clip: 'rect(0 0 0 0)' }}>CargoBridge home</span>{mark}</Link>
        : <span className={className} role="img" aria-label="CargoBridge">{mark}</span>;
}

const NAV = [
    { label: 'Track a package', anchor: '#track' },
    { label: 'How it works', anchor: '#how' },
    { label: 'Features', anchor: '#features' },
    { label: 'Routes', anchor: '#routes' },
];

export function PublicHeader({ active = null, showNav = true }) {
    const [open, setOpen] = useState(false);

    // Close the mobile drawer whenever we leave the page.
    useEffect(() => { setOpen(false); }, [active]);

    return (
        <header className="cb-header">
            <div className="cb-shell cb-header-inner">
                <CargobridgeLogo dark href={publicRoute('tracking.home')} />

                {showNav && (
                    <nav className="cb-nav" aria-label="Main">
                        {NAV.map(item => (
                            <a key={item.anchor} href={item.anchor} className={active === item.anchor ? 'active' : ''}>
                                {item.label}
                            </a>
                        ))}
                    </nav>
                )}

                <div className="cb-header-cta">
                    <Link href={publicRoute('staff.login')} className="cb-btn cb-btn-ghost-dark cb-btn-sm">
                        <Lock size={15} /> Staff portal
                    </Link>
                    <Link href={publicRoute('customer.login')} className="cb-btn cb-btn-gold cb-btn-sm">
                        Customer portal <ArrowRight size={15} />
                    </Link>
                </div>

                <button
                    type="button"
                    className="cb-header-burger"
                    aria-expanded={open}
                    aria-label={open ? 'Close menu' : 'Open menu'}
                    onClick={() => setOpen(v => !v)}
                >
                    {open ? <X size={20} /> : <Menu size={20} />}
                </button>
            </div>

            <div className={`cb-mobile-nav ${open ? 'open' : ''}`}>
                {showNav && NAV.map(item => <a key={item.anchor} href={item.anchor} onClick={() => setOpen(false)}>{item.label}</a>)}
                <Link href={publicRoute('customer.login')} className="cb-btn cb-btn-gold" onClick={() => setOpen(false)}>
                    Customer portal <ArrowRight size={15} />
                </Link>
                <Link href={publicRoute('staff.login')} className="cb-btn cb-btn-ghost-dark" onClick={() => setOpen(false)}>
                    <Lock size={15} /> Staff portal
                </Link>
            </div>
        </header>
    );
}

export function PublicFooter() {
    return (
        <footer className="cb-footer">
            <div className="cb-shell">
                <div className="cb-footer-grid">
                    <div className="cb-footer-brand">
                        <CargobridgeLogo dark />
                        <p>
                            Shipment visibility and customer communication for shipping companies
                            moving cargo from China to Ghana.
                        </p>
                    </div>

                    <div className="cb-footer-col">
                        <h4>Customers</h4>
                        <ul>
                            <li><a href="#track">Track a package</a></li>
                            <li><Link href={publicRoute('customer.login')}>Sign in to my shipments</Link></li>
                            <li><a href="#how">How tracking works</a></li>
                        </ul>
                    </div>

                    <div className="cb-footer-col">
                        <h4>Shipping companies</h4>
                        <ul>
                            <li><a href="#features">What you get</a></li>
                            <li><a href="#routes">Routes and lanes</a></li>
                            <li><Link href={publicRoute('staff.login')}>Staff sign in</Link></li>
                        </ul>
                    </div>

                    <div className="cb-footer-col">
                        <h4>Support</h4>
                        <ul>
                            <li><a href="#support">Contact support</a></li>
                            <li><a href="#support">Report a problem</a></li>
                        </ul>
                    </div>
                </div>

                <div className="cb-footer-bottom">
                    <span>© {new Date().getFullYear()} CargoBridge · TechEngy Solutions</span>
                    <span className="sep">·</span>
                    <span>China–Ghana shipment visibility</span>
                    <span className="sep">·</span>
                    <span>Privacy</span>
                    <span className="sep">·</span>
                    <span>Terms</span>
                </div>
            </div>
        </footer>
    );
}

const TRUST = [
    { icon: ShieldCheck, title: 'Only your packages', body: 'Every customer sees their own cargo — never anyone else’s.' },
    { icon: Lock, title: 'Passwordless', body: 'Customers sign in with a one-time WhatsApp code.' },
    { icon: PackageCheck, title: 'Verified on arrival', body: 'Weight, dimensions and photos recorded at the China warehouse.' },
    { icon: Globe2, title: 'Built for multi-company', body: 'Each shipping company keeps its data fully separate.' },
];

export function TrustBar() {
    return (
        <section className="cb-trust" aria-label="Why customers trust CargoBridge">
            <div className="cb-trust-inner">
                {TRUST.map(({ icon: Icon, title, body }) => (
                    <div className="cb-trust-item" key={title}>
                        <Icon size={22} />
                        <div>
                            <strong>{title}</strong>
                            <span>{body}</span>
                        </div>
                    </div>
                ))}
            </div>
        </section>
    );
}

export function SectionHead({ eyebrow, title, lead, center = false }) {
    return (
        <div className={`cb-section-head ${center ? 'center' : ''}`}>
            {eyebrow && <span className="cb-eyebrow">{eyebrow}</span>}
            <h2 className="cb-h2">{title}</h2>
            {lead && <p className="cb-lead">{lead}</p>}
        </div>
    );
}

export function SupportCta({ id = 'support' }) {
    return (
        <section className="cb-cta" id={id}>
            <div className="cb-shell cb-cta-inner">
                <div className="cb-col" style={{ gap: 16 }}>
                    <span className="cb-eyebrow cb-eyebrow-on-dark">
                        <Headphones size={14} /> Support
                    </span>
                    <h2 className="cb-h2">Questions about a shipment?</h2>
                    <p className="cb-lead">
                        Track any package with its ID, or sign in with your phone number to see every
                        shipment your shipping company has recorded for you.
                    </p>
                </div>
                <div className="cb-cta-actions">
                    <a className="cb-btn cb-btn-gold" href="#track">Track a package</a>
                    <Link className="cb-btn cb-btn-ghost-dark" href={publicRoute('customer.login')}>
                        <Building2 size={16} /> Open my shipments
                    </Link>
                </div>
            </div>
        </section>
    );
}

/** Human-readable status label, kept identical to the internal portal wording. */
export function publicStatusLabel(status = '') {
    return String(status)
        .replaceAll('_', ' ')
        .replace(/\b\w/g, c => c.toUpperCase())
        .replace('Received Verified China', 'Received & Verified');
}

export function PublicStatusBadge({ status }) {
    const s = String(status || '').toLowerCase();
    let tone = 'neutral';
    if (['verified', 'ready', 'delivered', 'opened', 'read', 'collected', 'released', 'active'].some(v => s.includes(v))) tone = 'success';
    if (['transit', 'assigned', 'customs', 'departed', 'arrived'].some(v => s.includes(v))) tone = 'info';
    if (['loading', 'expected', 'awaiting', 'open_for', 'scheduled', 'queued'].some(v => s.includes(v))) tone = 'warning';
    if (['discrepancy', 'failed', 'damaged', 'unidentified', 'prohibited', 'suspended', 'disabled'].some(v => s.includes(v))) tone = 'danger';
    return <span className={`cb-status cb-status-${tone}`}><span className="dot" />{publicStatusLabel(status)}</span>;
}

export function PublicMethodBadge({ method }) {
    if (method === 'air') return <span className="cb-method"><Plane size={14} /> Air freight</span>;
    if (method === 'sea') return <span className="cb-method"><Ship size={14} /> Sea freight</span>;
    return <span className="cb-method muted">Method pending</span>;
}

/** Formats an ISO date safely — the API sends ISO strings, previews may send Dates. */
export function formatWhen(value, withTime = false) {
    if (!value) return null;
    const date = value instanceof Date ? value : new Date(value);
    if (Number.isNaN(date.getTime())) return null;
    return date.toLocaleDateString('en-GB', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
        ...(withTime ? { hour: '2-digit', minute: '2-digit' } : {}),
    });
}
