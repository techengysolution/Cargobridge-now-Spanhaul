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
import { SpanhaulLogo, publicRoute } from '@/Components/PublicSite';
import { tu } from '@/Hooks/useI18n';

/* ════════════════════════════════════════════════════════════════════
   Customer verification.
     codeSent  = a one-time code was issued (first-time setup, or a brand-new
                 device). If true, the code entry is shown; otherwise a
                 returning importer on a trusted device just enters their PIN.
   Props from App\Http\Controllers\CustomerPortalController@verify:
     phone, status, previewCode, hasPin, codeSent, branding
   ════════════════════════════════════════════════════════════════════ */

const LENGTH = 6;
const EMPTY = Array(LENGTH).fill('');

export default function Verify({ phone, status, previewCode, hasPin = false, codeSent = false, branding = null }) {
    const { post, processing, errors, clearErrors, setData } = useForm({ code: '' });
    const pinForm = useForm({ pin: '' });

    // Show the code form when a code is expected (new device / first setup).
    // Otherwise a returning importer on a trusted device enters their PIN.
    const showCode = codeSent || !hasPin;

    // Positional slots so a box in the middle can be edited without the
    // remaining digits shifting underneath the user.
    const [slots, setSlots] = useState(EMPTY);
    const boxes = useRef([]);

    const code = slots.join('');
    const complete = code.length === LENGTH;

    // Focus the first box on mount.
    useEffect(() => { boxes.current[0]?.focus(); }, []);

    const setSlot = (index, char) => {
        const next = [...slots];
        next[index] = char;
        setSlots(next);
        setData('code', next.join(''));
        clearErrors('code');
    };

    const focusAt = index => boxes.current[Math.max(0, Math.min(index, LENGTH - 1))]?.focus();

    /** Handles typing, and paste / autofill of a whole code at once. */
    const writeFrom = (index, raw) => {
        const cleaned = String(raw).replace(/\D/g, '');
        if (!cleaned) return;
        const next = [...slots];
        [...cleaned].slice(0, LENGTH - index).forEach((char, offset) => { next[index + offset] = char; });
        setSlots(next);
        setData('code', next.join(''));
        clearErrors('code');
        focusAt(index + cleaned.length);
    };

    const submit = event => {
        event.preventDefault();
        if (complete) post(publicRoute('customer.confirm-code'));
    };

    const lastFour = phone ? String(phone).slice(-4) : null;

    return (
        <div className="cb-site cb-auth">
            <Head>
                <title>{showCode ? tu("Verify your phone") : tu("Enter your PIN")}</title>
                <meta name="robots" content="noindex" />
            </Head>

            {/* ── Brand panel ─────────────────────────────────────── */}
            <aside className="cb-auth-brand">
                <SpanhaulLogo dark href={publicRoute('tracking.home')} />

                <div className="cb-auth-brand-copy">
                    {branding && (
                        <div className="company-login-mark" style={{ '--login-accent': branding.brand_color || '#16324F', marginBottom: 16 }}>
                            {branding.logo_data
                                ? <img src={branding.logo_data} alt={`${branding.name} logo`} loading="lazy" width="56" height="56" />
                                : <span className="company-login-initials">{branding.name.split(' ').map(w => w[0]).filter(Boolean).slice(0, 2).join('').toUpperCase()}</span>}
                            <strong>{branding.name}</strong>
                        </div>
                    )}
                    <span className="cb-eyebrow cb-eyebrow-on-dark">{showCode ? tu("One-time verification") : tu("PIN protected")}</span>
                    <h2 className="cb-h2">{tu("Enter your")}{' '}<span className="cb-mark">{showCode ? tu("code.") : 'PIN.'}</span></h2>
                    <p>
                        {showCode
                            ? <>{previewCode ? tu("Your six-digit code is shown securely on this screen") : tu("We sent a six-digit code to your registered phone number")}.
                               {' '}{tu("It expires after ten minutes.")}</>
                            : <>{tu("Use the private PIN you chose for the account")}{' '}{lastFour ? <>{' '}{tu("ending in")}{' '}<strong style={{ color: '#fff' }}> {lastFour}</strong></> : tu("on file")}.</>}
                    </p>

                    <ul className="cb-auth-points">
                        <li><ShieldCheck size={17} /> {showCode ? tu("Your code is single-use and stored hashed.") : tu("Your PIN is stored as a secure hash.")}</li>
                        <li><Clock3 size={17} />{' '}{tu("Five wrong attempts restart the secure sign-in flow.")}</li>
                        <li><Check size={17} />{' '}{tu("Nothing about your cargo is revealed by this page.")}</li>
                    </ul>
                </div>

                {showCode && (
                    <div className="cb-wa-mock" aria-hidden="true">
                        <div className="cb-wa-mock-head">
                            <span className="dot"><MessageCircle size={14} /></span>
                            <strong>{tu("Spanhaul verification")}</strong>
                        </div>
                        <p>{tu("Your one-time sign-in code")}</p>
                        <span className="cb-wa-code">{previewCode || '••••••'}</span>
                        <time>{previewCode ? tu("Securely shown in-app") : tu("Sent privately to your phone")}</time>
                    </div>
                )}

                <div className="cb-auth-brand-foot">
                    <span>© {new Date().getFullYear()} Spanhaul</span>
                    <span>·</span>
                    <span>{tu("China–Ghana shipment visibility")}</span>
                </div>
            </aside>

            {/* ── Form panel ──────────────────────────────────────── */}
            <main className="cb-auth-panel">
                <div className="cb-auth-top">
                    <Link className="cb-btn cb-btn-ghost-light cb-btn-sm" href={publicRoute('customer.login')}>
                        <ArrowLeft size={15} />{' '}{tu("Use another account")}{' '}</Link>
                </div>

                <div className="cb-auth-panel-inner">
                    {branding && (
                        <div className="company-login-mobile-brand" style={{ '--login-accent': branding.brand_color || '#16324F' }}>
                            {branding.logo_data
                                ? <img src={branding.logo_data} alt={`${branding.name} logo`} loading="lazy" width="40" height="40" />
                                : <span className="company-login-mobile-initials">{branding.name.split(' ').map(w => w[0]).filter(Boolean).slice(0, 2).join('').toUpperCase()}</span>}
                            <div>
                                <small>{tu("Customer portal")}</small>
                                <strong style={{ color: branding.brand_color || '#16324F' }}>{branding.name}</strong>
                            </div>
                        </div>
                    )}
                    <div className="cb-auth-head">
                        <span className="cb-eyebrow"><KeyRound size={14} />{' '}{tu("Secure sign-in")}</span>
                        <h1 className="cb-h2">{showCode ? tu("Verify your account") : tu("Enter your PIN")}</h1>
                        <p>
                            {showCode
                                ? previewCode
                                    ? tu("Type the six-digit setup code shown below.")
                                    : tu("Type the six-digit code we sent to your registered phone number.")
                                : tu("Enter your 4–8 digit personal PIN to open your shipments.")}
                        </p>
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
                                <strong>{tu("Test mode.")}</strong>{' '}{tu("SMS/WhatsApp sending is switched off, so your code is shown here instead:")}{' '}<strong>{previewCode}</strong>
                            </span>
                        </div>
                    )}

                    {!showCode && (
                        <form onSubmit={event => { event.preventDefault(); pinForm.post(publicRoute('customer.login-pin')); }} className="cb-col" style={{ gap: 18 }} noValidate>
                            <div className="cb-field">
                                <label className="cb-field-label" htmlFor="customer-pin">{tu("Your PIN (4–8 digits)")}</label>
                                <input
                                    id="customer-pin"
                                    className="cb-input"
                                    type="password"
                                    inputMode="numeric"
                                    autoComplete="current-password"
                                    value={pinForm.data.pin}
                                    onChange={event => pinForm.setData('pin', event.target.value.replace(/\D/g, '').slice(0, 8))}
                                    placeholder="••••"
                                    autoFocus
                                />
                                {pinForm.errors.pin && (
                                    <span className="cb-alert cb-alert-error" role="alert">
                                        <Info size={16} /> <span>{pinForm.errors.pin}</span>
                                    </span>
                                )}
                                <span className="cb-otp-note">{tu("Forgot your PIN? Your shipping company can set a new one for you.")}{' '}</span>
                            </div>
                            <button className="cb-btn cb-btn-gold cb-btn-lg cb-btn-block" type="submit" disabled={pinForm.processing || pinForm.data.pin.length < 4}>
                                {pinForm.processing ? tu("Checking…") : <>{tu("Open my shipments")}{' '}<ArrowRight size={17} /></>}
                            </button>
                        </form>
                    )}

                    {showCode && (
                    <form onSubmit={submit} className="cb-col" style={{ gap: 18 }} noValidate>
                        <div className="cb-field">
                            <span className="cb-field-label" id="cb-otp-label">{tu("Six-digit code")}</span>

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
                                        aria-label={tu("Digit :value1 of :value2", { value1: index + 1, value2: LENGTH })}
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
                                {complete ? tu("Code complete — open your shipments.") : tu(":code_length of :length digits entered.", { code_length: code.length, length: LENGTH })}
                            </span>
                        </div>

                        <button className="cb-btn cb-btn-gold cb-btn-lg cb-btn-block" type="submit" disabled={processing || !complete}>
                            {processing ? tu("Verifying…") : <>{tu("Open my shipments")}{' '}<ArrowRight size={17} /></>}
                        </button>
                    </form>
                    )}

                    {showCode && (
                    <div className="cb-auth-alt">
                        <span>{tu("Didn’t get the code after a few minutes?")}</span>
                        <Link className="cb-link" href={publicRoute('customer.login')}>
                            <MessageCircle size={15} />{' '}{tu("Send a new code")}{' '}<ArrowRight size={15} />
                        </Link>
                    </div>
                    )}
                </div>
            </main>
        </div>
    );
}
