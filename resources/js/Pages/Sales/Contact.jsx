import { CheckList, MarketingPage } from '@/Components/Marketing';
import { SectionHead, publicRoute } from '@/Components/PublicSite';
import { ATTRIBUTION_FIELDS, attributionForForm } from '@/lib/marketingAttribution';
import { Link, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft, ArrowRight, CheckCircle2, LockKeyhole, MessagesSquare, ShieldCheck } from 'lucide-react';
import { useEffect, useRef } from 'react';

const volumes = [
    ['under_100', 'Fewer than 100 packages'],
    ['100_499', '100–499 packages'],
    ['500_1999', '500–1,999 packages'],
    ['2000_plus', '2,000+ packages'],
    ['not_sure', 'Not sure yet'],
];

const processes = [
    ['spreadsheets', 'Spreadsheets'],
    ['messaging', 'Messaging apps'],
    ['other_software', 'Other freight software'],
    ['mixed', 'A mix of tools'],
    ['starting_out', 'Starting a new operation'],
];

function FieldError({ message }) {
    return message ? <span className="cb-field-error" role="alert">{message}</span> : null;
}

export default function Contact({ submitted = false }) {
    const { url = '' } = usePage();
    const successRef = useRef(null);

    const form = useForm({
        company_name: '',
        contact_name: '',
        work_email: '',
        phone: '',
        role: '',
        monthly_shipments: '',
        current_process: '',
        message: '',
        consent: false,
        website: '',
        utm_source: '',
        utm_medium: '',
        utm_campaign: '',
        utm_content: '',
        landing_page: '',
        referrer: '',
    });

    useEffect(() => {
        const attribution = attributionForForm(url);
        form.setData({ ...form.data, ...attribution });
        // Attribution is captured once on page entry; form edits must not
        // retrigger it or overwrite a prospect's in-progress answers.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [url]);

    useEffect(() => {
        if (submitted) successRef.current?.focus();
    }, [submitted]);

    useEffect(() => {
        const firstError = Object.keys(form.errors || {})[0];
        if (!firstError || typeof document === 'undefined') return;
        document.querySelector(`[name="${firstError}"]`)?.focus();
    }, [form.errors]);

    const submit = event => {
        event.preventDefault();
        window.spanhaulTrack && window.spanhaulTrack('contact_enquiry_submitted');
        form.post(publicRoute('marketing.contact.store'), { preserveScroll: true });
    };

    return (
        <MarketingPage
            active="marketing.contact"
            title="Book a China–Ghana freight workflow review"
            description="Book a 30-minute Spanhaul workflow review for your China receiving, Ghana operations, importer updates and rollout requirements."
            routeName="marketing.contact"
        >
            <section className="cb-contact-hero cb-on-dark">
                <div className="cb-shell cb-contact-intro">
                    <span className="cb-eyebrow cb-eyebrow-on-dark"><MessagesSquare size={14} /> 30-minute workflow review</span>
                    <h1 className="cb-h1">Book a China–Ghana freight <span className="cb-mark">workflow review.</span></h1>
                    <p className="cb-lead">Show us how your China receiving and Ghana operations work today. We will map your process to Spanhaul and outline a realistic next step.</p>
                    <div className="cb-contact-next-steps" aria-label="What happens next">
                        <span><b>1</b> Share your operation</span>
                        <span><b>2</b> We review the workflow</span>
                        <span><b>3</b> Receive a tailored rollout path</span>
                    </div>
                </div>
            </section>

            <section className="cb-section cb-on-paper cb-contact-section">
                <div className="cb-shell cb-contact-grid">
                    <aside className="cb-contact-aside">
                        <SectionHead eyebrow="A useful first conversation" title="Start with your workflow, not a generic pitch." />
                        <CheckList items={[
                            'Review China receiving and Ghana operations',
                            'Map staff roles and importer touchpoints',
                            'Separate live capabilities from gated integrations',
                            'Discuss a rollout and tailored commercial scope',
                        ]} />
                        <div className="cb-privacy-note">
                            <ShieldCheck size={21} />
                            <div><strong>Your details stay private.</strong><span>They are stored for this sales conversation, protected from cross-company staff access and not sold for advertising.</span></div>
                        </div>
                        <p className="cb-alt-path">Already use Spanhaul? <Link href={publicRoute('staff.login')}>Open the staff portal</Link> or <Link href={publicRoute('customer.login')}>sign in as an importer</Link>.</p>
                    </aside>

                    <div className="cb-form-card">
                        {submitted ? (
                            <div ref={successRef} tabIndex="-1" role="status" className="cb-form-success" data-testid="sales-enquiry-success">
                                <span><CheckCircle2 size={30} /></span>
                                <p className="cb-eyebrow">Workflow-review request received</p>
                                <h2>Thank you. Your request is now in the Spanhaul sales inbox.</h2>
                                <p>We will review your company, volume and current process before following up to arrange the conversation. The review is not a subscription, and no importer or shipment record has been created.</p>
                                <div className="cb-form-success-actions">
                                    <Link className="cb-btn cb-btn-blue" href={publicRoute('marketing.companies')}>Explore the platform <ArrowRight size={16} /></Link>
                                    <Link className="cb-link" href={publicRoute('marketing.about')}><ArrowLeft size={15} /> Back to product</Link>
                                </div>
                            </div>
                        ) : (
                            <form data-sales-form onSubmit={submit} noValidate>
                                {ATTRIBUTION_FIELDS.map(field => (
                                    <input key={field} type="hidden" name={field} value={form.data[field] || ''} readOnly />
                                ))}
                                <div className="cb-form-head">
                                    <span><LockKeyhole size={18} /></span>
                                    <div><h2>Tell us about your company</h2><p>All fields marked * are required.</p></div>
                                </div>

                                <div className="cb-form-grid">
                                    <label className="cb-field">
                                        <span>Company name *</span>
                                        <input name="company_name" value={form.data.company_name} onChange={e => form.setData('company_name', e.target.value)} autoComplete="organization" aria-invalid={Boolean(form.errors.company_name)} required />
                                        <FieldError message={form.errors.company_name} />
                                    </label>
                                    <label className="cb-field">
                                        <span>Your name *</span>
                                        <input name="contact_name" value={form.data.contact_name} onChange={e => form.setData('contact_name', e.target.value)} autoComplete="name" aria-invalid={Boolean(form.errors.contact_name)} required />
                                        <FieldError message={form.errors.contact_name} />
                                    </label>
                                    <label className="cb-field">
                                        <span>Work email *</span>
                                        <input name="work_email" type="email" value={form.data.work_email} onChange={e => form.setData('work_email', e.target.value)} autoComplete="email" inputMode="email" aria-invalid={Boolean(form.errors.work_email)} required />
                                        <FieldError message={form.errors.work_email} />
                                    </label>
                                    <label className="cb-field">
                                        <span>Phone or WhatsApp number *</span>
                                        <input name="phone" type="tel" value={form.data.phone} onChange={e => form.setData('phone', e.target.value)} autoComplete="tel" inputMode="tel" placeholder="Include country code" aria-invalid={Boolean(form.errors.phone)} required />
                                        <FieldError message={form.errors.phone} />
                                    </label>
                                    <label className="cb-field">
                                        <span>Your role</span>
                                        <input name="role" value={form.data.role} onChange={e => form.setData('role', e.target.value)} autoComplete="organization-title" placeholder="e.g. Founder, operations lead" />
                                        <FieldError message={form.errors.role} />
                                    </label>
                                    <label className="cb-field">
                                        <span>Typical monthly packages *</span>
                                        <select name="monthly_shipments" value={form.data.monthly_shipments} onChange={e => form.setData('monthly_shipments', e.target.value)} aria-invalid={Boolean(form.errors.monthly_shipments)} required>
                                            <option value="">Choose a range</option>
                                            {volumes.map(([value, label]) => <option value={value} key={value}>{label}</option>)}
                                        </select>
                                        <FieldError message={form.errors.monthly_shipments} />
                                    </label>
                                    <label className="cb-field cb-field-wide">
                                        <span>How do you manage freight today?</span>
                                        <select name="current_process" value={form.data.current_process} onChange={e => form.setData('current_process', e.target.value)}>
                                            <option value="">Choose the closest answer</option>
                                            {processes.map(([value, label]) => <option value={value} key={value}>{label}</option>)}
                                        </select>
                                        <FieldError message={form.errors.current_process} />
                                    </label>
                                    <label className="cb-field cb-field-wide">
                                        <span>What should we understand before the demo?</span>
                                        <textarea name="message" rows="5" value={form.data.message} onChange={e => form.setData('message', e.target.value)} placeholder="Your current workflow, main operational challenge, rollout timing, or questions." />
                                        <span className="cb-field-hint">Up to 2,000 characters.</span>
                                        <FieldError message={form.errors.message} />
                                    </label>
                                </div>

                                <label className="cb-honeypot" aria-hidden="true">
                                    Website
                                    <input name="website" tabIndex="-1" autoComplete="off" value={form.data.website} onChange={e => form.setData('website', e.target.value)} />
                                </label>

                                <label className="cb-consent">
                                    <input name="consent" type="checkbox" checked={form.data.consent} onChange={e => form.setData('consent', e.target.checked)} aria-invalid={Boolean(form.errors.consent)} required />
                                    <span>I agree that Techengy Solutions may use these details to contact me about Spanhaul and this request. See the <Link href={publicRoute('marketing.privacy')}>privacy notice</Link>. *</span>
                                </label>
                                <FieldError message={form.errors.consent} />

                                <button className="cb-btn cb-btn-blue cb-submit" type="submit" disabled={form.processing}>
                                    {form.processing ? 'Sending request…' : 'Book my workflow review'} <ArrowRight size={17} />
                                </button>
                                <p className="cb-submit-note">Submitting this form does not create a subscription or importer account.</p>
                            </form>
                        )}
                    </div>
                </div>
            </section>
        </MarketingPage>
    );
}
