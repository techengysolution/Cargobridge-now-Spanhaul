import InputError from '@/Components/InputError';
import PasswordInput from '@/Components/PasswordInput';
import { Logo } from '@/Components/ProductUI';
import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowRight, Eye, LockKeyhole, Mail, ShieldCheck } from 'lucide-react';
import { tu } from '@/Hooks/useI18n';

export default function Login({ status, canResetPassword }) {
    const { data, setData, errors } = useForm({ email: '', password: '', remember: false });
    const csrf = typeof document !== 'undefined'
        ? (document.querySelector('meta[name="csrf-token"]')?.content || '')
        : '';
    const ownerPortal = route().current('owner.login')
        || (typeof window !== 'undefined' && window.location.hostname.startsWith('control.'));

    const copy = ownerPortal ? {
        title: tu("Owner login"),
        kicker: 'SPANHAUL CONTROL',
        headline: <>{tu("Every company.")}<br />{tu("One clear view.")}</>,
        summary: tu('A secure control room for tenant oversight, staff support, billing, reports and platform-wide integrations.'),
        eyebrow: 'SECURE OWNER ACCESS',
        intro: tu("Sign in to manage the Spanhaul platform."),
        proofOne: 'Owner-only controls',
        proofOneNote: 'Protected platform access',
        proofTwo: 'All-company visibility',
        proofTwoNote: 'Auditable support tools',
    } : {
        title: tu("Staff login"),
        kicker: 'CHINA–GHANA OPERATIONS',
        headline: <>{tu("Every package.")}<br />{tu("Clearly accounted for.")}</>,
        summary: tu('One secure workspace for warehouse receiving, shipment visibility and automatic customer communication.'),
        eyebrow: 'SECURE STAFF ACCESS',
        intro: tu("Sign in to manage your shipping operations."),
        proofOne: 'Company-isolated data',
        proofOneNote: 'Role-based staff access',
        proofTwo: 'Complete visibility',
        proofTwoNote: 'Immutable shipment history',
    };

    // A native full-page POST keeps the authentication request on the exact
    // portal host, even when owner and staff routes share the same path.
    return (
        <main className={`login-page ${ownerPortal ? 'owner-login-page' : ''}`}>
            <Head title={copy.title} />
            <section className="login-brand-panel">
                <div className="login-brand-inner">
                    <Logo />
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
                    <form method="POST" action={route('login')}>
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
                                Remember this device
                            </label>
                            {canResetPassword && <Link href={route('password.request')}>{tu("Forgot password?")}</Link>}
                        </div>
                        <button type="submit" className="login-submit">
                            Sign in to Spanhaul <ArrowRight size={17} />
                        </button>
                    </form>
                    <div className="login-public-link">
                        Looking for your package? <Link href={route('tracking.home')}>{tu("Open customer tracking")}</Link>
                    </div>
                </div>
            </section>
        </main>
    );
}
