import { Head } from '@inertiajs/react';
import { KeyRound, ShieldCheck } from 'lucide-react';
import { useForm } from '@inertiajs/react';
import FormField from '@/Components/FormField';
import { SpanhaulLogo, publicRoute } from '@/Components/PublicSite';
import { tu } from '@/Hooks/useI18n';

/* First sign-in for importers who were added without choosing a PIN: the
   one-time code proved they hold the phone, now they choose the PIN that
   will protect the account from then on. */
export default function SetPin({ status }) {
    const form = useForm({ pin: '', pin_confirmation: '' });
    const submit = event => { event.preventDefault(); form.post(route('customer.set-pin.store')); };

    return (
        <div className="cb-site join-page">
            <Head title={tu("Choose your PIN")} />
            <main className="join-main">
                <div className="join-card">
                    <div className="join-brand">
                        <span className="join-logo-fallback"><KeyRound size={20} /></span>
                        <div>
                            <small>Spanhaul</small>
                            <strong>{tu("Protect your account")}</strong>
                        </div>
                    </div>

                    <h1>{tu("Choose your PIN")}</h1>
                    <p>{tu("From now on you sign in with your phone number and this PIN — so knowing your phone number alone is never enough to open your shipments.")}{' '}</p>

                    {status && <p style={{ fontSize: 16, color: '#0b6b52', marginBottom: 10 }}>{status}</p>}

                    <form onSubmit={submit} className="join-form">
                        <FormField label={tu("Your PIN (4–8 digits)")} required error={form.errors.pin}>
                            <input value={form.data.pin} onChange={event => form.setData('pin', event.target.value.replace(/\D/g, '').slice(0, 8))} placeholder="e.g. 4821" inputMode="numeric" autoComplete="new-password" autoFocus />
                        </FormField>
                        <FormField label={tu("Repeat your PIN")} required error={form.errors.pin_confirmation}>
                            <input value={form.data.pin_confirmation} onChange={event => form.setData('pin_confirmation', event.target.value.replace(/\D/g, '').slice(0, 8))} placeholder={tu("Same PIN again")} inputMode="numeric" autoComplete="new-password" />
                        </FormField>
                        <button type="submit" className="cb-btn cb-btn-block" disabled={form.processing || form.data.pin.length < 4}>{tu("Save my PIN")}{' '}</button>
                    </form>

                    <div className="join-assurance">
                        <span><ShieldCheck size={15} />{' '}{tu("Stored hashed — nobody can read it, not even Techengy.")}</span>
                        <span><KeyRound size={15} />{' '}{tu("Forgot it later? Your shipping company sets a new one.")}</span>
                    </div>
                </div>
            </main>
        </div>
    );
}
