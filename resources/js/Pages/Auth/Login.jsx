import InputError from '@/Components/InputError';
import InstallAppButton from '@/Components/InstallAppButton';
import PasswordInput from '@/Components/PasswordInput';
import { Logo } from '@/Components/ProductUI';
import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowRight, Eye, LockKeyhole, Mail, ShieldCheck } from 'lucide-react';
import { tu } from '@/Hooks/useI18n';
import { useEffect } from 'react';

export default function Login({ status, canResetPassword, company = null }) {
    // Every sign-out lands here, so the packages selection is dropped on logout.
    useEffect(() => {
        try { sessionStorage.removeItem('packages.selectedIds'); } catch (error) { /* storage unavailable */ }
    }, []);
    const { data, setData, errors } = useForm({ email: '', password: '', remember: false });
    const csrf = typeof document !== 'undefined'
        ? (document.querySelector('meta[name="csrf-token"]')?.content || '')
        : '';

    /**
     * Sign in with a token that is current, not one remembered from page load.
     *
     * This form is a plain POST, so its token was printed when the page was
     * rendered. All four Spanhaul addresses share one secure session, so signing
     * in or out anywhere in the same browser rotates that token — and a phone can
     * hand back a tab it put to sleep hours ago. The old token is refused (which
     * is correct), and what the person sees is "your session expired", on their
     * first attempt, having done nothing wrong.
     *
     * So the form asks for the live one as it is submitted. Same secret, same
     * session, still checked on the server; it is only read now instead of
     * remembered. If that request cannot be made — offline, or a browser that
     * blocks it — the form submits exactly as it did before.
     */
    const submit = async (event) => {
        event.preventDefault();
        const form = event.currentTarget;

        try {
            const response = await fetch(route('csrf.token'), {
                credentials: 'same-origin',
                headers: { Accept: 'application/json' },
            });

            if (response.ok) {
                const { token } = await response.json();
                const field = form.querySelector('input[name="_token"]');

                if (token && field) field.value = token;
            }
        } catch {
            // Nothing to do: the submit below is the previous behaviour.
        }

        form.submit();
    };
    const ownerPortal = route().current('owner.login')
        || (typeof window !== 'undefined' && window.location.hostname.startsWith('control.'));

    const copy = ownerPortal ? {
        title: tu("Owner login"),
        kicker: tu('SPANHAUL CONTROL'),
        headline: <>{tu("Every company.")}<br />{tu("One clear view.")}</>,
        summary: tu('A secure control room for tenant oversight, staff support, billing, reports and platform-wide integrations.'),
        eyebrow: tu('SECURE OWNER ACCESS'),
        intro: tu("Sign in to manage the Spanhaul platform."),
        proofOne: tu('Owner-only controls'),
        proofOneNote: tu('Protected platform access'),
        proofTwo: tu('All-company visibility'),
        proofTwoNote: tu('Auditable support tools'),
    } : {
        title: tu("Staff login"),
        kicker: tu('CHINA–GHANA OPERATIONS'),
        headline: <>{tu("Every package.")}<br />{tu("Clearly accounted for.")}</>,
        summary: tu('One secure workspace for warehouse receiving, shipment visibility and automatic customer communication.'),
        eyebrow: tu('SECURE STAFF ACCESS'),
        intro: tu("Sign in to manage your shipping operations."),
        proofOne: tu('Company-isolated data'),
        proofOneNote: tu('Role-based staff access'),
        proofTwo: tu('Complete visibility'),
        proofTwoNote: tu('Immutable shipment history'),
    };

    return (
        <main className={`login-page ${ownerPortal ? 'owner-login-page' : ''}`}>
            <Head title={copy.title} />
            <section className="login-brand-panel">
                <div className="login-brand-inner" style={company ? { '--login-accent': company.brand_color } : undefined}>
                    {company ? (
                        <div className="company-login-mark">
                            {company.logo_data
                                ? <img src={company.logo_data} alt={company.name} loading="lazy" width="56" height="56" />
                                : <span className="company-login-initials">{company.name.slice(0, 2).toUpperCase()}</span>}
                            <strong>{company.name}</strong>
                        </div>
                    ) : <Logo />}
                    <span className="login-kicker">{copy.kicker}</span>
                    <h2 className="login-headline">{copy.headline}</h2>
                    <p>{copy.summary}</p>
                    <div className="login-proof">
                        <div>
                            <ShieldCheck size={18} />
                            <span><strong>{copy.proofOne}</strong><small>{copy.proofOneNote}</small></span>
                        </div>
                        <div>
                            <Eye size={18} />
                            <span><strong>{copy.proofTwo}</strong><small>{copy.proofTwoNote}</small></span>
                        </div>
                    </div>
                </div>
            </section>
            <section className="login-form-panel">
                <div className="login-form-wrap">
                    <div className="login-mobile-logo"><Logo dark={false} /></div>
                    <span className="eyebrow">{copy.eyebrow}</span>
                    <h1>{tu("Welcome back")}</h1>
                    <p>{copy.intro}</p>
                    {status && <div className="login-status" role="status">{status}</div>}
                    <form method="POST" action={route('login')} onSubmit={submit}>
                        <input type="hidden" name="_token" value={csrf} />
                        <label>
                            <span>{tu("Email address")}</span>
                            <div className="login-input">
                                <Mail size={17} />
                                <input
                                    type="email"
                                    name="email"
                                    value={data.email}
                                    onChange={event => setData('email', event.target.value)}
                                    autoFocus
                                    autoComplete="username"
                                    placeholder="name@company.com"
                                />
                            </div>
                            <InputError message={errors.email} />
                        </label>
                        <label>
                            <span>{tu("Password")}</span>
                            <div className="login-input">
                                <LockKeyhole size={17} />
                                <PasswordInput
                                    bare
                                    value={data.password}
                                    onChange={event => setData('password', event.target.value)}
                                    name="password"
                                    autoComplete="current-password"
                                    placeholder={tu("Enter your password")}
                                />
                            </div>
                            <InputError message={errors.password} />
                        </label>
                        <div className="login-options">
                            <label>
                                <input
                                    type="checkbox"
                                    name="remember"
                                    checked={data.remember}
                                    onChange={event => setData('remember', event.target.checked)}
                                />
                                {tu("Remember this device")}
                            </label>
                            {canResetPassword && <Link href={route('password.request')}>{tu("Forgot password?")}</Link>}
                        </div>
                        <button type="submit" className="login-submit">
                            {tu("Sign in to Spanhaul")} <ArrowRight size={17} />
                        </button>
                    </form>
                    <div className="login-public-link">
                        {tu("Looking for your package?")} <Link href={route('tracking.home')}>{tu("Open customer tracking")}</Link>
                    </div>
                    {/* This screen is where each portal's app starts (its manifest
                        start_url is /login), so the install offer sits here: a
                        person who installs before signing in gets the app, not a
                        shortcut. Self-removing, and absent where there is no app
                        to install. */}
                    <div className="login-install"><InstallAppButton className="on-light" companyOnly company={company} /></div>
                </div>
            </section>
        </main>
    );
}
