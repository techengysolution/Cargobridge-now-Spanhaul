import { Head, Link, useForm } from '@inertiajs/react';
import {
    ArrowRight,
    Clock3,
    Info,
    MessageCircle,
    Search,
    ShieldCheck,
    Smartphone,
} from 'lucide-react';
import { CargobridgeLogo, publicRoute } from '@/Components/PublicSite';

/* ════════════════════════════════════════════════════════════════════
   Customer sign-in — passwordless phone OTP.
   Props from App\Http\Controllers\CustomerPortalController@login:
     status
   ════════════════════════════════════════════════════════════════════ */

export default function Login({ status, whatsappLive = false }) {
    const POINTS = [
        { icon: ShieldCheck, text: 'Only your own packages are ever visible to you.' },
        { icon: Smartphone, text: 'Sign in with your phone number and your personal PIN — knowing the number alone opens nothing.' },
        { icon: Clock3, text: 'Codes expire after ten minutes and work only once.' },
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
                <CargobridgeLogo dark href={publicRoute('tracking.home')} />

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
                        <span className="dot"><MessageCircle size={14} /></span>
                        <strong>Spanhaul</strong>
                    </div>
                    <p>Your Spanhaul sign-in code is</p>
                    <span className="cb-wa-code">482916</span>
                    <time>{whatsappLive ? 'Just now · WhatsApp' : 'On the next screen · in the app'}</time>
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
                            <div className="cb-phone">
                                <span className="cb-phone-flag">🇬🇭 GH +233</span>
                                <input
                                    id="cb-phone"
                                    type="tel"
                                    inputMode="tel"
                                    autoComplete="tel"
                                    value={data.phone}
                                    onChange={event => setData('phone', event.target.value)}
                                    placeholder="e.g. 24 000 0000 or AMA BOATENG-021"
                                    autoFocus
                                    aria-invalid={errors.phone ? 'true' : undefined}
                                    aria-describedby={errors.phone ? 'cb-phone-error' : undefined}
                                />
                            </div>
                            {errors.phone && (
                                <span className="cb-alert cb-alert-error" id="cb-phone-error" role="alert">
                                    <Info size={16} /> <span>{errors.phone}</span>
                                </span>
                            )}
                        </div>

                        <button className="cb-btn cb-btn-gold cb-btn-lg cb-btn-block" type="submit" disabled={processing}>
                            {processing ? 'Sending your code…' : <>Send my login code <ArrowRight size={17} /></>}
                        </button>
                    </form>

                    <p className="cb-form-note">
                        By continuing you agree to receive a one-time authentication message on this number.
                        We never send marketing messages to it.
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
