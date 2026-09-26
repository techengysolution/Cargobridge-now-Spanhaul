import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowRight, KeyRound, MessageSquareText, ShieldCheck } from 'lucide-react';
import FormField from '@/Components/FormField';
import { tu } from '@/Hooks/useI18n';

/* The second half of signing up.
 *
 * The number is not stored yet: the details from the previous screen are held in
 * the session, and this code is what turns them into an account. That is the
 * whole point — a mistakenly typed number has to fail here, where the person can
 * fix it, rather than become an account nobody can ever sign in to.
 *
 * The text they receive names the shipping company (see phoneCodeMessage in the
 * controller), so the code they are about to type is recognisably from the same
 * company whose invite brought them here.
 *
 * previewCode only appears when there is no live SMS channel (the app shows the
 * code on screen instead) or when a preview build asks for it. On a live server
 * with SMS configured it is null and nothing is shown.
 */
export default function JoinVerify({ token, company, phone, previewCode = null, status = null }) {
    const form = useForm({ code: '' });
    // `company` is always sent by the controller, but an invite link opened
    // from a stale SMS must still draw the page rather than a blank one.
    const brand = company?.brand_color || '#16324F';

    const submit = event => {
        event.preventDefault();
        form.post(route('customer.join.verify.store', token));
    };

    const resend = () => {
        form.post(route('customer.join.resend', token), { preserveScroll: true, preserveState: true });
    };

    return (
        <div className="cb-site join-page">
            <Head title={tu("Verify your number — :company_name", { company_name: company.name })} />
            <main className="join-main">
                <div className="join-card">
                    <div className="join-brand">
                        {company.logo_data
                            ? <img src={company.logo_data} alt={`${company.name} logo`} className="join-logo" />
                            : <span className="join-logo-fallback" style={{ background: brand }}>{company.name.split(' ').map(w => w[0]).slice(0, 2).join('')}</span>}
                        <div>
                            <small>{tu("You've been invited by")}</small>
                            <strong style={{ color: brand }}>{company.name}</strong>
                        </div>
                    </div>

                    <h1>{tu("Enter the code we texted you")}</h1>
                    <p>{tu("We sent a six-digit code to")}{' '}<strong>{phone}</strong>{tu(". Enter it to finish linking your account with")} {company.name}{tu(". The code expires in ten minutes.")} </p>

                    {status && <div className="join-status" role="status">{status}</div>}

                    {previewCode && (
                        <div className="join-status" role="status">{tu("SMS is not linked on this server yet, so here is your code:")}{' '}<strong>{previewCode}</strong>
                        </div>
                    )}

                    <form onSubmit={submit} className="join-form">
                        <FormField label={tu("Six-digit code")} required error={form.errors.code} hint={tu("Check the text on your phone, or send a new one below.")}>
                            <input
                                required
                                value={form.data.code}
                                onChange={event => form.setData('code', event.target.value.replace(/\D/g, '').slice(0, 6))}
                                placeholder="000000"
                                inputMode="numeric"
                                autoComplete="one-time-code"
                                autoFocus
                                style={{ letterSpacing: '0.35em', fontSize: '1.15rem' }}
                            />
                        </FormField>
                        <button type="submit" className="cb-btn cb-btn-block" style={{ background: brand, borderColor: brand, color: '#fff' }} disabled={form.processing}>
                            {form.processing ? tu("Checking…") : <>{tu("Finish linking")}{' '}<ArrowRight size={17} /></>}
                        </button>
                    </form>

                    <div className="join-assurance">
                        <span><MessageSquareText size={15} />{' '}{tu("Didn't get it?")}{' '}<button type="button" className="join-link-btn" onClick={resend} disabled={form.processing}>{tu("Send a new code")}</button></span>
                        <span><KeyRound size={15} />{' '}{tu("Your PIN is what signs you in — this code only proves the number is yours.")}</span>
                        <span><ShieldCheck size={15} />{' '}{tu("Nothing is saved about you until this code is confirmed.")}</span>
                    </div>

                    <p className="join-wrong-number">{tu("Number wrong?")}{' '}<Link href={route('customer.join', token)} style={{ color: brand }}>{tu("Go back and correct it")}</Link>
                    </p>
                </div>
            </main>
        </div>
    );
}
