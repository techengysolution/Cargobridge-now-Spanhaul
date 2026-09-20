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
import AiChatbot from '@/Components/AiChatbot';
import { availableLocales, i18nState, t } from '@/Hooks/useI18n';
import LanguageToggle from '@/Components/LanguageToggle';

/* ════════════════════════════════════════════════════════════════════
   Public tracking — track.techengysolutions.com/
   Props come from App\Http\Controllers\TrackingController@show:
     query, searched, package|null

   Every label is resolved through t() against lang/<locale>.json, with the
   English copy kept inline as the fallback. That means:
     · a 中文 browser, a ?lang=zh link, or the switcher in the header all
       render this page in Chinese, with no separate URL to cache;
     · a missing or renamed key degrades to the English sentence rather than
       printing a raw key on an importer's phone.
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

export default function Show({ query, searched, package: pkg, eta: etaPred = null }) {
    const [value, setValue] = useState(query || '');
    const searchInputRef = useRef(null);
    const { locale } = i18nState();
    const showSwitcher = availableLocales().length > 1;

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

    const eta = pkg?.batch?.estimated_arrival_at ? formatWhen(pkg.batch.estimated_arrival_at) : (etaPred?.avg_date || null);
    const company = pkg?.company || null;
    const aiEta = etaPred;
    const TransitIcon = pkg?.shipping_method === 'sea' ? Ship : Plane;

    return (
        <div className="cb-site" lang={locale === 'zh' ? 'zh-CN' : undefined}>
            <Head>
                <title>{pkg ? t('tracking.title_found', { id: pkg.internal_id }, `Tracking ${pkg.internal_id}`) : t('tracking.title_default', null, 'Track your package · Spanhaul China–Ghana cargo view')}</title>
                <meta
                    head-key="description"
                    name="description"
                    content={t('tracking.meta_description', null, 'Track a shipment from the China warehouse to final collection in Ghana. Enter the tracking number from your supplier or platform, or your package ID, to see every recorded stage.')}
                />
                <meta head-key="robots" name="robots" content={searched ? 'noindex, follow' : 'index, follow'} />
                <meta property="og:title" content={t('tracking.title_default', null, 'Track your package · Spanhaul China–Ghana cargo view')} />
                <meta property="og:description" content={t('tracking.og_description', null, 'Enter the tracking number from your supplier or platform, or your package ID, to follow each recorded stage from the China warehouse to Ghana handover.')} />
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
                    {showSwitcher && (
                        <div className="cb-track-lang-row">
                            <LanguageToggle className="lang-toggle-tracking" label={t('language.switch_to', null, 'Switch language')} />
                        </div>
                    )}
                    <aside className="cb-track-b2b-banner" aria-label={t('tracking.b2b.title', null, 'Spanhaul for shipping companies')}>
                        <span className="cb-track-b2b-icon"><Building2 size={20} aria-hidden="true" /></span>
                        <div>
                            <strong>{t('tracking.b2b.title', null, 'Run a China–Ghana shipping company?')}</strong>
                            <p>{t('tracking.b2b.body', null, 'Manage receiving, batches, importer updates and handover in one company-isolated workspace.')}</p>
                        </div>
                        <Link href={campaignHref('marketing.companies', 'tracking-b2b-banner', 'tracking-audience-split')}>{t('tracking.b2b.cta', null, 'See the operations platform')} <ArrowRight size={15} /></Link>
                    </aside>
                    <span className="cb-eyebrow cb-eyebrow-on-dark">{t('tracking.eyebrow', null, 'Shipment visibility')}</span>

                    <h1 className="cb-h1">
                        {t('tracking.heading_a', null, 'Track your')} <span className="cb-mark">{t('tracking.heading_mark', null, 'package')}</span>
                    </h1>

                    <p className="cb-lead">
                        {t('tracking.lead', null, 'Follow your shipment from the China warehouse to final collection in Ghana. Enter the tracking number from the supplier or platform you bought from — or the package ID your shipping company gave you.')}
                    </p>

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
                            placeholder={t('tracking.search_placeholder', null, 'e.g. YT7939342259138')}
                            autoComplete="off"
                            spellCheck="false"
                        />
                        <button className="cb-btn cb-btn-gold" type="submit" disabled={!value.trim()}>
                            {t('tracking.submit', null, 'Track package')} <ArrowRight size={16} />
                        </button>
                    </form>

                    <span className="cb-track-hint">
                        <ShieldCheck size={15} />
                        {t('tracking.privacy_note', null, 'Personal and internal details stay private — only shipment stages are shown.')}
                    </span>
                    <p className="cb-track-first-time">
                        {t('tracking.first_time', null, 'First time here? Your shipping company can send you a private invitation link so you can set a PIN.')}{' '}
                        <Link href={publicRoute('customer.login')}>{t('tracking.first_time_link', null, 'Already invited? Open importer sign in.')}</Link>
                    </p>
                </div>
            </section>

            {/* ── Not found ────────────────────────────────────────── */}
            {searched && !pkg && (
                <div className="cb-shell">
                    <div className="cb-notfound">
                        <span className="cb-notfound-icon"><SearchX size={28} /></span>
                        <h2>{t('tracking.notfound_title', null, 'We couldn’t find that package')}</h2>
                        <p>
                            {t('tracking.notfound_body', { query }, `Nothing is recorded for ${query}. Check the tracking number from your supplier or platform, or the package ID from your shipping company, and try again — or sign in with your phone number to see every shipment registered to you.`)}
                        </p>
                        <div className="cb-row" style={{ marginTop: 8 }}>
                            <Link className="cb-btn cb-btn-gold" href={publicRoute('customer.login')}>
                                {t('tracking.notfound_signin', null, 'Sign in instead')} <ArrowRight size={16} />
                            </Link>
                            <button
                                className="cb-btn cb-btn-ghost-light"
                                type="button"
                                onClick={() => document.getElementById('cb-track-input')?.focus()}
                            >
                                {t('tracking.notfound_retry', null, 'Try another ID')}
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
                                    <span className="cb-eyebrow">{t('tracking.package_label', null, 'Package')} {pkg.internal_id}</span>
                                    <h2 className="cb-h2">{pkg.description || t('tracking.default_description', null, 'Your shipment')}</h2>
                                    <div className="cb-result-badges">
                                        <PublicStatusBadge status={pkg.current_status} />
                                        <PublicMethodBadge method={pkg.shipping_method} />
                                    </div>
                                </div>

                                <div className="cb-result-eta">
                                    <small>{t('tracking.current_stage', null, 'Current stage')}</small>
                                    <strong>{publicStatusLabel(pkg.current_status)}</strong>
                                    <span>{eta ? `${t('tracking.eta_prefix', null, 'Estimated arrival')} ${eta}` : t('tracking.stage_updates_on', null, 'Stage updates enabled')}</span>
                                    {aiEta && <small style={{display:'block', marginTop:6, fontSize:11, color: aiEta.is_delayed ? '#dc2626' : '#64748b'}}>{aiEta.is_delayed ? `⚠ Delayed — ${aiEta.days_in_transit} days in transit (expected ${aiEta.avg_date})` : `Predicted ${aiEta.avg_date} (${aiEta.min_date} - ${aiEta.max_date}) · ${aiEta.method.toUpperCase()} · ${aiEta.days_in_transit !== null ? aiEta.days_in_transit+' days' : ''} ${aiEta.source==='historical' ? `· Based on your last ${aiEta.historical_count} shipments` : ''}`}</small>}
                                </div>
                            </div>
                            {aiEta?.is_delayed && (
                                <div style={{marginTop:12, background:'#fef2f2', border:'1px solid #fecaca', borderRadius:8, padding:12, fontSize:12, color:'#991b1b'}}>
                                    <strong>⚠ {t('tracking.delay_notice', null, 'Delay notice')}</strong> — {t('tracking.delay_body', { avg: aiEta.avg_date, days: aiEta.days_in_transit }, `This shipment was expected around ${aiEta.avg_date} and has been in transit for ${aiEta.days_in_transit} days. We are following up with the carrier.`)} 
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
                                                        {/* The note is typed by staff, so it is shown as written —
                                                            translating warehouse prose is not on offer; the status
                                                            label above it is. */}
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
                                            {pkg.company.logo_data ? <img className="company-logo-sm" src={pkg.company.logo_data} alt={`${pkg.company.name} logo`} /> : null}
                                            <strong style={pkg.company.brand_color ? { color: pkg.company.brand_color } : undefined}>{pkg.company.name}</strong>
                                        </div>
                                    )}
                                    <div className="cb-facts">
                                        <h3><PackageSearch size={16} /> {t('tracking.details_title', null, 'Package details')}</h3>
                                        <dl>
                                            <div>
                                                <dt>{t('tracking.details.package_id', null, 'Package ID')}</dt>
                                                <dd>{pkg.internal_id}</dd>
                                            </div>
                                            <div>
                                                <dt>{t('tracking.details.method', null, 'Shipping method')}</dt>
                                                <dd>{pkg.shipping_method ? `${publicStatusLabel(pkg.shipping_method)} ${t('tracking.values.freight', null, 'freight')}` : t('tracking.values.pending', null, 'Pending')}</dd>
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
                                                <dd>{eta || t('tracking.values.to_be_published', null, 'To be published')}</dd>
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
                                    </div>

                                    <Link className="cb-btn cb-btn-ghost-light cb-btn-block" href={publicRoute('customer.login')}>
                                        {t('tracking.signin_all', null, 'Sign in for all my shipments')} <ArrowRight size={16} />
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
                                <span className="cb-eyebrow">{t('tracking.explainer.eyebrow', null, 'What you can see')}</span>
                                <h2 className="cb-h2">{t('tracking.explainer.title', null, 'Every stage, recorded once and shown clearly')}</h2>
                                <p className="cb-lead">
                                    {t('tracking.explainer.lead', null, 'Tracking is public so you never have to chase an update. Sign in with your phone number for the full list of shipments registered to you.')}
                                </p>
                            </div>
                            <div className="cb-journey">
                                {stageDefinitions().map((stage, i) => (
                                    <div className={`cb-journey-step ${i < 2 ? 'done' : i === 2 ? 'now' : ''}`} key={stage.key}>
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

            <AiChatbot pkg={pkg} />

            <PublicFooter />
        </div>
    );
}
