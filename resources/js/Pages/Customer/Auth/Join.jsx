import { Head, useForm } from '@inertiajs/react';
import { ArrowRight, Clock, KeyRound, ShieldCheck, Smartphone } from 'lucide-react';
import FormField from '@/Components/FormField';
import { tu } from '@/Hooks/useI18n';

/* Importer self-onboarding via a per-share, 24-hour invite link. The importer
   is created under the invite's company — never a wrong-company match. They
   choose a personal PIN here; it is what signs them in, so knowing their phone
   number alone is never enough. If the link has expired, show a friendly note
   rather than an error wall. */
export default function Join({ company, expired = false, token = null }) {
    const form = useForm({ name: '', phone: '', location: '', pin: '', pin_confirmation: '' });
    // `company` is always sent by the controller, but an invite link opened
    // from a stale SMS must still draw the page rather than a blank one.
    const brand = company?.brand_color || '#16324F';

    const submit = event => {
        event.preventDefault();
        if (token) form.post(route('customer.join.store', token));
    };

    if (expired) {
        return (
            <div className="cb-site join-page">
                <Head title={tu("Invite expired — :company_name", { company_name: company.name })} />
                <main className="join-main">
                    <div className="join-card">
                        <div className="join-brand">
                            <span className="join-logo-fallback" style={{ background: brand }}>{company.name.split(' ').map(w => w[0]).slice(0, 2).join('')}</span>
                            <div>
                                <small>{tu("Invite from")}</small>
                                <strong style={{ color: brand }}>{company.name}</strong>
                            </div>
                        </div>
                        <h1>{tu("This invite link has expired")}</h1>
                        <p>{tu("For security, each invite link is only valid for 24 hours. Ask")}{' '}
                            {company.name}{' '}{tu("for a fresh link and try again.")}{' '}</p>
                        <span className="join-expired-hint"><Clock size={15} />{' '}{tu("Invites expire 24 hours after they're created.")}</span>
                    </div>
                </main>
            </div>
        );
    }

    return (
        <div className="cb-site join-page">
            <Head title={tu("Join :value1", { value1: company.name })} />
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

                    <h1>{tu("Link your shipments")}</h1>
                    <p>{tu("Enter your name, WhatsApp number and city, then choose a personal PIN. You'll sign in with that phone number and PIN, see only your shipments, and receive a personalized warehouse shipping mark from")}{' '}{company.name}.
                    </p>

                    <form onSubmit={submit} className="join-form">
                        <FormField label={tu("Full name")} required error={form.errors.name}>
                            <input required value={form.data.name} onChange={event => form.setData('name', event.target.value)} placeholder={tu("e.g. Ama Boateng")} autoFocus />
                        </FormField>
                        <FormField label={tu("Phone / WhatsApp number")} required error={form.errors.phone}>
                            <input required value={form.data.phone} onChange={event => form.setData('phone', event.target.value)} placeholder="+233 24 000 0000" inputMode="tel" autoComplete="tel" />
                        </FormField>
                        <FormField label={tu("City / location")} required error={form.errors.location} hint={tu("Used in your warehouse shipping mark.")}>
                            <input required value={form.data.location} onChange={event => form.setData('location', event.target.value)} placeholder={tu("e.g. Accra, Tema or Kumasi")} autoComplete="address-level2" />
                        </FormField>
                        <FormField label={tu("Choose your PIN (4–8 digits)")} required error={form.errors.pin}>
                            <input required value={form.data.pin} onChange={event => form.setData('pin', event.target.value.replace(/\D/g, '').slice(0, 8))} placeholder="e.g. 4821" inputMode="numeric" autoComplete="new-password" />
                        </FormField>
                        <FormField label={tu("Repeat your PIN")} required error={form.errors.pin_confirmation}>
                            <input required value={form.data.pin_confirmation} onChange={event => form.setData('pin_confirmation', event.target.value.replace(/\D/g, '').slice(0, 8))} placeholder={tu("Same PIN again")} inputMode="numeric" autoComplete="new-password" />
                        </FormField>
                        <button type="submit" className="cb-btn cb-btn-block" style={{ background: brand, borderColor: brand, color: '#fff' }} disabled={form.processing}>
                            {form.processing ? tu("Linking…") : <>{tu("Continue")} <ArrowRight size={17} /></>}
                        </button>
                    </form>

                    <div className="join-assurance">
                        <span><KeyRound size={15} />{' '}{tu("Only your phone + your PIN can open your account.")}</span>
                        <span><Smartphone size={15} />{' '}{tu("One account per company, same phone number, your own mark at each.")}</span>
                        <span><ShieldCheck size={15} />{' '}{tu("Only your shipments with")}{' '}{company.name}{' '}{tu("are visible to you.")}</span>
                    </div>
                </div>
            </main>
        </div>
    );
}
