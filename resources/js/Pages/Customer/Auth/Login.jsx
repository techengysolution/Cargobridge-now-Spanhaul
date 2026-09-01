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
import { SpanhaulLogo, publicRoute } from '@/Components/PublicSite';

/* ════════════════════════════════════════════════════════════════════
   Customer sign-in — phone or special ID, followed by PIN or a
   one-time setup code. Props from CustomerPortalController@login:
     status, whatsappLive
   ════════════════════════════════════════════════════════════════════ */

export default function Login({ status, whatsappLive = false }) {
    const POINTS = [
        { icon: ShieldCheck, text: 'Only your own packages are ever visible to you.' },
        { icon: Smartphone, text: 'Sign in with your phone number and your personal PIN — knowing the number alone opens nothing.' },
        { icon: Clock3, text: 'First-time setup codes expire after ten minutes and work only once.' },
    ];
    const { data, setData, post, processing, errors } = useForm({ phone: '' });

    const submit = event => {
        event.preventDefault();
        post(publicRoute('customer.request-code'));
    };

    return (
        <div className="cb-site cb-auth">
            <Head>
                <title>Customer sign in</title>
                <meta name="description" content="Sign in to your Spanhaul shipments with your phone number and personal PIN." />
            </Head>

            {/* ── Brand panel ─────────────────────────────────────── */}
            <aside className="cb-auth-brand">
                <SpanhaulLogo dark href={publicRoute('tracking.home')} />

                <div className="cb-auth-brand-copy">
                    <span className="cb-eyebrow cb-eyebrow-on-dark">Customer portal</span>
                    <h2 className="cb-h2">All your shipments. <span className="cb-mark">One simple view.</span></h2>
                    <p>
                        Use the phone number your shipping company has on file, and the PIN you chose
                        when joining. First time here? Your company’s invite link gets you set up.
                    </p>

                    <ul className="cb-auth-points">
                        {POINTS.map(({ icon: Icon, text }) => (
                            <li key={text}><Icon size={17} /> {text}</li>
                        ))}
                    </ul>
                </div>

                <div className="cb-wa-mock" aria-hidden="true">
                    <div className="cb-wa-mock-head">
                        <span className="dot">{whatsappLive ? <MessageCircle size={14} /> : <KeyRound size={14} />}</span>
                        <strong>Spanhaul secure access</strong>
                    </div>
                    <p>{whatsappLive ? 'Your one-time sign-in code' : 'Your account is protected by your personal PIN'}</p>
                    <span className="cb-wa-code">{whatsappLive ? '482916' : '••••'}</span>
                    <time>{whatsappLive ? 'Private · single use' : 'Phone or special ID + PIN'}</time>
                </div>

                <div className="cb-auth-brand-foot">
                    <span>© {new Date().getFullYear()} Spanhaul</span>
                    <span>·</span>
                    <span>China–Ghana shipment visibility</span>
                </div>
            </aside>

            {/* ── Form panel ──────────────────────────────────────── */}
            <main className="cb-auth-panel">
                <div className="cb-auth-top">
                    <Link className="cb-btn cb-btn-ghost-light cb-btn-sm" href={publicRoute('tracking.home')}>
                        <Search size={15} /> Track one package instead
                    </Link>
                </div>

                <div className="cb-auth-panel-inner">
                    <div className="cb-auth-head">
                        <span className="cb-eyebrow">Sign in securely</span>
                        <h1 className="cb-h2">Enter your phone number</h1>
                        <p>Your phone number (or the special ID a company gave you) plus your PIN — that’s the whole sign-in.</p>
                        <p style={{ fontSize: 12.5, color: '#69768a', marginTop: 12 }}>
                            First time here? Ask your shipping company for your invite link — you’ll
                            link your phone number and choose your PIN.
                        </p>
                    </div>

                    {status && (
                        <div className="cb-alert cb-alert-info" role="status">
                            <Info size={17} /> <span>{status}</span>
                        </div>
                    )}

                    <form onSubmit={submit} className="cb-col" style={{ gap: 18 }} noValidate>
                        <div className="cb-field">
                            <label htmlFor="cb-phone">Phone number, or your ID with a company</label>
                            <div className="cb-phone cb-identifier">
                                <span className="cb-phone-flag"><KeyRound size={16} /> Phone / ID</span>
                                <input
                                    id="cb-phone"
                                    type="text"
                                    inputMode="text"
                                    autoComplete="username"
                                    autoCapitalize="characters"
                                    value={data.phone}
                                    onChange={event => setData('phone', event.target.value)}
                                    placeholder="024 000 0000 or DCL(AMA-ACCRA-021)"
                                    autoFocus
                                    aria-invalid={errors.phone ? 'true' : undefined}
                                    aria-describedby={errors.phone ? 'cb-phone-error' : 'cb-phone-help'}
                                />
                            </div>
                            <span className="cb-otp-note" id="cb-phone-help">
                                Ghana numbers can start with 0 or +233. Your special ID appears on your shipping-company invite.
                            </span>
                            {errors.phone && (
                                <span className="cb-alert cb-alert-error" id="cb-phone-error" role="alert">
                                    <Info size={16} /> <span>{errors.phone}</span>
                                </span>
                            )}
                        </div>

                        <button className="cb-btn cb-btn-gold cb-btn-lg cb-btn-block" type="submit" disabled={processing || !data.phone.trim()}>
                            {processing ? 'Checking your account…' : <>Continue securely <ArrowRight size={17} /></>}
                        </button>
                    </form>

                    <p className="cb-form-note">
                        {whatsappLive
                            ? 'If your account needs a code, Spanhaul sends one authentication message to your registered WhatsApp number. We never use it for marketing.'
                            : 'Next, enter your personal PIN. Automatic WhatsApp shipment, bill and payment updates are coming soon; until Meta approval is complete, every update remains available securely inside the app.'}
                    </p>

                    <div className="cb-auth-alt">
                        <span>Only checking one package?</span>
                        <Link className="cb-link" href={publicRoute('tracking.home')}>
                            <Search size={15} /> Track it without signing in <ArrowRight size={15} />
                        </Link>
                    </div>
                </div>
            </main>
        </div>
    );
}
