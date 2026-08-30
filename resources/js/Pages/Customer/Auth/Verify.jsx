import { Head, Link, useForm } from '@inertiajs/react';
import {
    ArrowLeft,
    ArrowRight,
    Check,
    Clock3,
    Info,
    KeyRound,
    MessageCircle,
    ShieldCheck,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { CargobridgeLogo, publicRoute } from '@/Components/PublicSite';

/* ════════════════════════════════════════════════════════════════════
   Customer OTP verification.
   Props from App\Http\Controllers\CustomerPortalController@verify:
     phone, status, previewCode   (previewCode only while the app runs
     in test mode with CUSTOMER_OTP_PREVIEW=true)
   ════════════════════════════════════════════════════════════════════ */

const LENGTH = 6;
const EMPTY = Array(LENGTH).fill('');

export default function Verify({ phone, status, previewCode, branding = null }) {
    const { post, processing, errors, clearErrors } = useForm({ code: '' });

    // Positional slots so a box in the middle can be edited without the
    // remaining digits shifting underneath the user.
    const [slots, setSlots] = useState(EMPTY);
    const boxes = useRef([]);

    const code = slots.join('');
    const complete = code.length === LENGTH;

    // Focus the first box on mount.
    useEffect(() => { boxes.current[0]?.focus(); }, []);

    const setSlot = (index, char) => {
        setSlots(current => {
            const next = [...current];
            next[index] = char;
            return next;
        });
        clearErrors('code');
    };

    const focusAt = index => boxes.current[Math.max(0, Math.min(index, LENGTH - 1))]?.focus();

    /** Handles typing, and paste / autofill of a whole code at once. */
    const writeFrom = (index, raw) => {
        const cleaned = String(raw).replace(/\D/g, '');
        if (!cleaned) return;
        setSlots(current => {
            const next = [...current];
            [...cleaned].slice(0, LENGTH - index).forEach((char, offset) => { next[index + offset] = char; });
            return next;
        });
        clearErrors('code');
        focusAt(index + cleaned.length);
    };

    const submit = event => {
        event.preventDefault();
        if (complete) post(publicRoute('customer.confirm-code'), { data: { code } });
    };

    const lastFour = phone ? String(phone).slice(-4) : null;

    return (
        <div className="cb-site cb-auth">
            <Head>
                <title>Verify your phone</title>
                <meta name="robots" content="noindex" />
            </Head>

            {/* ── Brand panel ─────────────────────────────────────── */}
            <aside className="cb-auth-brand">
                <CargobridgeLogo dark href={publicRoute('tracking.home')} />

                <div className="cb-auth-brand-copy">
                    {branding && (
                        <div className="brand-chip" style={{ marginBottom: 8 }}>
                            {branding.logo_data ? <img className="company-logo-sm" src={branding.logo_data} alt={`${branding.name} logo`} /> : null}
                            <strong style={{ color: branding.brand_color || '#fff' }}>{branding.name}</strong>
                        </div>
                    )}
                    <span className="cb-eyebrow cb-eyebrow-on-dark">One-time verification</span>
                    <h2 className="cb-h2">Check your <span className="cb-mark">WhatsApp.</span></h2>
                    <p>
                        We sent a six-digit code to the number
                        {lastFour ? <> ending in <strong style={{ color: '#fff' }}> {lastFour}</strong></> : ' on file'}.
                        It expires after ten minutes.
                    </p>

                    <ul className="cb-auth-points">
                        <li><ShieldCheck size={17} /> Codes are single-use and stored hashed.</li>
                        <li><Clock3 size={17} /> After five attempts we ask you to request a new code.</li>
                        <li><Check size={17} /> Nothing about your cargo is revealed by this page.</li>
                    </ul>
                </div>

                <div className="cb-wa-mock" aria-hidden="true">
                    <div className="cb-wa-mock-head">
                        <span className="dot"><MessageCircle size={14} /></span>
                        <strong>Spanhaul</strong>
                    </div>
                    <p>Your Spanhaul sign-in code is</p>
                    <span className="cb-wa-code">{previewCode || '••••••'}</span>
                    <time>{previewCode ? 'On-screen code · WhatsApp not linked yet' : 'Just now · WhatsApp'}</time>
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
                    <Link className="cb-btn cb-btn-ghost-light cb-btn-sm" href={publicRoute('customer.login')}>
                        <ArrowLeft size={15} /> Change number
                    </Link>
                </div>

                <div className="cb-auth-panel-inner">
                    <div className="cb-auth-head">
                        <span className="cb-eyebrow"><KeyRound size={14} /> Enter your code</span>
                        <h1 className="cb-h2">Verify your phone</h1>
                        <p>Type the six-digit code from WhatsApp. We’ll open your shipments as soon as it matches.</p>
                    </div>

                    {status && (
                        <div className="cb-alert cb-alert-info" role="status">
                            <Info size={17} /> <span>{status}</span>
                        </div>
                    )}

                    {previewCode && (
                        <div className="cb-alert cb-alert-gold" role="status">
                            <Info size={17} />
                            <span>
                                <strong>Test mode.</strong> WhatsApp sending is switched off, so your code is
                                shown here instead: <strong>{previewCode}</strong>
                            </span>
                        </div>
                    )}

                    <form onSubmit={submit} className="cb-col" style={{ gap: 18 }} noValidate>
                        <div className="cb-field">
                            <span className="cb-field-label" id="cb-otp-label">Six-digit code</span>

                            <div
                                className="cb-otp"
                                role="group"
                                aria-labelledby="cb-otp-label"
                                onPaste={event => {
                                    event.preventDefault();
                                    writeFrom(0, event.clipboardData.getData('text'));
                                }}
                            >
                                {slots.map((digit, index) => (
                                    <input
                                        key={index}
                                        ref={node => { boxes.current[index] = node; }}
                                        className={digit ? 'filled' : ''}
                                        type="text"
                                        inputMode="numeric"
                                        autoComplete={index === 0 ? 'one-time-code' : 'off'}
                                        maxLength={1}
                                        value={digit}
                                        aria-label={`Digit ${index + 1} of ${LENGTH}`}
                                        aria-invalid={errors.code ? 'true' : undefined}
                                        onChange={event => {
                                            const value = event.target.value;
                                            // Replacing a filled box with one digit, or typing into an empty one.
                                            if (value.length > 1) writeFrom(index, value);
                                            else setSlot(index, value.replace(/\D/g, ''));
                                            if (value) focusAt(index + 1);
                                        }}
                                        onKeyDown={event => {
                                            if (event.key === 'Backspace') {
                                                event.preventDefault();
                                                if (slots[index]) setSlot(index, '');
                                                else if (index > 0) { setSlot(index - 1, ''); focusAt(index - 1); }
                                            }
                                            if (event.key === 'ArrowLeft' && index > 0) focusAt(index - 1);
                                            if (event.key === 'ArrowRight' && index < LENGTH - 1) focusAt(index + 1);
                                        }}
                                    />
                                ))}
                            </div>

                            {errors.code && (
                                <span className="cb-alert cb-alert-error" role="alert">
                                    <Info size={16} /> <span>{errors.code}</span>
                                </span>
                            )}

                            <span className="cb-otp-note">
                                {complete ? 'Code complete — open your shipments.' : `${code.length} of ${LENGTH} digits entered.`}
                            </span>
                        </div>

                        <button className="cb-btn cb-btn-gold cb-btn-lg cb-btn-block" type="submit" disabled={processing || !complete}>
                            {processing ? 'Verifying…' : <>Open my shipments <ArrowRight size={17} /></>}
                        </button>
                    </form>

                    <div className="cb-auth-alt">
                        <span>Didn’t get the code after a few minutes?</span>
                        <Link className="cb-link" href={publicRoute('customer.login')}>
                            <MessageCircle size={15} /> Send a new code <ArrowRight size={15} />
                        </Link>
                    </div>
                </div>
            </main>
        </div>
    );
}
