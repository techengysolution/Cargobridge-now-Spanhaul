import { Head, Link, useForm } from '@inertiajs/react';
import {
    ArrowRight,
    Clock3,
    Info,
    KeyRound,
    MessageCircle,
    Search,
    ShieldCheck,
    Smartphone,
} from 'lucide-react';
import LanguageToggle from '@/Components/LanguageToggle';
import { SpanhaulLogo, publicRoute } from '@/Components/PublicSite';
import InstallAppButton from '@/Components/InstallAppButton';
import { t } from '@/Hooks/useI18n';

/* ════════════════════════════════════════════════════════════════════
   Customer sign-in — phone or special ID, followed by PIN or a
   one-time setup code. Props from CustomerPortalController@login:
     status, whatsappLive
   ════════════════════════════════════════════════════════════════════ */

const HERO_VIDEO = '/media/hero/hero-port-container-ships-720p.mp4';
const HERO_POSTER = '/media/hero/poster-port-container-ships.jpg';

export default function Login({ status, whatsappLive = false, otpLive = false, company = null }) {
    const POINTS = [
        { icon: ShieldCheck, text: t('login.points.private', null, 'Only your own packages are ever visible to you.') },
        { icon: Smartphone, text: t('login.points.pin', null, 'Sign in with your phone number and your personal PIN — knowing the number alone opens nothing.') },
        { icon: Clock3, text: t('login.points.expiry', null, 'First-time setup codes expire after ten minutes and work only once.') },
    ];
    const { data, setData, post, processing, errors } = useForm({ phone: '' });

    const submit = event => {
        event.preventDefault();
        post(publicRoute('customer.request-code'));
    };

    return (
        <div className="cb-site cb-auth cb-auth-hero">
            {/* Full-page background video. The poster shows until the video plays,
                if it cannot autoplay, and for visitors who prefer reduced motion. */}
            <div className="cb-auth-hero-media" aria-hidden="true" style={{ backgroundImage: `url(${HERO_POSTER})` }}>
                <video
                    className="cb-auth-hero-video"
                    src={HERO_VIDEO}
                    poster={HERO_POSTER}
                    autoPlay
                    muted
                    loop
                    playsInline
                    preload="auto"
                    disablePictureInPicture
                />
            </div>
            <Head>
                <title>{t('login.title', null, 'Customer sign in')}</title>
                <meta name="description" content={t('login.meta', null, 'Sign in to your Spanhaul shipments with your phone number and personal PIN.')} />
            </Head>

            {/* ── Brand panel ─────────────────────────────────────── */}
            <aside className="cb-auth-brand">
                {company ? (
                    <div className="company-login-mark" style={{ '--login-accent': company.brand_color }}>
                        {company.logo_data
                            ? <img src={company.logo_data} alt={company.name} loading="lazy" width="56" height="56" />
                            : <span className="company-login-initials">{company.name.slice(0, 2).toUpperCase()}</span>}
                        <strong>{company.name}</strong>
                    </div>
                ) : <SpanhaulLogo dark href={publicRoute('tracking.home')} />}

                <div className="cb-auth-brand-copy">
                    <span className="cb-eyebrow cb-eyebrow-on-dark">{t('login.eyebrow', null, 'Customer portal')}</span>
                    <h2 className="cb-h2">{t('login.headline_a', null, 'All your shipments.')} <span className="cb-mark">{t('login.headline_mark', null, 'One simple view.')}</span></h2>
                    <p>{t('login.body', null, 'Use the phone number your shipping company holds on file and the PIN you chose when joining. For a first sign-in, use your company’s invitation link.')}</p>

                    <ul className="cb-auth-points">
                        {POINTS.map(({ icon: Icon, text }) => (
                            <li key={text}><Icon size={17} /> {text}</li>
                        ))}
                    </ul>
                </div>

                <div className="cb-wa-mock" aria-hidden="true">
                    <div className="cb-wa-mock-head">
                        <span className="dot">{otpLive ? <Smartphone size={14} /> : <KeyRound size={14} />}</span>
                        <strong>{t('login.mock.sender', null, 'Spanhaul secure access')}</strong>
                    </div>
                    <p>{otpLive ? t('login.mock.otp', null, 'Your one-time sign-in code') : t('login.mock.pin', null, 'Your account is protected by your personal PIN')}</p>
                    <span className="cb-wa-code">{otpLive ? '482916' : '••••'}</span>
                    <time>{otpLive ? t('login.mock.otp_note', null, 'Private · single use') : t('login.mock.pin_note', null, 'Phone or special ID + PIN')}</time>
                </div>

                <div className="cb-auth-brand-foot">
                    <span>© {new Date().getFullYear()} Spanhaul</span>
                    <span>·</span>
                    <span>{t('login.tagline', null, 'China–Ghana shipment visibility')}</span>
                </div>
            </aside>

            {/* ── Form panel ──────────────────────────────────────── */}
            <main className="cb-auth-panel">
                <div className="cb-auth-top">
                    <div className="cb-auth-top-actions">
                        <LanguageToggle />
                        <Link className="cb-btn cb-btn-ghost-light cb-btn-sm" href={publicRoute('tracking.home')}>
                            <Search size={15} /> {t('login.track_instead', null, 'Track one package instead')}
                        </Link>
                    </div>
                </div>

                <div className="cb-auth-panel-inner">
                    {company && (
                        <div className="company-login-mobile-brand" style={{ '--login-accent': company.brand_color || '#16324F' }}>
                            {company.logo_data
                                ? <img src={company.logo_data} alt={company.name} loading="lazy" width="40" height="40" />
                                : <span className="company-login-mobile-initials">{company.name.split(' ').map(w => w[0]).filter(Boolean).slice(0, 2).join('').toUpperCase()}</span>}
                            <div>
                                <small>{t('login.eyebrow', null, 'Customer portal')}</small>
                                <strong style={{ color: company.brand_color || '#16324F' }}>{company.name}</strong>
                            </div>
                        </div>
                    )}
                    <div className="cb-auth-head">
                        <span className="cb-eyebrow">{t('login.secure', null, 'Sign in securely')}</span>
                        <h1 className="cb-h2">{t('login.headline', null, 'Enter your phone number')}</h1>
                        <p>{t('login.sub', null, 'Your phone number, or the special ID issued by your company, together with your PIN. Nothing further is required.')}</p>
                        <p style={{ fontSize: 15.5, color: '#6F767D', marginTop: 12 }}>
                            {t('login.invite_hint', null, 'For a first sign-in, request the invitation link from your shipping company: you will link your phone number and set your PIN.')}
                        </p>
                    </div>

                    {status && (
                        <div className="cb-alert cb-alert-info" role="status">
                            <Info size={17} /> <span>{status}</span>
                        </div>
                    )}

                    <form onSubmit={submit} className="cb-col" style={{ gap: 18 }} noValidate>
                        <div className="cb-field">
                            <label htmlFor="cb-phone">{t('login.field_label', null, 'Phone number, or your ID with a company')}</label>
                            <div className="cb-phone cb-identifier">
                                <span className="cb-phone-flag"><KeyRound size={16} /> {t('login.field_flag', null, 'Phone / ID')}</span>
                                <input
                                    id="cb-phone"
                                    type="text"
                                    inputMode="text"
                                    autoComplete="username"
                                    autoCapitalize="characters"
                                    value={data.phone}
                                    onChange={event => setData('phone', event.target.value)}
                                    placeholder={t('login.field_placeholder', null, '024 000 0000 or DCL(AMA-ACCRA-021)')}
                                    autoFocus
                                    aria-invalid={errors.phone ? 'true' : undefined}
                                    aria-describedby={errors.phone ? 'cb-phone-error' : 'cb-phone-help'}
                                />
                            </div>
                            <span className="cb-otp-note" id="cb-phone-help">
                                {t('login.field_help', null, 'Ghana numbers can start with 0 or +233. Your special ID appears on your shipping-company invite.')}
                            </span>
                            {errors.phone && (
                                <span className="cb-alert cb-alert-error" id="cb-phone-error" role="alert">
                                    <Info size={16} /> <span>{errors.phone}</span>
                                </span>
                            )}
                        </div>

                        <button className="cb-btn cb-btn-gold cb-btn-lg cb-btn-block" type="submit" disabled={processing || !data.phone.trim()}>
                            {processing ? t('login.submitting', null, 'Checking your account…') : <>{t('login.submit', null, 'Continue securely')} <ArrowRight size={17} /></>}
                        </button>
                    </form>

                    <p className="cb-form-note">
                        {otpLive
                            ? t('login.note_otp', null, 'If your account needs a code, Spanhaul sends one authentication SMS to your registered phone number. We never use it for marketing.')
                            : t('login.note_pin', null, 'Next, enter your personal PIN. Automatic SMS updates for shipments, bills and payments are enabled company by company; until your company is enabled, every update remains available in the portal.')}
                    </p>

                    <div className="cb-auth-alt">
                        <span>{t('login.alt_question', null, 'Tracking a single package?')}</span>
                        <Link className="cb-link" href={publicRoute('tracking.home')}>
                            <Search size={15} /> {t('login.alt_link', null, 'Track without signing in')} <ArrowRight size={15} />
                        </Link>
                    </div>
                </div>
                {company && (
                    <div className="login-install"><InstallAppButton className="on-light" companyOnly company={company} /></div>
                )}
            </main>
        </div>
    );
}
