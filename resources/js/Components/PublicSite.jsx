import { SpanhaulHorizontalLockup } from '@/Components/SpanhaulLogo';
import { Link as InertiaLink } from '@inertiajs/react';

// Inertia loads links in the background, which fails when the target is another
// site (for example the importer portal linking to the Spanhaul site). Those
// links are sent as plain links so the browser navigates normally.
const INERTIA_ONLY_PROPS = ['method', 'data', 'as', 'preserveScroll', 'preserveState', 'replace', 'only', 'except', 'headers', 'prefetch', 'cacheFor', 'component', 'queryStringArrayFormat'];

export function Link({ href, children, ...rest }) {
    const external = typeof href === 'string'
        && /^https?:\/\//i.test(href)
        && typeof window !== 'undefined'
        && new URL(href).host !== window.location.host;
    if (external) {
        const plain = Object.fromEntries(Object.entries(rest).filter(([key]) => !INERTIA_ONLY_PROPS.includes(key)));
        return <a href={href} {...plain}>{children}</a>;
    }
    return <InertiaLink href={href} {...rest}>{children}</InertiaLink>;
}
import {
    ArrowRight,
    Building2,
    Download,
    Globe2,
    Headphones,
    Lock,
    Menu,
    PackageCheck,
    Plane,
    ShieldCheck,
    Ship,
    X,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import { captureMarketingAttribution } from '@/lib/marketingAttribution';
import { useRunningAsApp } from '@/lib/pwa';
import LanguageToggle from '@/Components/LanguageToggle';
import { t, tu } from '@/Hooks/useI18n';
import { packageEndingKey } from '@/lib/packageEnding';
import { useInstalledApp } from '@/lib/pwa';
import { publicLink } from '@/lib/publicLinks';

/* ════════════════════════════════════════════════════════════════════
   Spanhaul — shared public-site chrome.
   Used by the marketing site, public tracking, the customer OTP screens
   and the legal pages, so every public surface looks like one product.

   Every link produced here resolves on every page. Section links are
   rewritten to absolute marketing-page URLs when the current page does
   not contain those sections, so nothing renders as a dead anchor.
   ════════════════════════════════════════════════════════════════════ */

/**
 * Resolve a named route. Three cases, in order:
 *
 *   1. Ziggy knows it — including routes on the OTHER public host, where Ziggy
 *      builds the absolute URL for us (that is what the domain field in the
 *      route table is for). This is the normal path.
 *   2. Ziggy does not know it — either it was pruned for the sake of public
 *      pages (internal endpoints, and the staff sign-in), or we are in a static
 *      preview with no route table at all. The server's `site.links` map covers
 *      the public names, so the link is still a real URL.
 *   3. Neither — '#' rather than a crash. Static renders of a component in
 *      isolation land here for anything not in the map.
 */
export function publicRoute(name, params) {
    try {
        if (typeof route === 'function') {
            const url = route(name, params);
            if (url) return url;
        }
    } catch {
        /* not registered on this host — fall through */
    }

    return publicLink(name) ?? '#';
}

/**
 * A section of the marketing page. On the marketing page itself the link
 * is a plain in-page anchor; anywhere else it points at the marketing
 * page so the link still goes somewhere real.
 */
export function sectionHref(anchor, onMarketingPage = false) {
    return onMarketingPage ? anchor : `${publicRoute('marketing.home')}${anchor}`;
}

/**
 * Whether this page belongs to a portal that is installable.
 *
 * The server decides (app.blade.php renders <link rel="manifest"> on the three
 * portals and not on the website), and this reads that decision rather than
 * duplicating it: one rule, one place, and the button can never disagree with
 * what the browser will actually offer.
 */
export function hasInstallableApp() {
    if (typeof document === 'undefined') return false;
    return !!document.querySelector('link[rel="manifest"]');
}

export function campaignHref(routeName, content, campaign = 'website-navigation') {
    const query = new URLSearchParams({
        utm_source: 'website',
        utm_medium: 'organic',
        utm_campaign: campaign,
        utm_content: content,
    });

    const destination = publicRoute(routeName);
    return `${destination}${destination.includes('?') ? '&' : '?'}${query.toString()}`;
}

export function workflowReviewHref(content = 'website-cta') {
    return campaignHref('marketing.contact', content, 'workflow-review');
}

// Labels resolve at RENDER time, not at module load: the visitor's language can
// change between views (/language/zh writes the session), and a module-level
// constant would stay frozen in whatever locale was active when the bundle booted.
function navItems() {
    return [
        { label: t('site.nav.track_package', null, 'Track package'), route: 'tracking.home' },
        { label: t('site.nav.guide', null, 'How to track'), route: 'tracking.guide' },
        { label: t('site.nav.for_importers', null, 'For importers'), route: 'customer.login' },
        { label: t('site.nav.shipping_companies', null, 'Shipping companies'), route: 'marketing.companies' },
        { label: t('site.nav.pricing', null, 'Pricing'), route: 'marketing.pricing' },
    ];
}

function navHref(item, marketing) {
    return item.route ? publicRoute(item.route) : sectionHref(item.anchor, marketing);
}

export function SpanhaulLogo({ dark = true, href = null }) {
    const mark = (
        <span style={{ display: 'inline-flex', alignItems: 'center', gap: 10 }}>
            <SpanhaulHorizontalLockup height={dark ? 38 : 42} dark={dark} />
            <small className="cb-logo-tagline">{tu("China · Ghana")}</small>
        </span>
    );

    const className = `cb-logo ${dark ? 'cb-logo-on-dark' : 'cb-logo-on-light'}`;
    const visuallyHidden = { position: 'absolute', width: 1, height: 1, overflow: 'hidden', clip: 'rect(0 0 0 0)' };

    return href
        ? <Link href={href} className={className}><span style={visuallyHidden}>{t('site.aria.logo_home', null, 'Spanhaul home')}</span>{mark}</Link>
        : <span className={className} role="img" aria-label="Spanhaul">{mark}</span>;
}

/**
 * A wrong-app landing, caught where it happens.
 *
 * The website has no manifest — it is deliberately not installable — but a home
 * screen icon can still point here: Chrome's own "Add to home screen" makes a
 * shortcut of whatever page you were looking at, and an icon created while the
 * address map was being rearranged can carry an address that now serves the
 * website. When that happens the person sees a marketing page inside an app
 * window and reasonably concludes the app is broken.
 *
 * So: inside an app window, on the website, say exactly that — and put the two
 * portals one tap away. In a normal browser tab this renders nothing at all.
 */
export function WrongAppNotice() {
    const runningAsApp = useRunningAsApp();
    if (!runningAsApp) return null;

    return (
        <div className="cb-wrong-app" role="note">
            <div className="cb-shell cb-wrong-app-inner">
                <span>
                    {tu("You are running this as an app, but this is the Spanhaul website.")}
                </span>
                <span className="cb-wrong-app-actions">
                    <a href={publicRoute('staff.login')}>{tu("Staff portal")}</a>
                    <a href={publicRoute('customer.login')}>{tu("Importer portal")}</a>
                </span>
            </div>
        </div>
    );
}

export function PublicHeader({ active = null, showNav = true, showStaffLink = false, marketing = false }) {
    const [open, setOpen] = useState(false);

    // Close the mobile drawer whenever we leave the page and preserve the
    // campaign context before a visitor follows an internal sales link.
    useEffect(() => { setOpen(false); }, [active]);
    useEffect(() => { captureMarketingAttribution(); }, []);

    return (
        <header className="cb-header">
            <WrongAppNotice />
            <a className="cb-skip-link" href="#main-content">{t('site.skip', null, 'Skip to main content')}</a>
            <div className="cb-shell cb-header-inner">
                <SpanhaulLogo dark href={publicRoute('tracking.home')} />

                {showNav && (
                    <nav className="cb-nav" aria-label={tu("Main")}>
                        {navItems().map(item => (
                            <a
                                key={item.route || item.anchor}
                                href={navHref(item, marketing)}
                                className={active === (item.route || item.anchor) ? 'active' : ''}
                            >
                                {item.label}
                            </a>
                        ))}
                    </nav>
                )}

                <div className="cb-header-cta">
                    <LanguageToggle className="lang-toggle-header" />
                    {showStaffLink && (
                        <Link href={publicRoute('staff.login')} className="cb-btn cb-btn-ghost-dark cb-btn-sm">
                            <Lock size={15} /> {t('site.cta.staff', null, 'Staff portal')}
                        </Link>
                    )}
                    <Link href={marketing ? workflowReviewHref('global-header') : publicRoute('customer.login')} className="cb-btn cb-btn-gold cb-btn-sm">
                        {marketing ? t('site.cta.review', null, 'Book workflow review') : t('site.cta.portal', null, 'Customer portal')} <ArrowRight size={15} />
                    </Link>
                </div>

                <button
                    type="button"
                    className="cb-header-burger"
                    aria-expanded={open}
                    aria-controls="public-mobile-navigation"
                    aria-label={open ? t('site.menu.close', null, 'Close menu') : t('site.menu.open', null, 'Open menu')}
                    onClick={() => setOpen(v => !v)}
                >
                    {open ? <X size={20} /> : <Menu size={20} />}
                </button>
            </div>

            <div id="public-mobile-navigation" className={`cb-mobile-nav ${open ? 'open' : ''}`}>
                {showNav && navItems().map(item => (
                    <a key={item.route || item.anchor} href={navHref(item, marketing)} onClick={() => setOpen(false)}>
                        {item.label}
                    </a>
                ))}
                <Link href={marketing ? workflowReviewHref('mobile-navigation') : publicRoute('customer.login')} className="cb-btn cb-btn-gold" onClick={() => setOpen(false)}>
                    {marketing ? t('site.cta.review', null, 'Book workflow review') : t('site.cta.portal', null, 'Customer portal')} <ArrowRight size={15} />
                </Link>
                {marketing && (
                    <Link href={publicRoute('customer.login')} className="cb-btn cb-btn-ghost-dark" onClick={() => setOpen(false)}>
                        {t('site.cta.importer_signin', null, 'Importer sign in')}
                    </Link>
                )}
                {showStaffLink && (
                    <Link href={publicRoute('staff.login')} className="cb-btn cb-btn-ghost-dark" onClick={() => setOpen(false)}>
                        <Lock size={15} /> {t('site.cta.staff', null, 'Staff portal')}
                    </Link>
                )}
            </div>
        </header>
    );
}

export function PublicFooter({ showStaffLink = false, marketing = false }) {
    const year = new Date().getFullYear();
    // …and not once it has been got: inside the installed app, or on a browser
    // that has already installed it (owner, 26 September 2026).
    const installedApp = useInstalledApp();

    return (
        <footer className="cb-footer">
            <div className="cb-shell">
                <div className="cb-footer-grid">
                    <div className="cb-footer-brand">
                        <SpanhaulLogo dark href={publicRoute('tracking.home')} />
                        <p>{t('site.footer.tagline', null, 'One clear operating record for shipping companies and importers moving cargo from China to Ghana.')}</p>
                    </div>

                    <div className="cb-footer-col">
                        <h4>{t('site.footer.customers', null, 'Customers')}</h4>
                        <ul>
                            <li><Link href={publicRoute('tracking.home')}>{t('site.footer.track', null, 'Track a package')}</Link></li>
                            <li><Link href={publicRoute('customer.login')}>{t('site.footer.signin', null, 'Sign in to my shipments')}</Link></li>
                            <li><Link href={`${publicRoute('marketing.about')}#how`}>{t('site.footer.how', null, 'How tracking works')}</Link></li>
                        </ul>
                    </div>

                    <div className="cb-footer-col">
                        <h4>{t('site.footer.companies', null, 'For shipping companies')}</h4>
                        <ul>
                            <li><Link href={publicRoute('marketing.companies')}>{t('site.footer.operations', null, 'Operations platform')}</Link></li>
                            <li><Link href={publicRoute('marketing.pricing')}>{t('site.footer.tailored', null, 'Tailored pricing')}</Link></li>
                            <li><Link href={`${publicRoute('marketing.about')}#features`}>{t('site.footer.features', null, 'Product features')}</Link></li>
                            <li><Link href={workflowReviewHref('footer-shipping-companies')}>{t('site.footer.review', null, 'Book a workflow review')}</Link></li>
                            {showStaffLink && <li><Link href={publicRoute('staff.login')}>{t('site.footer.staff_signin', null, 'Staff sign in')}</Link></li>}
                        </ul>
                    </div>

                    <div className="cb-footer-col">
                        <h4>{t('site.footer.resources', null, 'Resources')}</h4>
                        <ul>
                            <li><Link href={publicRoute('marketing.how-it-works')}>{t('site.footer.how_it_works', null, 'How it works')}</Link></li>
                            <li><Link href={publicRoute('marketing.faq')}>{t('site.footer.faq', null, 'Frequently asked questions')}</Link></li>
                            <li><Link href={publicRoute('marketing.calculator')}>{t('site.footer.estimator', null, 'Shipment sizing & transit estimator')}</Link></li>
                            <li><Link href={publicRoute('marketing.schedule')}>{t('site.footer.calendar', null, 'Loading & cutoff calendar')}</Link></li>
                        </ul>
                    </div>

                    <div className="cb-footer-col">
                        <h4>{t('site.footer.trust_col', null, 'Company & trust')}</h4>
                        <ul>
                            <li><Link href={publicRoute('marketing.about')}>{t('site.footer.about', null, 'About Spanhaul')}</Link></li>
                            <li><Link href={publicRoute('marketing.faq')}>{t('site.footer.faq', null, 'Frequently asked questions')}</Link></li>
                            <li><Link href={workflowReviewHref('footer-company-trust')}>{t('site.footer.contact_sales', null, 'Contact sales')}</Link></li>
                            <li><Link href={publicRoute('marketing.privacy')}>{t('site.footer.privacy', null, 'Privacy notice')}</Link></li>
                            <li><Link href={publicRoute('marketing.terms')}>{t('site.footer.terms', null, 'Terms of service')}</Link></li>
                        </ul>
                    </div>
                </div>

                <div className="cb-footer-bottom">
                    <span>© {year} Spanhaul</span>
                    <span className="sep">·</span>
                    <strong>{t('site.footer.product_of', null, 'A product of Techengy Solutions, Accra, Ghana')}</strong>
                    <span className="sep">·</span>
                    <span>{t('site.footer.tagline_short', null, 'China–Ghana shipment visibility')}</span>
                    <span className="sep">·</span>
                    {/* Only where there is an app to get. Each portal serves its
                        own manifest and the website deliberately serves none, so
                        the button appears on the tracking pages and not on the
                        marketing ones — a "Get the app" that leads to a browser
                        menu is worse than no button at all. */}
                    {hasInstallableApp() && !installedApp && (
                        <>
                            <button type="button" className="cb-footer-get-app" onClick={() => window.spanhaulInstall && window.spanhaulInstall()}>
                                <Download size={14} /> {t('site.footer.get_app', null, 'Get the app')}
                            </button>
                            <span className="sep">·</span>
                        </>
                    )}
                    <Link href={publicRoute('marketing.privacy')}>{t('site.footer.privacy_short', null, 'Privacy')}</Link>
                    <span className="sep">·</span>
                    <Link href={publicRoute('marketing.terms')}>{t('site.footer.terms_short', null, 'Terms')}</Link>
                </div>
            </div>
        </footer>
    );
}

function trustItems() {
    return [
        { icon: ShieldCheck, key: 'private', title: t('site.trust.private_title', null, 'Only your packages'), body: t('site.trust.private_body', null, 'Every importer sees their own cargo — never anyone else’s.') },
        { icon: Lock, key: 'pin', title: t('site.trust.pin_title', null, 'PIN protected'), body: t('site.trust.pin_body', null, 'A phone number or special ID still needs the importer’s private PIN.') },
        { icon: PackageCheck, key: 'verified', title: t('site.trust.verified_title', null, 'Physically verified'), body: t('site.trust.verified_body', null, 'China warehouse receipt stays separate from a courier’s delivery scan.') },
        { icon: Globe2, key: 'isolated', title: t('site.trust.isolated_title', null, 'Company separated'), body: t('site.trust.isolated_body', null, 'Each shipping company’s people and records stay fully isolated.') },
    ];
}

export function TrustBar() {
    return (
        <section className="cb-trust" aria-label={t('site.trust.aria', null, 'Why customers trust Spanhaul')}>
            <div className="cb-trust-inner">
                {trustItems().map(({ icon: Icon, key, title, body }) => (
                    <div className="cb-trust-item" key={key}>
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

export function SupportCta({ id = 'support', marketing = false }) {
    return (
        <section className="cb-cta" id={id}>
            <div className="cb-shell cb-cta-inner">
                <div className="cb-col" style={{ gap: 16 }}>
                    <span className="cb-eyebrow cb-eyebrow-on-dark">
                        {marketing ? <><Building2 size={14} />{' '}{tu("Built around your operation")}</> : <><Headphones size={14} /> {t('site.support.eyebrow_public', null, 'Shipment status')}</>}
                    </span>
                    <h2 className="cb-h2">
                        {marketing ? tu("See how your team would run freight in Spanhaul.") : t('site.support.heading_public', null, 'Every shipment, fully accounted for.')}
                    </h2>
                    <p className="cb-lead">
                        {marketing
                            ? tu("Tell us how your China and Ghana teams work today. We will shape the conversation around your volume, roles and customer journey.")
                            : t('site.support.body_public', null, 'Track a single package by its ID, or sign in to your account for every shipment and update linked to you.')}
                    </p>
                </div>
                <div className="cb-cta-actions">
                    {marketing ? (
                        <>
                            <Link className="cb-btn cb-btn-gold" href={workflowReviewHref('closing-cta')}>{tu("Walk through how it fits your operation")}{' '}<ArrowRight size={16} /></Link>
                            <Link className="cb-btn cb-btn-ghost-dark" href={publicRoute('marketing.pricing')}>{tu("Explore pricing")}</Link>
                        </>
                    ) : (
                        <>
                            <Link className="cb-btn cb-btn-gold" href={publicRoute('tracking.home')}>{t('site.footer.track', null, 'Track a package')}</Link>
                            <Link className="cb-btn cb-btn-ghost-dark" href={publicRoute('customer.login')}>
                                <Building2 size={16} /> {t('site.support.open_shipments', null, 'Open my shipments')}
                            </Link>
                        </>
                    )}
                </div>
            </div>
        </section>
    );
}

/**
 * Human-readable status label, kept identical to the internal portal wording.
 * The raw enum is the key into lang/<locale>.json's `statuses.*` map: the
 * database never stores a translated value, so a Chinese and an English
 * importer looking at the same package see the same `in_transit` row labelled
 * in their own language. Unknown enums degrade to the prettified raw value.
 */
export function publicStatusLabel(status = '') {
    const raw = String(status || '');

    // A package's journey ends when the importer collects it — the owner's
    // answer, applied here too, because this is the page an importer reads.
    const ending = packageEndingKey(raw);
    if (ending) return t(ending, null, 'Collected');

    const translated = t(`statuses.${raw}`, null, null);
    if (translated) return translated;

    return raw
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
    if (method === 'air') return <span className="cb-method"><Plane size={14} /> {t('methods.air', null, 'Air')} {t('tracking.values.freight', null, 'Freight')}</span>;
    if (method === 'sea') return <span className="cb-method"><Ship size={14} /> {t('methods.sea', null, 'Sea')} {t('tracking.values.freight', null, 'Freight')}</span>;
    return <span className="cb-method muted">{t('tracking.values.pending', null, 'Pending')}</span>;
}

/** Formats an ISO date safely — the API sends ISO strings, previews may send Dates. */
export function formatWhen(value, withTime = false) {
    if (!value) return null;
    const date = value instanceof Date ? value : new Date(value);
    if (Number.isNaN(date.getTime())) return null;
    // Month names and order follow the viewer's language; documentElement.lang
    // comes from app()->getLocale() in the Blade root, so dates stay in step
    // with the switcher. English keeps the existing en-GB presentation.
    const raw = typeof document !== 'undefined' ? (document.documentElement?.getAttribute('lang') || 'en-GB') : 'en-GB';
    const tag = raw === 'zh' || raw.startsWith('zh') ? 'zh-CN' : (raw === 'en' || raw === 'en-US' ? 'en-GB' : raw);

    return date.toLocaleDateString(tag, {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
        ...(withTime ? { hour: '2-digit', minute: '2-digit' } : {}),
    });
}
