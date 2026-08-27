import { Head, useForm } from '@inertiajs/react';
import { ArrowRight, ShieldCheck, Smartphone } from 'lucide-react';
import FormField from '@/Components/FormField';

/* Importer self-onboarding via a company's invite link. The importer is
   created under THIS company, so there is never a wrong-company match. */
export default function Join({ company }) {
    const form = useForm({ name: '', phone: '' });
    const submit = event => { event.preventDefault(); form.post(route('customer.join.store', company.id)); };
    const brand = company.brand_color || '#2563eb';

    return (
        <div className="cb-site join-page">
            <Head title={`Join ${company.name}`} />
            <main className="join-main">
                <div className="join-card">
                    <div className="join-brand">
                        {company.logo_data
                            ? <img src={company.logo_data} alt={`${company.name} logo`} className="join-logo" />
                            : <span className="join-logo-fallback" style={{ background: brand }}>{company.name.split(' ').map(w => w[0]).slice(0, 2).join('')}</span>}
                        <div>
                            <small>You've been invited by</small>
                            <strong style={{ color: brand }}>{company.name}</strong>
                        </div>
                    </div>

                    <h1>Link your shipments</h1>
                    <p>Enter your name and the phone number you use with {company.name}. You'll sign in with a one-time code and see all your shipments with this company.</p>

                    <form onSubmit={submit} className="join-form">
                        <FormField label="Full name" required error={form.errors.name}>
                            <input value={form.data.name} onChange={event => form.setData('name', event.target.value)} placeholder="e.g. Ama Boateng" autoFocus />
                        </FormField>
                        <FormField label="Phone / WhatsApp number" required error={form.errors.phone}>
                            <input value={form.data.phone} onChange={event => form.setData('phone', event.target.value)} placeholder="+233 24 000 0000" inputMode="tel" />
                        </FormField>
                        <button type="submit" className="cb-btn cb-btn-block" style={{ background: brand, borderColor: brand, color: '#fff' }} disabled={form.processing}>
                            {form.processing ? 'Linking…' : <>Continue <ArrowRight size={17} /></>}
                        </button>
                    </form>

                    <div className="join-assurance">
                        <span><Smartphone size={15} /> Sign-in is by one-time code — no password.</span>
                        <span><ShieldCheck size={15} /> Only your shipments with {company.name} are visible to you.</span>
                    </div>
                </div>
            </main>
        </div>
    );
}
