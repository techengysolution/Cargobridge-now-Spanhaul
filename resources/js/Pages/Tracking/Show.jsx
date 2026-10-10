import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowRight,
    Box,
    Building2,
    Check,
    CircleHelp,
    Copy,
    History,
    Mail,
    MapPin,
    PackageSearch,
    Phone,
    Plane,
    Printer,
    Search,
    SearchX,
    Share2,
    ShieldCheck,
    Ship,
    Warehouse,
    MessageCircle,
    AlertTriangle,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import {
    PublicFooter,
    PublicHeader,
    PublicMethodBadge,
    PublicStatusBadge,
    SupportCta,
    TrustBar,
    WrongAppNotice,
    campaignHref,
    formatWhen,
    publicRoute,
    publicStatusLabel,
} from '@/Components/PublicSite';
import { copyText } from '@/lib/copyText';
import { cleanRecentTracks, rememberTrackQuery } from '@/lib/trackQuery';
import { availableLocales, i18nState, t, tu } from '@/Hooks/useI18n';
import LanguageToggle from '@/Components/LanguageToggle';

/* ════════════════════════════════════════════════════════════════════
   Public tracking — track.techengysolutions.com/
   Props come from App\Http\Controllers\TrackingController@show:
     query, searched, package|null

   Improvements Phase 3:
   - Copy buttons for tracking number, package ID, share link + toast
   - Share via Web Share API + WhatsApp fallback
   - Print button (print-friendly)
   - Recent searches localStorage (last 5)
   - Report problem CTA linking to customer portal
   - JSON-LD structured data for SEO
   - Placeholder mentions package ID + secure link
   - Not-found hint fixed: shipping mark is for customer portal sign-in, not public tracking
   - Throttle + validation in backend (max 100, min 3, secure_token first)
   ════════════════════════════════════════════════════════════════════ */

/** The five-stage rail shown above a found package. */
function stageDefinitions() {
    return [
        { match: ['package_expected', 'expected'], key: 'expected', label: t('stages.expected.label', null, 'Expected'), hint: t('stages.expected.hint', null, 'Registered by importer') },
        { match: ['received', 'verified'], key: 'china', label: t('stages.china.label', null, 'China warehouse'), hint: t('stages.china.hint', null, 'Physically verified') },
        { match: ['assigned', 'batch', 'loading', 'loaded'], key: 'ready', label: t('stages.ready.label', null, 'Ready to ship'), hint: t('stages.ready.hint', null, 'Batch & loading') },
        { match: ['transit', 'departed'], key: 'transit', label: t('stages.transit.label', null, 'In transit'), hint: t('stages.transit.hint', null, 'China → Ghana') },
        { match: ['arrived', 'customs', 'ready', 'delivered', 'collected', 'released'], key: 'handover', label: t('stages.handover.label', null, 'Ghana handover'), hint: t('stages.handover.hint', null, 'Arrival to collection') },
    ];
}

function stageIndex(status = '') {
    const s = String(status).toLowerCase();
    let index = 0;
    stageDefinitions().forEach((stage, i) => {
        if (stage.match.some(token => s.includes(token))) index = Math.max(index, i);
    });
    return index;
}

function JourneyRail({ status }) {
    const current = stageIndex(status);
    return (
        <div className="cb-journey" style={{ marginTop: 4 }}>
            {stageDefinitions().map((stage, i) => (
                <div
                    className={`cb-journey-step ${i < current ? 'done' : i === current ? 'now' : ''}`}
                    key={stage.key}
                >
                    <span className="cb-journey-node">
                        {i <= current ? <Check size={14} /> : <span style={{ fontSize: 14.5, fontWeight: 800 }}>{i + 1}</span>}
                    </span>
                    <div>
                        <h4>{stage.label}</h4>
                        <p>{stage.hint}</p>
                    </div>
                </div>
            ))}
        </div>
    );
}

/* ── Slice 7: company branding ─────────────────────────────────────────
   A company's brand colour re-themes the house gold tokens (hero mark,
   buttons, timeline accents) by overriding the --cb-gold* custom
   properties on the page root. The derivatives keep the light/dark pairings
   the house style assumes, so a company that picked a very dark or a very
   light colour still gets a readable page. A company with no colour of its
   own keeps the house palette exactly. */
function hexToRgb(hex) {
    const m = /^#?([0-9a-f]{6})$/i.exec(String(hex || '').trim());
    if (!m) return null;
    const n = parseInt(m[1], 16);
    return [(n >> 16) & 255, (n >> 8) & 255, n & 255];
}

/** Mix #hex toward `target` (0..255 per channel) by weight w (0..1). */
function mixHex(hex, target, w) {
    const a = hexToRgb(hex);
    if (!a) return null;
    return '#' + a.map(v => Math.round(v + (target - v) * w).toString(16).padStart(2, '0')).join('');
}

export default function Show({ query, searched, package: pkg, eta: etaPred = null, embed = false }) {
    const [value, setValue] = useState(query || '');
    const [copied, setCopied] = useState('');
    const [recent, setRecent] = useState([]);
    const searchInputRef = useRef(null);
    const { locale } = i18nState();
    const showSwitcher = availableLocales().length > 1;

    useEffect(() => {
        if (!searched && window.matchMedia?.('(min-width: 681px)').matches) {
            searchInputRef.current?.focus({ preventScroll: true });
        }
        // Load recent searches — and forget anything that cannot be one. A
        // package's private token reached this list whenever a row's arrow was
        // tapped in the importer portal, which is why the owner saw a row of
        // UUIDs under the box ("tracking numbers are just displaying string of
        // text"). The stored list is rewritten here, so a phone that already has
        // them is cleaned the next time the page opens.
        try {
            const stored = JSON.parse(localStorage.getItem('spanhaul_recent_tracks') || '[]');
            const cleaned = cleanRecentTracks(stored);
            if (Array.isArray(stored) && cleaned.length !== stored.length) {
                localStorage.setItem('spanhaul_recent_tracks', JSON.stringify(cleaned));
            }
            setRecent(cleaned);
        } catch {}
        // Remember the search itself, when it is something a person could retype.
        if (searched && pkg && query) {
            try {
                const stored = JSON.parse(localStorage.getItem('spanhaul_recent_tracks') || '[]');
                const updated = rememberTrackQuery(stored, query);
                localStorage.setItem('spanhaul_recent_tracks', JSON.stringify(updated));
                setRecent(updated);
            } catch {}
        }
    }, [searched, pkg, query]);

    const submit = event => {
        event.preventDefault();
        const trimmed = value.trim();
        if (trimmed.length < 4) {
            alert(t('tracking.min_length', null, 'Enter at least 4 characters'));
            return;
        }
        if (trimmed.length > 100) {
            alert(t('tracking.max_length', null, 'Tracking number too long (max 100)'));
            return;
        }
        window.spanhaulTrack && window.spanhaulTrack('track_search');
        router.get(publicRoute('tracking.home'), { q: trimmed }, { preserveState: false, replace: true });
    };

    /* The one copy rule for the whole page (resources/js/lib/copyText.js):
       modern clipboard → hidden textarea → a prompt nobody wants. The label is
       shown as "Copied!" only when the value really reached the clipboard, so
       the button never claims a copy that did not happen. */
    const copy = async (text, label) => {
        if (await copyText(text)) {
            setCopied(label);
            setTimeout(() => setCopied(''), 2000);
        }
    };

    const shareLink = async () => {
        const url = window.location.href;
        const title = pkg ? (brandedTitle ?? `Tracking ${pkg.internal_id}`) : 'Spanhaul tracking';
        const text = pkg ? `Track ${pkg.internal_id} - ${publicStatusLabel(pkg.current_status)}` : 'Track your China-Ghana cargo';
        if (navigator.share) {
            try {
                await navigator.share({ title, text, url });
                return;
            } catch {}
        }
        // fallback copy
        copy(url, 'link');
    };

    const whatsappShare = () => {
        const url = window.location.href;
        const msg = pkg ? `Track ${pkg.internal_id} (${publicStatusLabel(pkg.current_status)}): ${url}` : `Track your cargo: ${url}`;
        window.open(`https://wa.me/?text=${encodeURIComponent(msg)}`, '_blank');
    };

    const eta = pkg?.batch?.estimated_arrival_at ? formatWhen(pkg.batch.estimated_arrival_at) : (etaPred?.avg_date || null);
    const company = pkg?.company || null;

    /* Slice 7: the brand shows only once a package resolves to a company.
       The search page and the not-found state stay the house page — a brand
       can only appear where it has earned it (a real package of that company). */
    const brandColor = company?.brand_color || null;
    const brandLogo = company?.logo_data || null;
    const branded = Boolean(brandColor || brandLogo);
    const brandTokens = brandColor ? {
        '--cb-gold': brandColor,
        '--cb-gold-bright': mixHex(brandColor, 255, 0.38) || brandColor,
        '--cb-gold-deep': mixHex(brandColor, 0, 0.22) || brandColor,
        '--cb-gold-soft': mixHex(brandColor, 255, 0.88) || brandColor,
    } : undefined;
    const brandedTitle = pkg && company?.name
        ? t('tracking.title_branded', { id: pkg.internal_id, company: company.name }, `Track ${pkg.internal_id} · ${company.name}`)
        : null;
    /* og:image only when the company has a hosted (fetchable) logo; a
       data-URI logo is shown on the page itself but crawlers cannot use it. */
    const ogImage = branded && company?.logo_path && /^https?:\/\//i.test(company.logo_path)
        ? company.logo_path
        : 'https://track.techengysolutions.com/images/spanhaul-og.png';

    const aiEta = etaPred;
    const TransitIcon = pkg?.shipping_method === 'sea' ? Ship : Plane;

    // JSON-LD structured data for SEO (ParcelDelivery)
    const jsonLd = pkg ? {
        "@context": "https://schema.org",
        "@type": "ParcelDelivery",
        "trackingNumber": query,
        "trackingUrl": typeof window !== 'undefined' ? window.location.href : publicRoute('tracking.home'),
        "provider": { "@type": "Organization", "name": company?.name || "Spanhaul" },
        "deliveryStatus": `https://schema.org/ParcelDelivery/${pkg.current_status}`,
        "expectedArrivalFrom": pkg.batch?.estimated_arrival_at || aiEta?.min_date,
        "expectedArrivalUntil": aiEta?.max_date || pkg.batch?.estimated_arrival_at,
    } : null;

    return (
        <div
            className={embed ? 'cb-site cb-site-embed' : 'cb-site'}
            data-brand={branded ? 'true' : undefined}
            style={brandTokens}
            lang={locale === 'zh' ? 'zh-CN' : undefined}
        >
            <Head>
                <title>{brandedTitle ?? (pkg ? t('tracking.title_found', { id: pkg.internal_id }, `Tracking ${pkg.internal_id}`) : t('tracking.title_default', null, 'Track your package · Spanhaul China–Ghana cargo view'))}</title>
                <meta
                    head-key="description"
                    name="description"
                    content={t('tracking.meta_description', null, 'Track a shipment from the China warehouse to final collection in Ghana. Enter the tracking number from your supplier or platform, or your package ID, to see every recorded stage.')}
                />
                <meta head-key="robots" name="robots" content={searched ? 'noindex, follow' : 'index, follow'} />
                <meta property="og:title" content={brandedTitle ?? t('tracking.title_default', null, 'Track your package · Spanhaul China–Ghana cargo view')} />
                <meta property="og:description" content={t('tracking.og_description', null, 'Enter the tracking number from your supplier or platform, or your package ID, to follow each recorded stage from the China warehouse to Ghana handover.')} />
                <meta property="og:type" content="website" />
                <meta property="og:url" content={publicRoute('tracking.home')} />
                <meta property="og:image" content={ogImage} />
                <meta name="twitter:card" content="summary_large_image" />
                <link head-key="canonical" rel="canonical" href={publicRoute('tracking.home')} />
                {jsonLd && <script type="application/ld+json" dangerouslySetInnerHTML={{ __html: JSON.stringify(jsonLd) }} />}
                <style>{`@media print { .cb-header, .cb-footer, .cb-track-b2b-banner, .ai-chat-fab, .ai-chat-panel, .cb-track-hero, .cb-trust, .cb-cta, .no-print { display: none !important; } .cb-result-card { box-shadow: none !important; border: 1px solid #ddd !important; } body { background: white !important; } }`}</style>
            </Head>

            {branded ? (
                /* Slice 7: the company's own masthead — its logo and name
                   where the house header would be. The importer's paths stay
                   one tap away: the language switch and the customer portal. */
                <header className="cb-header cb-header-brand">
                    <WrongAppNotice />
                    <a className="cb-skip-link" href="#main-content">{t('site.skip', null, 'Skip to main content')}</a>
                    <div className="cb-shell cb-header-inner">
                        <a className="cb-brand" href={publicRoute('tracking.home')}>
                            {brandLogo ? <img className="cb-brand-logo" src={brandLogo} alt="" aria-hidden="true" /> : null}
                            <span className="cb-brand-name">{company.name}</span>
                        </a>
                        <div className="cb-header-cta">
                            <LanguageToggle className="lang-toggle-header" />
                            <Link href={publicRoute('customer.login')} className="cb-btn cb-btn-gold cb-btn-sm">
                                {t('site.cta.portal', null, 'Customer portal')} <ArrowRight size={15} />
                            </Link>
                        </div>
                    </div>
                </header>
            ) : (
                /* Slice 8: the widget wears no house header — for an
                   unbranded company the embed is just the tracker. */
                !embed && <PublicHeader />
            )}

            <main id="main-content">
            {/* ── Search hero ──────────────────────────────────────── */}
            <section className="cb-hero cb-track-hero" id="track">
                <div className="cb-shell cb-track-hero-inner">
                    {showSwitcher && (
                        <div className="cb-track-lang-row">
                            <LanguageToggle className="lang-toggle-tracking" label={t('language.switch_to', null, 'Switch language')} />
                        </div>
                    )}
                    {/* Slice 7: on a branded page the company is the story —
                        the house's own sales banner steps aside.
                        Slice 8: the widget is never a sales surface. */}
                    {!branded && !embed && (
                        <aside className="cb-track-b2b-banner" aria-label={t('tracking.b2b.title', null, 'Spanhaul for shipping companies')}>
                            <span className="cb-track-b2b-icon"><Building2 size={20} aria-hidden="true" /></span>
                            <div>
                                <strong>{t('tracking.b2b.title', null, 'For China–Ghana shipping companies')}</strong>
                                <p>{t('tracking.b2b.body', null, 'Manage receiving, batches, importer updates and handover in one company-isolated workspace.')}</p>
                            </div>
                            <Link href={campaignHref('marketing.companies', 'tracking-b2b-banner', 'tracking-audience-split')}>{t('tracking.b2b.cta', null, 'See the operations platform')} <ArrowRight size={15} /></Link>
                        </aside>
                    )}
                    {/* The widget sits inside the company's own page, which
                        supplies its own heading — the house marketing copy
                        stays home. The search box is the widget. */}
                    {!embed && (
                        <>
                            <span className="cb-eyebrow cb-eyebrow-on-dark">{t('tracking.eyebrow', null, 'Shipment visibility')}</span>

                            <h1 className="cb-h1">
                                {t('tracking.heading_a', null, 'Track your')} <span className="cb-mark">{t('tracking.heading_mark', null, 'package')}</span>
                            </h1>

                            <p className="cb-lead">
                                {t('tracking.lead', null, 'Follow your shipment from the China warehouse to final collection in Ghana. Enter the tracking number from the supplier or platform you bought from — or the package ID your shipping company gave you, or open your secure tracking link.')}
                            </p>
                        </>
                    )}

                    <form className="cb-track-search" onSubmit={submit} role="search">
                        <Search size={21} aria-hidden="true" />
                        <label htmlFor="cb-track-input" className="sr-only" style={{ position: 'absolute', width: 1, height: 1, overflow: 'hidden', clip: 'rect(0 0 0 0)' }}>
                            {t('tracking.search_label', null, 'Tracking number or package ID')}
                        </label>
                        <input
                            ref={searchInputRef}
                            id="cb-track-input"
                            value={value}
                            onChange={event => setValue(event.target.value)}
                            placeholder={t('tracking.search_placeholder', null, 'e.g. YT7939342259138 or CGH-260831-001 or secure link')}
                            autoComplete="off"
                            spellCheck="false"
                            maxLength={100}
                        />
                        <button className="cb-btn cb-btn-gold" type="submit" disabled={!value.trim() || value.trim().length < 4}>
                            {t('tracking.submit', null, 'Track package')} <ArrowRight size={16} />
                        </button>
                    </form>

                    {recent.length > 0 && !searched && (
                        <div style={{ marginTop: 12, display: 'flex', gap: 6, flexWrap: 'wrap', alignItems: 'center' }}>
                            <small style={{ color: '#8B9299', fontSize: 14.5 }}>{t('tracking.recent', null, 'Recent:')}</small>
                            {recent.map(q => (
                                <button key={q} type="button" className="cb-quick-chip" onClick={() => { setValue(q); router.get(publicRoute('tracking.home'), { q }, { preserveState: false }); }}>{q}</button>
                            ))}
                        </div>
                    )}

                    <span className="cb-track-hint">
                        <ShieldCheck size={15} />
                        {t('tracking.privacy_note', null, 'Only shipment stages are shown. Personal and internal details remain private. Tracking numbers are the primary ID.')}
                    </span>
                    <p className="cb-track-first-time">
                        {t('tracking.first_time', null, 'First time here? Your shipping company can send you a private invitation link so you can set a PIN. Shipping marks like DCL(AMA-ACCRA-021) work in customer portal sign-in, not public tracking.')}{' '}
                        <Link href={publicRoute('customer.login')}>{t('tracking.first_time_link', null, 'Holding an invitation? Open importer sign in.')}</Link>
                    </p>
                    <p style={{ marginTop: 8, fontSize: 14.5 }}><Link href={publicRoute('tracking.guide')} style={{ color: '#8B9299', textDecoration: 'underline' }}>{t('tracking.guide_link', null, 'How to track guide — shipping marks work in customer portal')}</Link></p>
                </div>
            </section>

            {/* ── Not found ────────────────────────────────────────── */}
            {searched && !pkg && (
                <div className="cb-shell">
                    <div className="cb-notfound">
                        <span className="cb-notfound-icon"><SearchX size={28} /></span>
                        <h2>{t('tracking.notfound_title', null, 'No record found for that package')}</h2>
                        <p>
                            {t('tracking.notfound_body', { query }, `Nothing is recorded for ${query}. Check the tracking number from your supplier or platform, or the package ID from your shipping company, and try again. Shipping marks like DCL(AMA-ACCRA-021) work when you sign in to customer portal, not in public tracking. Or sign in with your phone number to see every shipment registered to you.`)}
                        </p>
                        <div className="cb-row" style={{ marginTop: 8, flexWrap: 'wrap' }}>
                            <Link className="cb-btn cb-btn-gold" href={publicRoute('customer.login')}>
                                {t('tracking.notfound_signin', null, 'Sign in with phone / shipping mark')} <ArrowRight size={16} />
                            </Link>
                            <button
                                className="cb-btn cb-btn-ghost-light"
                                type="button"
                                onClick={() => document.getElementById('cb-track-input')?.focus()}
                            >
                                {t('tracking.notfound_retry', null, 'Try another ID')}
                            </button>
                            <Link className="cb-btn cb-btn-ghost-light" href={publicRoute('tracking.guide')}>
                                {t('tracking.notfound_guide', null, 'How to track guide')}
                            </Link>
                        </div>
                    </div>
                </div>
            )}

            {/* ── Result ───────────────────────────────────────────── */}
            {pkg && (
                <div className="cb-result">
                    <div className="cb-shell">
                        <div className="cb-result-card">
                            <div className="cb-result-head">
                                <div>
                                    <span className="cb-eyebrow">{t('tracking.package_label', null, 'Package')} {pkg.internal_id}</span>
                                    <h2 className="cb-h2">{pkg.description || t('tracking.default_description', null, 'Your shipment')}</h2>
                                    <div className="cb-result-badges">
                                        <PublicStatusBadge status={pkg.current_status} />
                                        <PublicMethodBadge method={pkg.shipping_method} />
                                    </div>
                                    <div style={{ marginTop: 10, display: 'flex', gap: 6, flexWrap: 'wrap' }} className="no-print">
                                        <button type="button" className="cb-btn cb-btn-ghost-light cb-btn-sm" onClick={() => copy(query, 'tracking')}><Copy size={14} /> {copied==='tracking'?t('tracking.copied', null, 'Copied!'):t('tracking.copy_tracking', null, 'Copy tracking number')}</button>
                                        <button type="button" className="cb-btn cb-btn-ghost-light cb-btn-sm" onClick={() => copy(pkg.internal_id, 'package')}><Copy size={14} /> {copied==='package'?t('tracking.copied', null, 'Copied!'):t('tracking.copy_package_id', null, 'Copy package ID')}</button>
                                        <button type="button" className="cb-btn cb-btn-ghost-light cb-btn-sm" onClick={shareLink}><Share2 size={14} /> {copied==='link'?t('tracking.link_copied', null, 'Link copied'):t('tracking.share_link', null, 'Share link')}</button>
                                        <button type="button" className="cb-btn cb-btn-ghost-light cb-btn-sm" onClick={whatsappShare}><MessageCircle size={14} /> {t('tracking.share_whatsapp', null, 'WhatsApp')}</button>
                                        <button type="button" className="cb-btn cb-btn-ghost-light cb-btn-sm" onClick={() => window.print()}><Printer size={14} /> {t('tracking.print', null, 'Print')}</button>
                                    </div>
                                </div>

                                <div className="cb-result-eta">
                                    <small>{t('tracking.current_stage', null, 'Current stage')}</small>
                                    <strong>{publicStatusLabel(pkg.current_status)}</strong>
                                    <span>{eta ? `${t('tracking.eta_prefix', null, 'Estimated arrival')} ${eta}` : t('tracking.stage_updates_on', null, 'Stage updates enabled')}</span>
                                    {aiEta && <small style={{display:'block', marginTop:6, fontSize: 14.5, color: aiEta.is_delayed ? '#A33A32' : '#6F767D'}}>{aiEta.is_delayed ? tu(":value1 — :aieta_days_in_transit :value3 (expected :aieta_avg_date)", { value1: t('tracking.delayed', null, 'Delayed'), aieta_days_in_transit: aiEta.days_in_transit, value3: t('tracking.days_in_transit', null, 'days in transit'), aieta_avg_date: aiEta.avg_date }) : `${t('tracking.predicted', null, 'Predicted')} ${aiEta.avg_date} ${aiEta.min_date && aiEta.max_date ? `(${aiEta.min_date} - ${aiEta.max_date})` : ''} · ${aiEta.method?.toUpperCase()} ${aiEta.days_in_transit !== null ? `· ${aiEta.days_in_transit} ${t('tracking.days', null, 'days')}` : ''} ${aiEta.source==='historical' ? `· ${t('tracking.based_on', null, 'Based on last')} ${aiEta.historical_count} ${t('tracking.shipments', null, 'shipments')}` : ''}`}</small>}
                                    {aiEta?.min_date && aiEta?.max_date && !aiEta.is_delayed && <small style={{ display: 'block', marginTop: 4, fontSize: 13, color: '#8B9299' }}>{t('tracking.eta_range_note', null, 'Range shows earliest to latest based on history — your package usually lands inside.')}</small>}
                                </div>
                            </div>
                            {aiEta?.is_delayed && (
                                <div style={{marginTop:12, background:'#F7E9E7', border:'1px solid #E3C6C2', borderRadius:8, padding:12, fontSize: 15, color:'#8E2F28'}}>
                                    <strong>{t('tracking.delay_notice', null, 'Delay notice')}</strong> — {t('tracking.delay_body', { avg: aiEta.avg_date, days: aiEta.days_in_transit }, `This shipment was expected around ${aiEta.avg_date} and has been in transit for ${aiEta.days_in_transit} days. The carrier has been contacted.`)} 
                                </div>
                            )}

                            <div className="cb-result-body">
                                <div className="cb-result-timeline">
                                    <div className="cb-row" style={{ justifyContent: 'space-between', gap: 18 }}>
                                        <h3><History size={16} /> {t('tracking.journey_title', null, 'Package journey')}</h3>
                                        <div className="cb-row" style={{ gap: 10 }}>
                                            <span className="cb-method"><Warehouse size={14} /> {t('tracking.route_from', null, 'China')}</span>
                                            <TransitIcon size={16} style={{ color: 'var(--cb-gold-deep)' }} />
                                            <span className="cb-method"><MapPin size={14} /> {t('tracking.route_to', null, 'Ghana')}</span>
                                        </div>
                                    </div>

                                    <JourneyRail status={pkg.current_status} />

                                    {pkg.histories?.length ? (
                                        <div className="cb-timeline">
                                            {pkg.histories.map((item, index) => (
                                                <div
                                                    className={`cb-timeline-item ${index === 0 ? 'now' : 'done'}`}
                                                    key={`${item.status}-${index}`}
                                                >
                                                    <span className="cb-timeline-node">
                                                        {index === 0 ? <TransitIcon size={16} /> : <Check size={15} />}
                                                    </span>
                                                    <div className="cb-timeline-body">
                                                        <strong>
                                                            {publicStatusLabel(item.status)}
                                                            {index === 0 && <span className="cb-now-pill">{t('tracking.current_pill', null, 'Current')}</span>}
                                                        </strong>
                                                        <p>{item.note || item.location || t('tracking.timeline_note_fallback', null, 'Shipment update recorded')}</p>
                                                        <time dateTime={item.date || undefined}>
                                                            {formatWhen(item.date, true) || t('tracking.timestamp_pending', null, 'Timestamp pending')}
                                                        </time>
                                                    </div>
                                                </div>
                                            ))}
                                        </div>
                                    ) : (
                                        <div className="cb-timeline" style={{ marginTop: 18 }}>
                                            <div className="cb-timeline-item now">
                                                <span className="cb-timeline-node"><Box size={16} /></span>
                                                <div className="cb-timeline-body">
                                                    <strong>{t('tracking.registered', null, 'Registered')} <span className="cb-now-pill">{t('tracking.current_pill', null, 'Current')}</span></strong>
                                                    <p>{t('tracking.registered_body', null, 'This package is expected at the China warehouse. Further stages appear as soon as it is received and verified.')}</p>
                                                    {pkg.received_at && <time dateTime={pkg.received_at}>{t('tracking.received_prefix', null, 'Received')} {formatWhen(pkg.received_at, true)}</time>}
                                                </div>
                                            </div>
                                        </div>
                                    )}
                                </div>

                                <aside className="cb-result-aside">
                                    {pkg.company && (
                                        <div className="brand-chip" style={{ marginBottom: 4 }}>
                                            {pkg.company.logo_data ? <img className="company-logo-sm" src={pkg.company.logo_data} alt={`${pkg.company.name} logo`} style={{ maxHeight: 32, maxWidth: 80, objectFit: 'contain' }} loading="lazy" /> : null}
                                            <strong style={pkg.company.brand_color ? { color: pkg.company.brand_color } : undefined}>{pkg.company.name}</strong>
                                        </div>
                                    )}
                                    <div className="cb-facts">
                                        <h3><PackageSearch size={16} /> {t('tracking.details_title', null, 'Package details')}</h3>
                                        <dl>
                                            <div>
                                                <dt>{t('tracking.details.package_id', null, 'Package ID')}</dt>
                                                <dd>
                                                    {pkg.internal_id}{' '}
                                                    {/* The tap area lives in .copy-inline: on a phone this was a
                                                        bare 12px icon button, which is smaller than a fingertip. */}
                                                    <button
                                                        type="button"
                                                        className="copy-inline"
                                                        aria-label={t('tracking.copy_package_id', null, 'Copy package ID')}
                                                        title={t('tracking.copy_package_id', null, 'Copy package ID')}
                                                        onClick={() => copy(pkg.internal_id, 'package')}
                                                    ><Copy size={12} /></button>
                                                </dd>
                                            </div>
                                            <div>
                                                <dt>{t('tracking.details.tracking_number', null, 'Tracking number')}</dt>
                                                <dd>
                                                    {query}{' '}
                                                    <button
                                                        type="button"
                                                        className="copy-inline"
                                                        aria-label={t('tracking.copy_tracking', null, 'Copy tracking number')}
                                                        title={t('tracking.copy_tracking', null, 'Copy tracking number')}
                                                        onClick={() => copy(query, 'tracking')}
                                                    ><Copy size={12} /></button>
                                                </dd>
                                            </div>
                                            <div>
                                                <dt>{t('tracking.details.method', null, 'Shipping method')}</dt>
                                                <dd>{pkg.shipping_method ? `${publicStatusLabel(pkg.shipping_method)} ${t('tracking.values.freight', null, 'Freight')}` : t('tracking.values.pending', null, 'Pending')}</dd>
                                            </div>
                                            <div>
                                                <dt>{t('tracking.details.weight', null, 'Recorded weight')}</dt>
                                                <dd>{pkg.actual_weight ? `${pkg.actual_weight} kg` : t('tracking.values.pending_receipt', null, 'Pending receipt')}</dd>
                                            </div>
                                            <div>
                                                <dt>{t('tracking.details.batch', null, 'Shipment batch')}</dt>
                                                <dd>{pkg.batch?.reference || t('tracking.values.not_assigned', null, 'Not assigned')}</dd>
                                            </div>
                                            <div>
                                                <dt>{t('tracking.details.eta', null, 'Estimated arrival')}</dt>
                                                <dd>{eta || t('tracking.values.to_be_published', null, 'To be published')}{aiEta?.min_date && aiEta?.max_date ? ` (${aiEta.min_date} - ${aiEta.max_date})` : ''}</dd>
                                            </div>
                                            <div>
                                                <dt>{t('tracking.details.shipping_mark', null, 'Shipping mark')}</dt>
                                                <dd>{pkg.current_shipping_mark || '—'}<br/><small style={{ fontSize: 13, color: '#6F767D' }}>{t('tracking.shipping_mark_note', null, 'Bring this + tracking number for collection')}</small></dd>
                                            </div>
                                        </dl>
                                    </div>

                                    <div className="cb-help-card">
                                        <div>
                                            <CircleHelp size={18} />
                                            <div>
                                                <strong>{t('tracking.help.title', null, 'Need help with this shipment?')}</strong>
                                                <p>
                                                    {company?.name
                                                        ? t('tracking.help.body_named', { company: company.name }, `Contact ${company.name} using the details below.`)
                                                        : t('tracking.help.body_generic', null, 'Contact your shipping company using the details in your registration message.')}
                                                </p>
                                            </div>
                                        </div>
                                        {company && (company.support_email || company.support_phone) && (
                                            <div className="cb-help-contact">
                                                {company.support_phone && (
                                                    <a href={`tel:${company.support_phone}`}><Phone size={15} /> {company.support_phone}</a>
                                                )}
                                                {company.support_email && (
                                                    <a href={`mailto:${company.support_email}`}><Mail size={15} /> {company.support_email}</a>
                                                )}
                                            </div>
                                        )}
                                        <div style={{ marginTop: 10, display: 'flex', gap: 6, flexWrap: 'wrap' }} className="no-print">
                                            <Link className="cb-btn cb-btn-ghost-light cb-btn-sm" href={publicRoute('tracking.guide')}><CircleHelp size={12} /> {t('tracking.help.guide', null, 'How to track guide')}</Link>
                                            <Link className="cb-btn cb-btn-ghost-light cb-btn-sm" href={`${publicRoute('customer.login')}?report=${pkg.internal_id}`}><AlertTriangle size={12} /> {t('tracking.help.report', null, 'Report problem')}</Link>
                                        </div>
                                    </div>

                                    <Link className="cb-btn cb-btn-gold cb-btn-block" href={publicRoute('customer.login')}>
                                        {t('tracking.signin_all', null, 'Sign in for all my shipments')} <ArrowRight size={16} />
                                    </Link>
                                    <small style={{ display: 'block', marginTop: 8, fontSize: 13, color: '#6F767D', textAlign: 'center' }}>
                                        {t('tracking.signin_hint', null, 'Sign in with phone or shipping mark like DCL(AMA-ACCRA-021) + PIN to see all packages and bills.')}
                                    </small>
                                </aside>
                            </div>
                        </div>
                    </div>
                </div>
            )}

            {/* ── Empty state — first visit ──────────────────────────
                Slice 8: the widget's first visit is the search box alone —
                no trust bar, explainer or support CTA. */}
            {!searched && !embed && (
                <>
                    <TrustBar />
                    <section className="cb-section cb-on-paper">
                        <div className="cb-shell">
                            <div className="cb-section-head center">
                                <span className="cb-eyebrow">{t('tracking.explainer.eyebrow', null, 'What you can see')}</span>
                                <h2 className="cb-h2">{t('tracking.explainer.title', null, 'Every stage, recorded once and shown clearly')}</h2>
                                <p className="cb-lead">
                                    {t('tracking.explainer.lead', null, 'Tracking is public so you never have to chase an update. Sign in with your phone number or shipping mark for the full list of shipments registered to you.')}
                                </p>
                            </div>
                            <div className="cb-journey">
                                {stageDefinitions().map((stage, i) => (
                                    <div className={`cb-journey-step ${i < 2 ? 'done' : i === 2 ? 'now' : ''}`} key={stage.key}>
                                        <span className="cb-journey-node">
                                            {i <= 2 ? <Check size={14} /> : <span style={{ fontSize: 14.5, fontWeight: 800 }}>{i + 1}</span>}
                                        </span>
                                        <div>
                                            <h4>{stage.label}</h4>
                                            <p>{stage.hint}</p>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        </div>
                    </section>
                    <SupportCta />
                </>
            )}
            </main>

            {(branded || embed) && (
                /* Slice 7: white-label with attribution — the page wears the
                   company's brand, and the line that makes it trustworthy
                   says who powers it.
                   Slice 8: the widget lives on somebody else's website, so
                   the attribution is never optional there. */
                <p className="cb-track-powered-by no-print">
                    {t('tracking.powered_by', null, 'Powered by')} <a href={publicRoute('marketing.home')}>Spanhaul</a>
                </p>
            )}

            {!embed && <PublicFooter />}
        </div>
    );
}
