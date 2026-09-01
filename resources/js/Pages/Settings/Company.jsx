import OperationsLayout from '@/Layouts/OperationsLayout';
import { Head, router, useForm } from '@inertiajs/react';
import { Building2, CheckCircle2, MapPin, MessageCircle, Phone, Plus, Power, ShieldCheck, WalletCards } from 'lucide-react';
import { PageHeading } from '@/Components/ProductUI';
import FormField from '@/Components/FormField';
import { useState } from 'react';

export default function Company({ company, warehouses = [], inviteUrl, paystack = { enabled: false, mode: 'disabled', banks: [] } }) {
    const [addingWarehouse, setAddingWarehouse] = useState(false);

    const form = useForm({
        contact_name: company.contact_name || '',
        contact_email: company.contact_email || '',
        contact_phone: company.contact_phone || '',
        support_email: company.support_email || '',
        support_phone: company.support_phone || '',
        china_warehouse_address: company.china_warehouse_address || '',
        warehouse_receiver_prefix: company.warehouse_receiver_prefix || '',
        china_warehouse_contact: company.china_warehouse_contact || '',
        ghana_office_address: company.ghana_office_address || '',
        brand_color: company.brand_color || '#2563eb',
        logo_data: company.logo_data || '',
    });

    const [copied, setCopied] = useState(false);
    const importerInviteUrl = inviteUrl || route('customer.join', company.id);
    const inviteMessage = `Join ${company.name} on Spanhaul. Create your secure importer account here: ${importerInviteUrl}`;
    const whatsappInviteUrl = `https://wa.me/?text=${encodeURIComponent(inviteMessage)}`;
    const sampleMark = `${(form.data.warehouse_receiver_prefix || 'WH').toUpperCase()}(AMA-ACCRA-001)`;
    const sampleAddressBlock = [
        `Mark: ${sampleMark}`,
        form.data.china_warehouse_contact ? `Contact: ${form.data.china_warehouse_contact}` : 'Contact: Add the China warehouse contact number',
        form.data.china_warehouse_address ? `Address: ${form.data.china_warehouse_address}` : 'Address: Add the physical China warehouse address',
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
    const onLogoFile = event => {
        const file = event.target.files?.[0];
        if (!file) return;
        const reader = new FileReader();
        reader.onload = () => form.setData('logo_data', String(reader.result));
        reader.readAsDataURL(file);
    };

    const warehouseForm = useForm({ name: '', city: '', country_code: 'CN', address: '', timezone: 'Asia/Shanghai' });
    const paystackForm = useForm({
        business_name: company.paystack_business_name || company.name,
        bank_code: '',
        account_number: '',
        confirm_account: false,
    });

    const save = event => { event.preventDefault(); form.put(route('company.settings.update')); };
    const addWarehouse = event => {
        event.preventDefault();
        warehouseForm.post(route('company.warehouses.store'), { onSuccess: () => { setAddingWarehouse(false); warehouseForm.reset(); } });
    };

    return (
        <OperationsLayout>
            <Head title="Company settings" />
            <PageHeading
                eyebrow="Your company"
                title="Company settings"
                description="Your contact details, the address importers send goods to, and your warehouses."
                actions={<div className="warehouse-chip"><Building2 size={16} /><span><strong>{company.name}</strong><small>Administrator access</small></span></div>}
            />

            <div className="settings-columns">
                <form className="panel settings-card" onSubmit={save}>
                    <div className="panel-head border-head">
                        <div><h2>Personalized China warehouse address</h2><p>Enter each part once. Spanhaul inserts every importer's own mark automatically.</p></div>
                        <MapPin size={19} />
                    </div>

                    <div className="form-grid">
                        <FormField label="Warehouse receiver prefix" required error={form.errors.warehouse_receiver_prefix} hint="2–10 letters or numbers, such as DCL.">
                            <input
                                required
                                value={form.data.warehouse_receiver_prefix}
                                onChange={event => form.setData('warehouse_receiver_prefix', event.target.value.replace(/[^A-Za-z0-9]/g, '').toUpperCase().slice(0, 10))}
                                placeholder="DCL"
                                maxLength={10}
                            />
                        </FormField>
                        <FormField label="China warehouse contact number" required error={form.errors.china_warehouse_contact}>
                            <input
                                required
                                value={form.data.china_warehouse_contact}
                                onChange={event => form.setData('china_warehouse_contact', event.target.value)}
                                placeholder="e.g. +86 138 0000 0000"
                                inputMode="tel"
                            />
                        </FormField>
                        <FormField label="Physical China warehouse address" required error={form.errors.china_warehouse_address} hint="Enter only the physical address. Do not type a name placeholder." className="span-2">
                            <textarea
                                required
                                rows={4}
                                value={form.data.china_warehouse_address}
                                onChange={event => form.setData('china_warehouse_address', event.target.value)}
                                placeholder={'Room or building\nStreet and district\nCity, province, China\nPostal code'}
                            />
                        </FormField>
                        <div className="span-2 personalized-address-preview">
                            <strong>Importer preview</strong>
                            <small>Each importer sees and copies this exact structure with their own name, location and unique number.</small>
                            <pre>{sampleAddressBlock}</pre>
                            <p>Changing the prefix affects new importer marks only. Existing marks remain unchanged so labels already on cartons stay valid.</p>
                        </div>
                        <FormField label="Ghana office address" error={form.errors.ghana_office_address} className="span-2">
                            <textarea
                                rows={3}
                                value={form.data.ghana_office_address}
                                onChange={event => form.setData('ghana_office_address', event.target.value)}
                                placeholder="Where importers collect their goods in Ghana"
                            />
                        </FormField>
                    </div>

                    {(!form.data.china_warehouse_address || !form.data.china_warehouse_contact || !form.data.warehouse_receiver_prefix) && (
                        <div className="settings-warning">
                            <strong>Complete the China warehouse details</strong>
                            <p>The importer copy block needs a receiver prefix, warehouse contact number and physical address.</p>
                        </div>
                    )}

                    <div className="form-actions">
                        <button type="submit" className="btn btn-primary" disabled={form.processing}>
                            <CheckCircle2 size={17} /> {form.processing ? 'Saving…' : 'Save company details'}
                        </button>
                    </div>
                </form>

                <form className="panel settings-card" onSubmit={save}>
                    <div className="panel-head border-head">
                        <div><h2>Contact details</h2><p>Shown to importers on their tracking pages when they need help.</p></div>
                        <Phone size={19} />
                    </div>

                    <div className="form-grid">
                        <FormField label="Contact name" error={form.errors.contact_name}>
                            <input value={form.data.contact_name} onChange={event => form.setData('contact_name', event.target.value)} />
                        </FormField>
                        <FormField label="Contact phone" error={form.errors.contact_phone}>
                            <input value={form.data.contact_phone} onChange={event => form.setData('contact_phone', event.target.value)} />
                        </FormField>
                        <FormField label="Contact email" error={form.errors.contact_email}>
                            <input type="email" value={form.data.contact_email} onChange={event => form.setData('contact_email', event.target.value)} />
                        </FormField>
                        <FormField label="Support phone (shown to importers)" error={form.errors.support_phone}>
                            <input value={form.data.support_phone} onChange={event => form.setData('support_phone', event.target.value)} />
                        </FormField>
                        <FormField label="Support email (shown to importers)" error={form.errors.support_email} className="span-2">
                            <input type="email" value={form.data.support_email} onChange={event => form.setData('support_email', event.target.value)} />
                        </FormField>
                    </div>
                    <div className="form-actions">
                        <button type="submit" className="btn btn-primary" disabled={form.processing}>
                            <CheckCircle2 size={17} /> {form.processing ? 'Saving…' : 'Save contact details'}
                        </button>
                    </div>
                </form>
            </div>

            <form className="panel settings-card" onSubmit={save}>
                <div className="panel-head border-head">
                    <div><h2>Your branding & importer invite</h2><p>Your logo and colour appear to your importers; share one invite link to onboard them.</p></div>
                </div>
                <div className="form-grid" style={{ padding: '18px 20px 0' }}>
                    <FormField label="Company logo">
                        <input type="file" accept="image/*" onChange={onLogoFile} />
                    </FormField>
                    <FormField label="Brand colour">
                        <input type="color" value={form.data.brand_color} onChange={event => form.setData('brand_color', event.target.value)} style={{ height: 42, width: '100%', border: '1px solid var(--line-strong)', borderRadius: 8, background: '#fff' }} />
                    </FormField>
                    <div className="span-2 brand-chip" style={{ padding: '0 0 6px' }}>
                        {form.data.logo_data ? <img className="company-logo-sm" src={form.data.logo_data} alt="logo preview" /> : <span className="join-logo-fallback" style={{ background: form.data.brand_color, width: 34, height: 34, fontSize: 13 }}>{company.name.split(' ').map(w => w[0]).slice(0,2).join('')}</span>}
                        <strong style={{ color: form.data.brand_color }}>{company.name}</strong>
                    </div>
                    <FormField label="Importer invite link" className="span-2">
                        <div className="invite-link-control">
                            <input readOnly value={importerInviteUrl} onFocus={e => e.target.select()} />
                            <button type="button" className="btn btn-secondary" onClick={copyInvite}>{copied ? 'Copied' : 'Copy link'}</button>
                            <a className="btn btn-whatsapp" href={whatsappInviteUrl} target="_blank" rel="noreferrer"><MessageCircle size={16} />Share on WhatsApp</a>
                        </div>
                        <small>Share this public customer-portal link in WhatsApp chats or channels, by SMS, or by email. An importer securely registers their name, phone number, city/location and personal PIN.</small>
                    </FormField>
                </div>
                <div className="form-actions">
                    <button type="submit" className="btn btn-primary" disabled={form.processing}>
                        <CheckCircle2 size={17} /> {form.processing ? 'Saving…' : 'Save branding'}
                    </button>
                </div>
            </form>

            <section className="panel settings-card paystack-setup-card">
                <div className="panel-head border-head">
                    <div><h2>Importer payments through Paystack</h2><p>Connect the Ghana settlement account that should receive your importers’ shipping payments directly.</p></div>
                    <WalletCards size={19} />
                </div>
                <div className="paystack-explainer">
                    <ShieldCheck size={20}/><span><strong>No Spanhaul platform fee at launch</strong><small>Paystack processes checkout and settles this company’s share to its verified subaccount. Spanhaul never stores the full bank account number.</small></span>
                </div>
                {company.paystack_connection_status === 'connected' && <div className="paystack-connected"><CheckCircle2 size={20}/><span><strong>{company.paystack_account_name}</strong><small>{company.paystack_bank_name} · account ending {company.paystack_account_last4} · {company.paystack_mode||'unknown'} mode{company.paystack_mode!==paystack.mode&&paystack.enabled?' · reconnect for the active mode':''}</small></span></div>}
                {!paystack.enabled ? <div className="paystack-coming-soon"><strong>Paystack onboarding is coming soon</strong><p>The platform Paystack account and signed webhook must pass test mode before bank-account connection opens. You can already confirm bills, share balances between China and Ghana, and send in-app payment reminders.</p></div> : <form className="form-body" onSubmit={event => { event.preventDefault(); paystackForm.post(route('company.paystack.connect'), { preserveScroll: true, onSuccess: () => paystackForm.reset('bank_code', 'account_number', 'confirm_account') }); }}>
                    {paystack.error && <p className="form-error" role="alert">{paystack.error}</p>}
                    <div className="form-grid">
                        <FormField label="Business name" required error={paystackForm.errors.business_name}><input value={paystackForm.data.business_name} onChange={event=>paystackForm.setData('business_name',event.target.value)}/></FormField>
                        <FormField label="Settlement bank" required error={paystackForm.errors.bank_code}><select value={paystackForm.data.bank_code} onChange={event=>paystackForm.setData('bank_code',event.target.value)}><option value="">Choose bank</option>{paystack.banks.map(bank=><option key={bank.code} value={bank.code}>{bank.name}</option>)}</select></FormField>
                        <FormField label="Account number" required error={paystackForm.errors.account_number} className="span-2"><input inputMode="numeric" autoComplete="off" value={paystackForm.data.account_number} onChange={event=>paystackForm.setData('account_number',event.target.value.replace(/\D/g,''))} placeholder="Paystack verifies this before saving"/></FormField>
                        <label className="checkbox-line span-2"><input type="checkbox" checked={paystackForm.data.confirm_account} onChange={event=>paystackForm.setData('confirm_account',event.target.checked)}/><span><strong>I have checked the bank and account number</strong><small>Future importer payments will settle to this account.</small></span></label>
                    </div>
                    {paystackForm.errors.confirm_account && <p className="form-error">{paystackForm.errors.confirm_account}</p>}
                    <div className="form-actions"><button className="btn btn-primary" type="submit" disabled={paystackForm.processing}><ShieldCheck size={17}/>Verify and connect settlement</button></div>
                </form>}
            </section>

            <section className="panel settings-card">
                <div className="panel-head border-head">
                    <div><h2>Your warehouses</h2><p>Where your staff receive cargo. Only active warehouses appear at the receiving desk.</p></div>
                    <button type="button" className="btn btn-secondary" onClick={() => setAddingWarehouse(value => !value)}>
                        <Plus size={17} /> Add warehouse
                    </button>
                </div>

                <div className="table-wrap">
                    <table className="data-table">
                        <thead>
                            <tr><th>Warehouse</th><th>Location</th><th>Address</th><th>Status</th><th /></tr>
                        </thead>
                        <tbody>
                            {warehouses.map(warehouse => (
                                <tr key={warehouse.id}>
                                    <td><div className="primary-cell"><strong>{warehouse.name}</strong><span>{warehouse.code}</span></div></td>
                                    <td>{warehouse.city || '—'}</td>
                                    <td className="muted-cell">{warehouse.address || 'Not set'}</td>
                                    <td>{warehouse.is_active ? 'Active' : 'Inactive'}</td>
                                    <td>
                                        <button
                                            type="button"
                                            className="btn btn-secondary btn-tiny"
                                            onClick={() => (!warehouse.is_active || window.confirm(`Deactivate ${warehouse.name}? It will no longer be available for receiving until reactivated.`)) && router.post(route('company.warehouses.toggle', warehouse.id))}
                                        >
                                            <Power size={15} /> {warehouse.is_active ? 'Deactivate' : 'Activate'}
                                        </button>
                                    </td>
                                </tr>
                            ))}
                            {!warehouses.length && (
                                <tr><td colSpan={5} className="muted-cell">No warehouses yet. Add one so staff can receive cargo against it.</td></tr>
                            )}
                        </tbody>
                    </table>
                </div>

                {addingWarehouse && (
                    <form className="settings-inline-form" onSubmit={addWarehouse}>
                        <div className="form-grid">
                            <FormField label="Warehouse name" required error={warehouseForm.errors.name}>
                                <input value={warehouseForm.data.name} onChange={event => warehouseForm.setData('name', event.target.value)} placeholder="Guangzhou Warehouse" />
                            </FormField>
                            <FormField label="City" error={warehouseForm.errors.city}>
                                <input value={warehouseForm.data.city} onChange={event => warehouseForm.setData('city', event.target.value)} placeholder="Guangzhou" />
                            </FormField>
                            <FormField label="Country code" required error={warehouseForm.errors.country_code}>
                                <input maxLength={2} value={warehouseForm.data.country_code} onChange={event => warehouseForm.setData('country_code', event.target.value.toUpperCase())} placeholder="CN" />
                            </FormField>
                            <FormField label="Timezone" error={warehouseForm.errors.timezone}>
                                <select value={warehouseForm.data.timezone} onChange={event => warehouseForm.setData('timezone', event.target.value)}>
                                    <option value="Asia/Shanghai">Asia/Shanghai (China)</option>
                                    <option value="Africa/Accra">Africa/Accra (Ghana)</option>
                                </select>
                            </FormField>
                            <FormField label="Street address" error={warehouseForm.errors.address} className="span-2">
                                <textarea rows={2} value={warehouseForm.data.address} onChange={event => warehouseForm.setData('address', event.target.value)} />
                            </FormField>
                        </div>
                        <div className="form-actions">
                            <button type="submit" className="btn btn-primary" disabled={warehouseForm.processing}>
                                <Plus size={17} /> Add warehouse
                            </button>
                        </div>
                    </form>
                )}
            </section>
        </OperationsLayout>
    );
}
