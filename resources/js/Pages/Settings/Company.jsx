import OperationsLayout from '@/Layouts/OperationsLayout';
import { Head, router, useForm } from '@inertiajs/react';
import { Building2, CheckCircle2, MapPin, MessageCircle, Phone, Plus, Power, ShieldCheck, WalletCards } from 'lucide-react';
import { PageHeading } from '@/Components/ProductUI';
import FormField from '@/Components/FormField';
import { useState } from 'react';
import { tu } from '@/Hooks/useI18n';

const LOGO_TARGET_LENGTH = 280000;
const LOGO_MAX_SOURCE_BYTES = 10 * 1024 * 1024;

function optimiseLogo(file) {
    return new Promise((resolve, reject) => {
        if (!file.type.startsWith('image/')) {
            reject(new Error('Choose a PNG, JPEG, WebP or GIF image.'));
            return;
        }
        if (file.size > LOGO_MAX_SOURCE_BYTES) {
            reject(new Error('Choose an image smaller than 10 MB.'));
            return;
        }

        const image = new Image();
        const objectUrl = URL.createObjectURL(file);
        image.onload = () => {
            try {
                let maximumSide = 900;
                let quality = 0.86;
                let encoded = '';

                for (let attempt = 0; attempt < 9; attempt += 1) {
                    const scale = Math.min(1, maximumSide / Math.max(image.naturalWidth, image.naturalHeight));
                    const canvas = document.createElement('canvas');
                    canvas.width = Math.max(1, Math.round(image.naturalWidth * scale));
                    canvas.height = Math.max(1, Math.round(image.naturalHeight * scale));
                    const context = canvas.getContext('2d');
                    context.clearRect(0, 0, canvas.width, canvas.height);
                    context.drawImage(image, 0, 0, canvas.width, canvas.height);
                    // WebP preserves transparent logo backgrounds while keeping
                    // the base64 payload small. Unsupported browsers fall back
                    // to PNG automatically and the size loop still applies.
                    encoded = canvas.toDataURL('image/webp', quality);
                    if (encoded.length <= LOGO_TARGET_LENGTH) break;
                    maximumSide = Math.max(180, Math.round(maximumSide * 0.8));
                    quality = Math.max(0.5, quality - 0.07);
                }

                if (encoded.length > 500000) {
                    reject(new Error('This image could not be reduced enough. Choose a simpler or smaller logo.'));
                } else {
                    resolve(encoded);
                }
            } catch {
                reject(new Error('This image could not be prepared. Choose another logo file.'));
            } finally {
                URL.revokeObjectURL(objectUrl);
            }
        };
        image.onerror = () => {
            URL.revokeObjectURL(objectUrl);
            reject(new Error('This image could not be opened. Choose another logo file.'));
        };
        image.src = objectUrl;
    });
}

export default function Company({ company, warehouses = [], invites = [], inviteUrl = null, paystack = { enabled: false, mode: 'disabled', banks: [] } }) {
    const [addingWarehouse, setAddingWarehouse] = useState(false);

    // Each panel submits only the fields it owns. In particular, saving an
    // address or phone number never resends the base64 logo payload.
    const addressForm = useForm({
        china_warehouse_address: company.china_warehouse_address || '',
        warehouse_receiver_prefix: company.warehouse_receiver_prefix || '',
        china_warehouse_contact: company.china_warehouse_contact || '',
        ghana_office_address: company.ghana_office_address || '',
    });
    const contactForm = useForm({
        contact_name: company.contact_name || '',
        contact_email: company.contact_email || '',
        contact_phone: company.contact_phone || '',
        support_email: company.support_email || '',
        support_phone: company.support_phone || '',
        momo_number: company.momo_number || '',
        momo_account_name: company.momo_account_name || '',
        // Two pass-throughs, both the company's own decision and both off
        // until it says otherwise: an audit trail for the SMS cost it pays for
        // its importers' messages, and the platform fee if it chooses to
        // distribute that too.
        importer_bill_show_sms: !!company.importer_bill_show_sms,
        importer_bill_show_platform_fee: !!company.importer_bill_show_platform_fee,
    });
    const brandingForm = useForm({
        brand_color: company.brand_color || '#16324F',
        logo_data: company.logo_data || '',
    });
    const [logoProcessing, setLogoProcessing] = useState(false);

    const [copied, setCopied] = useState(false);
    const imInvites = invites.filter(invite => !invite.expired && invite.url);
    const importerInviteUrl = imInvites[0]?.url || null;
    const inviteMessage = importerInviteUrl
        ? `Join ${company.name} on Spanhaul. Create your secure importer account here: ${importerInviteUrl}`
        : `Join ${company.name} on Spanhaul.`;
    const whatsappInviteUrl = `https://wa.me/?text=${encodeURIComponent(inviteMessage)}`;
    const sampleMark = `${(addressForm.data.warehouse_receiver_prefix || 'WH').toUpperCase()}(AMA-ACCRA-001)`;
    const sampleAddressBlock = [
        `Mark: ${sampleMark}`,
        addressForm.data.china_warehouse_contact ? `Contact: ${addressForm.data.china_warehouse_contact}` : tu('Contact: Add the China warehouse contact number'),
        addressForm.data.china_warehouse_address ? `Address: ${addressForm.data.china_warehouse_address}` : tu('Address: Add the physical China warehouse address'),
        '',
        sampleMark,
    ].join('\n');
    const copyInvite = async () => {
        const done = () => { setCopied(true); setTimeout(() => setCopied(false), 1600); };
        try {
            if (navigator.clipboard?.writeText) await navigator.clipboard.writeText(importerInviteUrl);
            else {
                const field = document.createElement('textarea');
                field.value = importerInviteUrl;
                document.body.appendChild(field);
                field.select();
                document.execCommand('copy');
                field.remove();
            }
            done();
        } catch { done(); }
    };
    const onLogoFile = async event => {
        const file = event.target.files?.[0];
        if (!file) return;

        brandingForm.clearErrors('logo_data');
        setLogoProcessing(true);
        try {
            brandingForm.setData('logo_data', await optimiseLogo(file));
        } catch (error) {
            brandingForm.setError('logo_data', error.message || 'Choose another logo file.');
            event.target.value = '';
        } finally {
            setLogoProcessing(false);
        }
    };

    const warehouseForm = useForm({ name: '', city: '', country_code: 'CN', address: '', timezone: 'Asia/Shanghai' });
    const paystackForm = useForm({
        business_name: company.paystack_business_name || company.name,
        bank_code: '',
        account_number: '',
        confirm_account: false,
    });

    const saveAddress = event => { event.preventDefault(); addressForm.put(route('company.settings.update'), { preserveScroll: true }); };
    const saveContact = event => { event.preventDefault(); contactForm.put(route('company.settings.update'), { preserveScroll: true }); };
    // Where this company's team records cargo details. It is one switch, because
    // it is one way of working: some offices measure in China as cartons arrive,
    // others only when the cargo reaches Ghana.
    const workflowForm = useForm({ cargo_detail_stage: company.cargo_detail_stage || 'china' });
    const saveWorkflow = event => { event.preventDefault(); workflowForm.put(route('company.settings.update'), { preserveScroll: true }); };

    // How this company prices its importers: in cedis, or in dollars converted
    // at its own rate. The bill keeps whatever rate it was priced with.
    const billingForm = useForm({
        billing_style: company.billing_style || 'cedis',
        usd_rate_per_cbm: company.usd_rate_per_cbm ?? '',
        ghs_per_usd: company.ghs_per_usd ?? '',
    });
    const saveBilling = event => { event.preventDefault(); billingForm.put(route('company.settings.update'), { preserveScroll: true }); };

    const saveBranding = event => { event.preventDefault(); brandingForm.put(route('company.settings.update'), { preserveScroll: true }); };
    const addWarehouse = event => {
        event.preventDefault();
        warehouseForm.post(route('company.warehouses.store'), { onSuccess: () => { setAddingWarehouse(false); warehouseForm.reset(); } });
    };

    return (
        <OperationsLayout>
            <Head title={tu("Company settings")} />
            <PageHeading
                eyebrow={tu("Your company")}
                title={tu("Company settings")}
                description={tu("Your contact details, the address importers send goods to, and your warehouses.")}
                actions={<div className="warehouse-chip"><Building2 size={16} /><span><strong>{company.name}</strong><small>{tu("Administrator access")}</small></span></div>}
            />

            <div className="settings-columns">
                <form className="panel settings-card" onSubmit={saveAddress}>
                    <div className="panel-head border-head">
                        <div><h2>{tu("Personalized China warehouse address")}</h2><p>{tu("Enter each part once. Spanhaul inserts every importer's own mark automatically.")}</p></div>
                        <MapPin size={19} />
                    </div>

                    <div className="form-grid">
                        <FormField label={tu("Warehouse receiver prefix")} required error={addressForm.errors.warehouse_receiver_prefix} hint={tu("2–10 letters or numbers, such as DCL.")}>
                            <input
                                required
                                value={addressForm.data.warehouse_receiver_prefix}
                                onChange={event => addressForm.setData('warehouse_receiver_prefix', event.target.value.replace(/[^A-Za-z0-9]/g, '').toUpperCase().slice(0, 10))}
                                placeholder={tu("DCL")}
                                maxLength={10}
                            />
                        </FormField>
                        <FormField label={tu("China warehouse contact number")} required error={addressForm.errors.china_warehouse_contact}>
                            <input
                                required
                                value={addressForm.data.china_warehouse_contact}
                                onChange={event => addressForm.setData('china_warehouse_contact', event.target.value)}
                                placeholder="e.g. +86 138 0000 0000"
                                inputMode="tel"
                            />
                        </FormField>
                        <FormField label={tu("Physical China warehouse address")} required error={addressForm.errors.china_warehouse_address} hint={tu("Enter only the physical address. Do not type a name placeholder.")} className="span-2">
                            <textarea
                                required
                                rows={4}
                                value={addressForm.data.china_warehouse_address}
                                onChange={event => addressForm.setData('china_warehouse_address', event.target.value)}
                                placeholder={tu("Room or building Street and district City, province, China Postal code")}
                            />
                        </FormField>
                        <div className="span-2 personalized-address-preview">
                            <strong>{tu("Importer preview")}</strong>
                            <small>{tu("Each importer sees and copies this exact structure with their own name, location and unique number.")}</small>
                            <pre>{sampleAddressBlock}</pre>
                            <p>{tu("Changing the prefix updates the shipping marks shown and used by staff and importers immediately. Labels printed with an earlier prefix remain recognised.")}</p>
                        </div>
                        <FormField label={tu("Ghana office address")} error={addressForm.errors.ghana_office_address} className="span-2">
                            <textarea
                                rows={3}
                                value={addressForm.data.ghana_office_address}
                                onChange={event => addressForm.setData('ghana_office_address', event.target.value)}
                                placeholder={tu("Where importers collect their goods in Ghana")}
                            />
                        </FormField>
                    </div>

                    {(!addressForm.data.china_warehouse_address || !addressForm.data.china_warehouse_contact || !addressForm.data.warehouse_receiver_prefix) && (
                        <div className="settings-warning">
                            <strong>{tu("Complete the China warehouse details")}</strong>
                            <p>{tu("The importer copy block needs a receiver prefix, warehouse contact number and physical address.")}</p>
                        </div>
                    )}

                    <div className="form-actions">
                        <button type="submit" className="btn btn-primary" disabled={addressForm.processing}>
                            <CheckCircle2 size={17} /> {addressForm.processing ? tu("Saving…") : tu("Save warehouse details")}
                        </button>
                    </div>
                </form>

                <form className="panel settings-card" onSubmit={saveContact}>
                    <div className="panel-head border-head">
                        <div><h2>{tu("Contact details")}</h2><p>{tu("Shown to importers on their tracking pages when they need help.")}</p></div>
                        <Phone size={19} />
                    </div>

                    <div className="form-grid">
                        <FormField label={tu("Contact name")} error={contactForm.errors.contact_name}>
                            <input value={contactForm.data.contact_name} onChange={event => contactForm.setData('contact_name', event.target.value)} />
                        </FormField>
                        <FormField label={tu("Contact phone")} error={contactForm.errors.contact_phone}>
                            <input value={contactForm.data.contact_phone} onChange={event => contactForm.setData('contact_phone', event.target.value)} />
                        </FormField>
                        <FormField label={tu("Contact email")} error={contactForm.errors.contact_email}>
                            <input type="email" value={contactForm.data.contact_email} onChange={event => contactForm.setData('contact_email', event.target.value)} />
                        </FormField>
                        <FormField label={tu("Support phone (shown to importers)")} error={contactForm.errors.support_phone}>
                            <input value={contactForm.data.support_phone} onChange={event => contactForm.setData('support_phone', event.target.value)} />
                        </FormField>
                        <FormField label={tu("Support email (shown to importers)")} error={contactForm.errors.support_email} className="span-2">
                            <input type="email" value={contactForm.data.support_email} onChange={event => contactForm.setData('support_email', event.target.value)} />
                        </FormField>
                        {/* Printed on every bill's "How to pay" block until
                            Paystack is switched on. The owner's words:
                            "currently just momo or cash". */}
                        <FormField label={tu("Mobile Money number (printed on bills)")} error={contactForm.errors.momo_number}>
                            <input value={contactForm.data.momo_number} onChange={event => contactForm.setData('momo_number', event.target.value)} placeholder="e.g. 024 000 0000" inputMode="tel" />
                        </FormField>
                        <FormField label={tu("Mobile Money account name")} error={contactForm.errors.momo_account_name}>
                            <input value={contactForm.data.momo_account_name} onChange={event => contactForm.setData('momo_account_name', event.target.value)} placeholder={tu("Name on the MoMo account")} />
                        </FormField>
                        {/* What an importer's bill carries beyond freight. Both
                            default to off: nobody's customer sees a new line
                            until this company decides. */}
                        <label className="checkbox-line span-2">
                            <input
                                type="checkbox"
                                checked={contactForm.data.importer_bill_show_sms}
                                onChange={event => contactForm.setData('importer_bill_show_sms', event.target.checked)}
                            />
                            <span>
                                <strong>{tu("Show the SMS cost on importer bills")}</strong>
                                <span style={{ marginTop: 4, color: '#6F767D', fontSize: 12, lineHeight: 1.45 }}>{tu("Each bill adds what your importers' own messages cost — in cedis. Leave it off and you absorb it in your rates instead.")}</span>
                            </span>
                        </label>
                        <label className="checkbox-line span-2">
                            <input
                                type="checkbox"
                                checked={contactForm.data.importer_bill_show_platform_fee}
                                onChange={event => contactForm.setData('importer_bill_show_platform_fee', event.target.checked)}
                            />
                            <span>
                                <strong>{tu("Also pass the platform fee to importer bills")}</strong>
                                <span style={{ marginTop: 4, color: '#6F767D', fontSize: 12, lineHeight: 1.45 }}>{tu("The per-shipment platform fee is your own cost. Switch this on to put it on your importers' bills as well.")}</span>
                            </span>
                        </label>
                    </div>
                    <div className="form-actions">
                        <button type="submit" className="btn btn-primary" disabled={contactForm.processing}>
                            <CheckCircle2 size={17} /> {contactForm.processing ? tu("Saving…") : tu("Save contact details")}
                        </button>
                    </div>
                </form>
            </div>

                        <form className="panel settings-card" onSubmit={saveBilling}>
                            <div className="panel-head border-head">
                                <div>
                                    <h2>{tu("How you price your importers")}</h2>
                                    <p>{tu("Bills can be quoted in cedis per CBM, or in dollars converted at the rate you actually buy at. A bill keeps the rate it was priced with, so changing your rate never moves an old bill.")}</p>
                                </div>
                            </div>
                            <div className="form-grid">
                                <FormField label={tu("You price in")} error={billingForm.errors.billing_style}>
                                    <select value={billingForm.data.billing_style} onChange={e => billingForm.setData('billing_style', e.target.value)}>
                                        <option value="cedis">{tu("Cedis per CBM")}</option>
                                        <option value="usd">{tu("Dollars per CBM at your own rate")}</option>
                                    </select>
                                </FormField>
                                {billingForm.data.billing_style === 'usd' && (
                                    <FormField label={tu("Rate per CBM (USD)")} error={billingForm.errors.usd_rate_per_cbm} hint={tu("The figure you quote an importer, e.g. 180.")}>
                                        <input type="number" step="0.01" min="0" value={billingForm.data.usd_rate_per_cbm} onChange={e => billingForm.setData('usd_rate_per_cbm', e.target.value)} />
                                    </FormField>
                                )}
                                {/* Always visible, not only for dollar pricing: this is the
                                    rate the owner can set once and forget, and it is what
                                    turns any dollar figure on a bill into the cedis the
                                    importer actually pays. */}
                                <FormField label={tu("Your dollar rate (GHS per USD 1.00)")} error={billingForm.errors.ghs_per_usd} hint={billingForm.data.billing_style === 'usd' ? tu("Required when you price in dollars, e.g. 12.5. Each bill starts with it and keeps the rate it was priced with.") : tu("Optional, e.g. 12.5. Needed the moment any bill is worked out in dollars.")}>
                                    <input type="number" step="0.0001" min="0" value={billingForm.data.ghs_per_usd} onChange={e => billingForm.setData('ghs_per_usd', e.target.value)} />
                                </FormField>
                            </div>
                            <div className="form-actions">
                                <button type="submit" className="btn btn-primary" disabled={billingForm.processing}>{tu("Save details")}</button>
                            </div>
                        </form>
            <form className="panel settings-card" onSubmit={saveWorkflow}>
                <div className="panel-head border-head">
                    <div>
                        <h2>{tu("Where you record cargo details")}</h2>
                        <p>{tu("Weight and measurements are what a bill is worked out from. Say where your team records them and the screens follow.")}</p>
                    </div>
                </div>
                <div className="form-grid">
                    <FormField label={tu("Where cartons are weighed and measured")} className="span-2" error={workflowForm.errors.cargo_detail_stage}>
                        <select value={workflowForm.data.cargo_detail_stage} onChange={e => workflowForm.setData('cargo_detail_stage', e.target.value)}>
                            <option value="china">{tu("In China, at the receiving desk")}</option>
                            <option value="ghana">{tu("In Ghana, when the cargo arrives")}</option>
                            <option value="both">{tu("Both — China starts it, Ghana completes it")}</option>
                        </select>
                    </FormField>
                </div>
                <p className="form-note">
                    {workflowForm.data.cargo_detail_stage === 'china'
                        ? tu("The receiving desk asks for weight and measurements, as it does today.")
                        : workflowForm.data.cargo_detail_stage === 'ghana'
                            ? tu("Your China warehouse logs each carton and stops there. Your Ghana team weighs and measures it on arrival, and bills are prepared after that.")
                            : tu("China records what it can, and Ghana fills in whatever is still missing.")}
                </p>
                <div className="form-actions">
                    <button type="submit" className="btn btn-primary" disabled={workflowForm.processing}>{tu("Save details")}</button>
                </div>
            </form>

            <form className="panel settings-card" onSubmit={saveBranding}>
                <div className="panel-head border-head">
                    <div><h2>{tu("Your branding & importer invite")}</h2><p>{tu("Your logo and colour appear to your importers; share one invite link to onboard them.")}</p></div>
                </div>
                <div className="form-grid" style={{ padding: '18px 20px 0' }}>
                    <FormField label={tu("Company logo")} error={brandingForm.errors.logo_data} hint={logoProcessing ? tu("Preparing a compact logo…") : tu("PNG, JPEG, WebP or GIF. Large images are reduced before upload.")}>
                        <input type="file" accept="image/png,image/jpeg,image/webp,image/gif" onChange={onLogoFile} disabled={logoProcessing} />
                    </FormField>
                    <FormField label={tu("Brand colour")}>
                        <input type="color" value={brandingForm.data.brand_color} onChange={event => brandingForm.setData('brand_color', event.target.value)} style={{ height: 42, width: '100%', border: '1px solid var(--line-strong)', borderRadius: 8, background: '#fff' }} />
                    </FormField>
                    <div className="span-2 brand-chip" style={{ padding: '0 0 6px' }}>
                        {brandingForm.data.logo_data ? <img className="company-logo-sm" src={brandingForm.data.logo_data} alt={tu("logo preview")} /> : <span className="join-logo-fallback" style={{ background: brandingForm.data.brand_color, width: 34, height: 34, fontSize: 16 }}>{company.name.split(' ').map(w => w[0]).slice(0,2).join('')}</span>}
                        <strong style={{ color: brandingForm.data.brand_color }}>{company.name}</strong>
                    </div>
                    <FormField label={tu("Importer invite link")} className="span-2">
                        {importerInviteUrl ? (
                            <div className="invite-link-control">
                                <input readOnly value={importerInviteUrl} onFocus={e => e.target.select()} />
                                <button type="button" className="btn btn-secondary" onClick={copyInvite}>{copied ? tu("Copied") : tu("Copy link")}</button>
                                <a className="btn btn-whatsapp" href={whatsappInviteUrl} target="_blank" rel="noreferrer"><MessageCircle size={16} />{tu("Share on WhatsApp")}</a>
                            </div>
                        ) : (
                            <p className="invite-empty">{tu("No active invite link. Generate one below — it stays valid for 24 hours.")}</p>
                        )}
                        <div className="invite-actions">
                            <button type="button" className="btn btn-primary" onClick={() => router.post(route('company.invites.store'), {}, { preserveScroll: true }) }>
                                <Plus size={16} />{' '}{tu("Generate new 24-hour link")}{' '}</button>
                            <small>{importerInviteUrl ? tu("This link expires :value1 and can be shared with several people.", { value1: imInvites[0].remaining }) : tu("Each generated link is unique and expires 24 hours after you create it.")}</small>
                        </div>
                        {imInvites.length > 1 && (
                            <div className="invite-list">
                                <strong>{tu("Other active links")}</strong>
                                {imInvites.slice(1).map(invite => (
                                    <div className="invite-row" key={invite.token}>
                                        <span title={invite.url} className="invite-row-url">{invite.url}</span>
                                        <span className="invite-row-meta">{invite.remaining}{' '}{tu("· used")}{' '}{invite.uses}×</span>
                                        <button type="button" className="btn btn-secondary btn-sm" onClick={() => navigator.clipboard?.writeText(invite.url)}>{tu("Copy")}</button>
                                    </div>
                                ))}
                            </div>
                        )}
                    </FormField>
                </div>
                <div className="form-actions">
                    <button type="submit" className="btn btn-primary" disabled={brandingForm.processing || logoProcessing}>
                        <CheckCircle2 size={17} /> {logoProcessing ? tu("Preparing logo…") : (brandingForm.processing ? tu("Saving…") : tu("Save branding"))}
                    </button>
                </div>
            </form>

            <section className="panel settings-card paystack-setup-card">
                <div className="panel-head border-head">
                    <div><h2>{tu("Importer payments")}</h2><p>{tu("Connect the Ghana settlement account that should receive your importers’ shipping payments directly.")}</p></div>
                    <WalletCards size={19} />
                </div>
                <div className="paystack-explainer">
                    <ShieldCheck size={20}/><span><strong>{tu("No Spanhaul platform fee at launch")}</strong><small>{tu("The payment provider runs checkout and settles this company’s share to its verified settlement account. Spanhaul never stores the full bank account number.")}</small></span>
                </div>
                {company.paystack_connection_status === 'connected' && <div className="paystack-connected"><CheckCircle2 size={20}/><span><strong>{company.paystack_account_name}</strong><small>{company.paystack_bank_name}{' '}{tu("· account ending")}{' '}{company.paystack_account_last4} · {company.paystack_mode||'unknown'} mode{company.paystack_mode!==paystack.mode&&paystack.enabled?tu("· reconnect for the active mode"):''}</small></span></div>}
                {!paystack.enabled ? <div className="paystack-coming-soon"><strong>{tu("Online payment onboarding is coming soon")}</strong><p>{tu("The platform payment account and its signed webhook must pass test mode before the bank-account connection opens. You can already confirm bills, share balances between China and Ghana, and send in-app payment reminders.")}</p></div> : <form className="form-body" onSubmit={event => { event.preventDefault(); paystackForm.post(route('company.paystack.connect'), { preserveScroll: true, onSuccess: () => paystackForm.reset('bank_code', 'account_number', 'confirm_account') }); }}>
                    {paystack.error && <p className="form-error" role="alert">{paystack.error}</p>}
                    <div className="form-grid">
                        <FormField label={tu("Business name")} required error={paystackForm.errors.business_name}><input value={paystackForm.data.business_name} onChange={event=>paystackForm.setData('business_name',event.target.value)}/></FormField>
                        <FormField label={tu("Settlement bank")} required error={paystackForm.errors.bank_code}><select value={paystackForm.data.bank_code} onChange={event=>paystackForm.setData('bank_code',event.target.value)}><option value="">{tu("Choose bank")}</option>{paystack.banks.map(bank=><option key={bank.code} value={bank.code}>{bank.name}</option>)}</select></FormField>
                        <FormField label={tu("Account number")} required error={paystackForm.errors.account_number} className="span-2"><input inputMode="numeric" autoComplete="off" value={paystackForm.data.account_number} onChange={event=>paystackForm.setData('account_number',event.target.value.replace(/\D/g,''))} placeholder={tu("Checked before saving")}/></FormField>
                        <label className="checkbox-line span-2"><input type="checkbox" checked={paystackForm.data.confirm_account} onChange={event=>paystackForm.setData('confirm_account',event.target.checked)}/><span><strong>{tu("I have checked the bank and account number")}</strong><small>{tu("Future importer payments will settle to this account.")}</small></span></label>
                    </div>
                    {paystackForm.errors.confirm_account && <p className="form-error">{paystackForm.errors.confirm_account}</p>}
                    <div className="form-actions"><button className="btn btn-primary" type="submit" disabled={paystackForm.processing}><ShieldCheck size={17}/>{tu("Verify and connect settlement")}</button></div>
                </form>}
            </section>

            <section className="panel settings-card">
                <div className="panel-head border-head">
                    <div><h2>{tu("Your warehouses")}</h2><p>{tu("Where your staff receive cargo. Only active warehouses appear at the receiving desk.")}</p></div>
                    <button type="button" className="btn btn-secondary" onClick={() => setAddingWarehouse(value => !value)}>
                        <Plus size={17} />{tu("Add warehouse")}</button>
                </div>

                <div className="table-wrap">
                    <table className="data-table">
                        <thead>
                            <tr><th>{tu("Warehouse")}</th><th>{tu("Location")}</th><th>{tu("Address")}</th><th>{tu("Status")}</th><th /></tr>
                        </thead>
                        <tbody>
                            {warehouses.map(warehouse => (
                                <tr key={warehouse.id}>
                                    <td><div className="primary-cell"><strong>{warehouse.name}</strong><span>{warehouse.code}</span></div></td>
                                    <td>{warehouse.city || '—'}</td>
                                    <td className="muted-cell">{warehouse.address || tu("Not set")}</td>
                                    <td>{warehouse.is_active ? tu("Active") : tu("Inactive")}</td>
                                    <td>
                                        <button
                                            type="button"
                                            className="btn btn-secondary btn-tiny"
                                            onClick={() => (!warehouse.is_active || window.confirm(tu("Deactivate :warehouse_name? It will no longer be available for receiving until reactivated.", { warehouse_name: warehouse.name }))) && router.post(route('company.warehouses.toggle', warehouse.id))}
                                        >
                                            <Power size={15} /> {warehouse.is_active ? tu("Deactivate") : tu("Activate")}
                                        </button>
                                    </td>
                                </tr>
                            ))}
                            {!warehouses.length && (
                                <tr><td colSpan={5} className="muted-cell">{tu("No warehouses yet. Add one so staff can receive cargo against it.")}</td></tr>
                            )}
                        </tbody>
                    </table>
                </div>

                {addingWarehouse && (
                    <form className="settings-inline-form" onSubmit={addWarehouse}>
                        <div className="form-grid">
                            <FormField label={tu("Warehouse name")} required error={warehouseForm.errors.name}>
                                <input value={warehouseForm.data.name} onChange={event => warehouseForm.setData('name', event.target.value)} placeholder={tu("Guangzhou Warehouse")} />
                            </FormField>
                            <FormField label={tu("City")} error={warehouseForm.errors.city}>
                                <input value={warehouseForm.data.city} onChange={event => warehouseForm.setData('city', event.target.value)} placeholder={tu("Guangzhou")} />
                            </FormField>
                            <FormField label={tu("Country code")} required error={warehouseForm.errors.country_code}>
                                <input maxLength={2} value={warehouseForm.data.country_code} onChange={event => warehouseForm.setData('country_code', event.target.value.toUpperCase())} placeholder={tu("CN")} />
                            </FormField>
                            <FormField label={tu("Timezone")} error={warehouseForm.errors.timezone}>
                                <select value={warehouseForm.data.timezone} onChange={event => warehouseForm.setData('timezone', event.target.value)}>
                                    <option value="Asia/Shanghai">{tu("Asia/Shanghai (China)")}</option>
                                    <option value="Africa/Accra">{tu("Africa/Accra (Ghana)")}</option>
                                </select>
                            </FormField>
                            <FormField label={tu("Street address")} error={warehouseForm.errors.address} className="span-2">
                                <textarea rows={2} value={warehouseForm.data.address} onChange={event => warehouseForm.setData('address', event.target.value)} />
                            </FormField>
                        </div>
                        <div className="form-actions">
                            <button type="submit" className="btn btn-primary" disabled={warehouseForm.processing}>
                                <Plus size={17} />{tu("Add warehouse")}</button>
                        </div>
                    </form>
                )}
            </section>
        </OperationsLayout>
    );
}
