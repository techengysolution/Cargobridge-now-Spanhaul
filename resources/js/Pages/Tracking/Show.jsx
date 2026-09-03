import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowRight,
    Box,
    Building2,
    Check,
    CircleHelp,
    History,
    Mail,
    MapPin,
    PackageSearch,
    Phone,
    Plane,
    Search,
    SearchX,
    ShieldCheck,
    Ship,
    Warehouse,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import {
    PublicFooter,
    PublicHeader,
    PublicMethodBadge,
    PublicStatusBadge,
    SupportCta,
    TrustBar,
    campaignHref,
    formatWhen,
    publicRoute,
    publicStatusLabel,
} from '@/Components/PublicSite';

/* ════════════════════════════════════════════════════════════════════
   Public tracking — track.techengysolutions.com/
   Props come from App\Http\Controllers\TrackingController@show:
     query, searched, package|null
   ════════════════════════════════════════════════════════════════════ */

/** The five-stage rail shown above a found package. */
const STAGES = [
    { match: ['package_expected', 'expected'], label: 'Expected', hint: 'Registered by importer' },
    { match: ['received', 'verified'], label: 'China warehouse', hint: 'Physically verified' },
    { match: ['assigned', 'batch', 'loading', 'loaded'], label: 'Ready to ship', hint: 'Batch & loading' },
    { match: ['transit', 'departed'], label: 'In transit', hint: 'China → Ghana' },
    { match: ['arrived', 'customs', 'ready', 'delivered', 'collected', 'released'], label: 'Ghana handover', hint: 'Arrival to collection' },
];

function stageIndex(status = '') {
    const s = String(status).toLowerCase();
    let index = 0;
    STAGES.forEach((stage, i) => {
        if (stage.match.some(token => s.includes(token))) index = Math.max(index, i);
    });
    return index;
}

function JourneyRail({ status }) {
    const current = stageIndex(status);
    return (
        <div className="cb-journey" style={{ marginTop: 4 }}>
            {STAGES.map((stage, i) => (
                <div
                    className={`cb-journey-step ${i < current ? 'done' : i === current ? 'now' : ''}`}
                    key={stage.label}
                >
                    <span className="cb-journey-node">
                        {i <= current ? <Check size={14} /> : <span style={{ fontSize: 11, fontWeight: 800 }}>{i + 1}</span>}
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


export default function Show({ query, searched, package: pkg }) {
    const [value, setValue] = useState(query || '');
    const searchInputRef = useRef(null);

    useEffect(() => {
        if (!searched && window.matchMedia?.('(min-width: 681px)').matches) {
            searchInputRef.current?.focus({ preventScroll: true });
        }
    }, [searched]);

    const submit = event => {
        event.preventDefault();
        window.spanhaulTrack && window.spanhaulTrack('track_search');
        router.get(publicRoute('tracking.home'), { q: value }, { preserveState: false, replace: true });
    };

    const eta = pkg?.batch?.estimated_arrival_at ? formatWhen(pkg.batch.estimated_arrival_at) : null;
    const company = pkg?.company || null;
    const TransitIcon = pkg?.shipping_method === 'sea' ? Ship : Plane;

    return (
        <div className="cb-site">
            <Head>
                <title>{pkg ? `Tracking ${pkg.internal_id}` : 'Track your package · Spanhaul China–Ghana cargo view'}</title>
                <meta
                    head-key="description"
                    name="description"
                    content="Track a shipment from the China warehouse to final collection in Ghana. Enter the tracking number from your supplier or platform, or your package ID, to see every recorded stage."
                />
                <meta head-key="robots" name="robots" content={searched ? 'noindex, follow' : 'index, follow'} />
                <meta property="og:title" content="Track your package · Spanhaul China–Ghana cargo view" />
                <meta property="og:description" content="Enter the tracking number from your supplier or platform, or your package ID, to follow each recorded stage from the China warehouse to Ghana handover." />
                <meta property="og:type" content="website" />
                <meta property="og:url" content={publicRoute('tracking.home')} />
                <meta property="og:image" content="https://track.techengysolutions.com/images/spanhaul-og.png" />
                <meta name="twitter:card" content="summary_large_image" />
                <link head-key="canonical" rel="canonical" href={publicRoute('tracking.home')} />
            </Head>

            <PublicHeader />

            <main id="main-content">
            {/* ── Search hero ──────────────────────────────────────── */}
            <section className="cb-hero cb-track-hero" id="track">
                <div className="cb-shell cb-track-hero-inner">
                    <aside className="cb-track-b2b-banner" aria-label="Spanhaul for shipping companies">
                        <span className="cb-track-b2b-icon"><Building2 size={20} aria-hidden="true" /></span>
                        <div>
                            <strong>Run a China–Ghana shipping company?</strong>
                            <p>Manage receiving, batches, importer updates and handover in one company-isolated workspace.</p>
                        </div>
                        <Link href={campaignHref('marketing.companies', 'tracking-b2b-banner', 'tracking-audience-split')}>See the operations platform <ArrowRight size={15} /></Link>
                    </aside>
                    <span className="cb-eyebrow cb-eyebrow-on-dark">Shipment visibility</span>

                    <h1 className="cb-h1">
                        Track your <span className="cb-mark">package</span>
                    </h1>

                    <p className="cb-lead">
                        Follow your shipment from the China warehouse to final collection in Ghana.
                        Enter the tracking number from the supplier or platform you bought from —
                        or the package ID your shipping company gave you.
                    </p>

                    <form className="cb-track-search" onSubmit={submit} role="search">
                        <Search size={21} aria-hidden="true" />
                        <label htmlFor="cb-track-input" className="sr-only" style={{ position: 'absolute', width: 1, height: 1, overflow: 'hidden', clip: 'rect(0 0 0 0)' }}>
                            Tracking number or package ID
                        </label>
                        <input
                            ref={searchInputRef}
                            id="cb-track-input"
                            value={value}
                            onChange={event => setValue(event.target.value)}
                            placeholder="e.g. YT7939342259138"
                            autoComplete="off"
                            spellCheck="false"
                        />
                        <button className="cb-btn cb-btn-gold" type="submit" disabled={!value.trim()}>
                            Track package <ArrowRight size={16} />
                        </button>
                    </form>

                    <span className="cb-track-hint">
                        <ShieldCheck size={15} />
                        Personal and internal details stay private — only shipment stages are shown.
                    </span>
                    <p className="cb-track-first-time">
                        First time here? Your shipping company can send you a private invitation link so you can set a PIN.{' '}
                        <Link href={publicRoute('customer.login')}>Already invited? Open importer sign in.</Link>
                    </p>
                </div>
            </section>

            {/* ── Not found ────────────────────────────────────────── */}
            {searched && !pkg && (
                <div className="cb-shell">
                    <div className="cb-notfound">
                        <span className="cb-notfound-icon"><SearchX size={28} /></span>
                        <h2>We couldn’t find that package</h2>
                        <p>
                            Nothing is recorded for <code>{query}</code>. Check the tracking number from your
                            supplier or platform, or the package ID from your shipping company, and try
                            again — or sign in with your phone number to see every shipment registered to you.
                        </p>
                        <div className="cb-row" style={{ marginTop: 8 }}>
                            <Link className="cb-btn cb-btn-gold" href={publicRoute('customer.login')}>
                                Sign in instead <ArrowRight size={16} />
                            </Link>
                            <button
                                className="cb-btn cb-btn-ghost-light"
                                type="button"
                                onClick={() => document.getElementById('cb-track-input')?.focus()}
                            >
                                Try another ID
                            </button>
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
                                    <span className="cb-eyebrow">Package {pkg.internal_id}</span>
                                    <h2 className="cb-h2">{pkg.description || 'Your shipment'}</h2>
                                    <div className="cb-result-badges">
                                        <PublicStatusBadge status={pkg.current_status} />
                                        <PublicMethodBadge method={pkg.shipping_method} />
                                    </div>
                                </div>

                                <div className="cb-result-eta">
                                    <small>Current stage</small>
                                    <strong>{publicStatusLabel(pkg.current_status)}</strong>
                                    <span>{eta ? `Estimated arrival ${eta}` : 'Stage updates enabled'}</span>
                                </div>
                            </div>

                            <div className="cb-result-body">
                                <div className="cb-result-timeline">
                                    <div className="cb-row" style={{ justifyContent: 'space-between', gap: 18 }}>
                                        <h3><History size={16} /> Package journey</h3>
                                        <div className="cb-row" style={{ gap: 10 }}>
                                            <span className="cb-method"><Warehouse size={14} /> China</span>
                                            <TransitIcon size={16} style={{ color: 'var(--cb-gold-deep)' }} />
                                            <span className="cb-method"><MapPin size={14} /> Ghana</span>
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
                                                            {index === 0 && <span className="cb-now-pill">Current</span>}
                                                        </strong>
                                                        <p>{item.note || item.location || 'Shipment update recorded'}</p>
                                                        <time dateTime={item.date || undefined}>
                                                            {formatWhen(item.date, true) || 'Timestamp pending'}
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
                                                    <strong>Registered <span className="cb-now-pill">Current</span></strong>
                                                    <p>This package is expected at the China warehouse. Further stages appear as soon as it is received and verified.</p>
                                                    {pkg.received_at && <time dateTime={pkg.received_at}>Received {formatWhen(pkg.received_at, true)}</time>}
                                                </div>
                                            </div>
                                        </div>
                                    )}
                                </div>

                                <aside className="cb-result-aside">
                                    {pkg.company && (
                                        <div className="brand-chip" style={{ marginBottom: 4 }}>
                                            {pkg.company.logo_data ? <img className="company-logo-sm" src={pkg.company.logo_data} alt={`${pkg.company.name} logo`} /> : null}
                                            <strong style={pkg.company.brand_color ? { color: pkg.company.brand_color } : undefined}>{pkg.company.name}</strong>
                                        </div>
                                    )}
                                    <div className="cb-facts">
                                        <h3><PackageSearch size={16} /> Package details</h3>
                                        <dl>
                                            <div>
                                                <dt>Package ID</dt>
                                                <dd>{pkg.internal_id}</dd>
                                            </div>
                                            <div>
                                                <dt>Shipping method</dt>
                                                <dd>{pkg.shipping_method ? `${publicStatusLabel(pkg.shipping_method)} freight` : 'Pending'}</dd>
                                            </div>
                                            <div>
                                                <dt>Recorded weight</dt>
                                                <dd>{pkg.actual_weight ? `${pkg.actual_weight} kg` : 'Pending receipt'}</dd>
                                            </div>
                                            <div>
                                                <dt>Shipment batch</dt>
                                                <dd>{pkg.batch?.reference || 'Not assigned'}</dd>
                                            </div>
                                            <div>
                                                <dt>Estimated arrival</dt>
                                                <dd>{eta || 'To be published'}</dd>
                                            </div>
                                        </dl>
                                    </div>

                                    <div className="cb-help-card">
                                        <div>
                                            <CircleHelp size={18} />
                                            <div>
                                                <strong>Need help with this shipment?</strong>
                                                <p>
                                                    {company?.name
                                                        ? `Contact ${company.name} using the details below.`
                                                        : 'Contact your shipping company using the details in your registration message.'}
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
                                    </div>

                                    <Link className="cb-btn cb-btn-ghost-light cb-btn-block" href={publicRoute('customer.login')}>
                                        Sign in for all my shipments <ArrowRight size={16} />
                                    </Link>
                                </aside>
                            </div>
                        </div>
                    </div>
                </div>
            )}

            {/* ── Empty state — first visit ────────────────────────── */}
            {!searched && (
                <>
                    <TrustBar />
                    <section className="cb-section cb-on-paper">
                        <div className="cb-shell">
                            <div className="cb-section-head center">
                                <span className="cb-eyebrow">What you can see</span>
                                <h2 className="cb-h2">Every stage, recorded once and shown clearly</h2>
                                <p className="cb-lead">
                                    Tracking is public so you never have to chase an update. Sign in with your
                                    phone number for the full list of shipments registered to you.
                                </p>
                            </div>
                            <div className="cb-journey">
                                {STAGES.map((stage, i) => (
                                    <div className={`cb-journey-step ${i < 2 ? 'done' : i === 2 ? 'now' : ''}`} key={stage.label}>
                                        <span className="cb-journey-node">
                                            {i <= 2 ? <Check size={14} /> : <span style={{ fontSize: 11, fontWeight: 800 }}>{i + 1}</span>}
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

            <PublicFooter />
        </div>
    );
}
