import OperationsLayout from '@/Layouts/OperationsLayout';
import InputError from '@/Components/InputError';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { AlertTriangle, Building2, CheckCircle2, Info, MapPin, MessageCircle, Phone, Plane, Plus, Power, ShieldCheck, Ship, Undo2, WalletCards } from 'lucide-react';
import { PageHeading } from '@/Components/ProductUI';
import { cloneElement, useId, useRef, useState } from 'react';
import { tu } from '@/Hooks/useI18n';
import ChinaAddressCard, { buildPreviewAddressFields } from '@/Components/ChinaAddressCard';

const LOGO_TARGET_LENGTH = 280000;
const LOGO_MAX_SOURCE_BYTES = 10 * 1024 * 1024;

const TABS = [
    { id: 'brand', label: 'Brand & Contact' },
    { id: 'warehouse', label: 'Warehouses & Address' },
    { id: 'billing', label: 'Pricing & Billing' },
    { id: 'payments', label: 'Payments' },
];

const TILE_SUB = {
    brand: 'Company contact details and logo',
    warehouse: 'Warehouses and where goods arrive',
    billing: 'Pricing and billing rules',
    payments: 'Online payment setup',
};

// Which tab owns each field of the single Save Changes form. Used to jump to
// the tab that holds a validation error.
const TAB_FIELDS = {
    brand: ['brand_color', 'logo_data', 'contact_name', 'contact_email', 'contact_phone', 'support_email', 'support_phone'],
    warehouse: [
        'warehouse_receiver_prefix',
        'china_warehouse_region', 'china_warehouse_address', 'china_warehouse_receiver', 'china_warehouse_contact', 'china_warehouse_zip',
        'has_separate_sea_warehouse',
        'china_sea_warehouse_region', 'china_sea_warehouse_address', 'china_sea_warehouse_receiver', 'china_sea_warehouse_contact', 'china_sea_warehouse_zip',
        'ghana_office_address',
    ],
    billing: ['billing_style', 'usd_rate_per_cbm', 'ghs_per_usd', 'cargo_detail_stage', 'importer_bill_show_sms', 'importer_bill_show_platform_fee'],
    payments: ['momo_number', 'momo_account_name'],
};

function buildSettings(company) {
    return {
        brand_color: company.brand_color || '#16324F',
        logo_data: company.logo_data || '',
        contact_name: company.contact_name || '',
        contact_email: company.contact_email || '',
        contact_phone: company.contact_phone || '',
        support_email: company.support_email || '',
        support_phone: company.support_phone || '',
        momo_number: company.momo_number || '',
        momo_account_name: company.momo_account_name || '',
        importer_bill_show_sms: !!company.importer_bill_show_sms,
        importer_bill_show_platform_fee: !!company.importer_bill_show_platform_fee,
        china_warehouse_region: company.china_warehouse_region || '',
        china_warehouse_address: company.china_warehouse_address || '',
        china_warehouse_receiver: company.china_warehouse_receiver || '',
        warehouse_receiver_prefix: company.warehouse_receiver_prefix || '',
        china_warehouse_contact: company.china_warehouse_contact || '',
        china_warehouse_zip: company.china_warehouse_zip || '',
        has_separate_sea_warehouse: company.has_separate_sea_warehouse ?? true,
        china_sea_warehouse_region: company.china_sea_warehouse_region || '',
        china_sea_warehouse_address: company.china_sea_warehouse_address || '',
        china_sea_warehouse_receiver: company.china_sea_warehouse_receiver || '',
        china_sea_warehouse_contact: company.china_sea_warehouse_contact || '',
        china_sea_warehouse_zip: company.china_sea_warehouse_zip || '',
        ghana_office_address: company.ghana_office_address || '',
        cargo_detail_stage: company.cargo_detail_stage || 'china',
        billing_style: company.billing_style || 'cedis',
        usd_rate_per_cbm: company.usd_rate_per_cbm ?? '',
        ghs_per_usd: company.ghs_per_usd ?? '',
    };
}

const sameValue = (a, b) => String(typeof a === 'boolean' ? (a ? 1 : 0) : (a ?? '')) === String(typeof b === 'boolean' ? (b ? 1 : 0) : (b ?? ''));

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
                    // WebP keeps transparent logo backgrounds at a small size.
                    // Browsers without WebP fall back to PNG; the loop still applies.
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

/* ---------- small building blocks ---------- */

// Hover, focus or tap the (i) to read the explanation. Keeps long paragraphs out of the layout.
function Tip({ text }) {
    const [open, setOpen] = useState(false);
    return (
        <span style={{ position: 'relative', display: 'inline-flex' }}>
            <button
                type="button"
                aria-label={tu('More information')}
                aria-expanded={open}
                onClick={() => setOpen(value => !value)}
                onMouseEnter={() => setOpen(true)}
                onMouseLeave={() => setOpen(false)}
                onFocus={() => setOpen(true)}
                onBlur={() => setOpen(false)}
                style={{ border: 0, background: 'none', padding: 0, cursor: 'help', color: '#6F767D', display: 'inline-flex' }}
            >
                <Info size={15} />
            </button>
            {open && (
                <span
                    role="tooltip"
                    style={{ position: 'absolute', left: 0, top: '100%', marginTop: 6, zIndex: 30, width: 280, background: '#16324F', color: '#fff', fontSize: 12, lineHeight: 1.45, fontWeight: 400, padding: '9px 11px', borderRadius: 8, boxShadow: '0 8px 20px rgba(0,0,0,.18)' }}
                >
                    {text}
                </span>
            )}
        </span>
    );
}

// Says who sees the field, so nobody has to guess whether an importer reads it.
function Audience({ who }) {
    const importers = who === 'importers';
    return (
        <span
            style={{
                fontSize: 11,
                fontWeight: 600,
                padding: '2px 8px',
                borderRadius: 999,
                background: importers ? '#E8F1FB' : '#F1F2F4',
                color: importers ? '#16324F' : '#4B5259',
                whiteSpace: 'nowrap',
            }}
        >
            {importers ? tu('Importers see this') : tu('Team only')}
        </span>
    );
}

// A labelled field. The label sits outside the <label> wrapper so the tooltip button never toggles the input.
function Field({ label, required, error, hint, tip, who, className = '', children }) {
    const id = useId();
    return (
        <div className={className} style={{ display: 'flex', flexDirection: 'column', gap: 6 }}>
            <div style={{ display: 'flex', alignItems: 'center', gap: 8, flexWrap: 'wrap' }}>
                <label htmlFor={id} style={{ display: 'inline', flexDirection: 'row', fontWeight: 600, fontSize: 13 }}>
                    {label}{required && <b> *</b>}
                </label>
                {tip && <Tip text={tip} />}
                {who && <Audience who={who} />}
            </div>
            {cloneElement(children, { id })}
            {hint && <small className="form-hint">{hint}</small>}
            <InputError message={error} />
        </div>
    );
}

// On/off switch for a billing rule. Description is one short line; detail sits in the tooltip.
function Switch({ checked, onChange, label, description, tip, who }) {
    const id = useId();
    return (
        <div style={{ display: 'flex', alignItems: 'center', gap: 16, padding: '14px 0', borderTop: '1px solid var(--line-strong, #E3E6EA)' }}>
            <div style={{ flex: 1, minWidth: 0 }}>
                <div style={{ display: 'flex', alignItems: 'center', gap: 8, flexWrap: 'wrap' }}>
                    <strong id={id} style={{ fontSize: 14 }}>{label}</strong>
                    {tip && <Tip text={tip} />}
                    <Audience who={who} />
                </div>
                <small style={{ color: '#6F767D', fontSize: 12, display: 'block', marginTop: 3 }}>{description}</small>
            </div>
            <button
                type="button"
                role="switch"
                aria-checked={checked}
                aria-labelledby={id}
                onClick={() => onChange(!checked)}
                style={{
                    position: 'relative',
                    flex: '0 0 auto',
                    width: 46,
                    height: 26,
                    borderRadius: 999,
                    border: 0,
                    cursor: 'pointer',
                    background: checked ? '#16324F' : '#C9CED4',
                    transition: 'background .15s',
                }}
            >
                <span
                    style={{
                        position: 'absolute',
                        top: 3,
                        left: checked ? 23 : 3,
                        width: 20,
                        height: 20,
                        borderRadius: '50%',
                        background: '#fff',
                        boxShadow: '0 1px 3px rgba(0,0,0,.25)',
                        transition: 'left .15s',
                    }}
                />
            </button>
        </div>
    );
}

function Card({ title, description, icon, children, footer, className = '', style }) {
    return (
        <section className={`panel settings-card ${className}`} style={style}>
            <div className="panel-head border-head">
                <div><h2>{title}</h2>{description && <p>{description}</p>}</div>
                {icon}
            </div>
            {children}
            {footer}
        </section>
    );
}

/* ---------- page ---------- */

// Contrast of a colour used as text on white (WCAG). Below 4.5 the warning shows.
function brandContrastOnWhite(hex) {
    if (!/^#[0-9A-Fa-f]{6}$/.test(hex || '')) return null;
    const lin = [1, 3, 5].map(i => parseInt(hex.slice(i, i + 2), 16) / 255)
        .map(v => (v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4)));
    const luminance = 0.2126 * lin[0] + 0.7152 * lin[1] + 0.0722 * lin[2];
    return 1.05 / (luminance + 0.05);
}

export default function Company({ company, warehouses = [], invites = [], inviteUrl = null, paystack = { enabled: false, mode: 'disabled', banks: [] } }) {
    const [tab, setTab] = useState('brand');
    const [addingWarehouse, setAddingWarehouse] = useState(false);
    const [logoProcessing, setLogoProcessing] = useState(false);
    const [copied, setCopied] = useState(false);
    const logoInput = useRef(null);

    // One form for every company setting. The baseline is what the server last
    // confirmed; only fields that differ from it are sent, so the logo payload
    // (up to 500 KB) is never resent unless it changed.
    const baseline = useRef(buildSettings(company));
    const settings = useForm(buildSettings(company));

    const changedOnly = data => Object.fromEntries(
        Object.entries(data).filter(([key, value]) => !sameValue(value, baseline.current[key])),
    );
    const hasChanges = Object.keys(settings.data).some(key => !sameValue(settings.data[key], baseline.current[key]));

    const saveSettings = event => {
        event.preventDefault();
        if (logoProcessing) return;
        const submitted = { ...settings.data };
        settings.transform(changedOnly);
        settings.put(route('company.settings.update'), {
            preserveScroll: true,
            onSuccess: () => {
                baseline.current = submitted;
                settings.setDefaults();
                if (logoInput.current) logoInput.current.value = '';
            },
            onError: errors => {
                const firstTab = TABS.find(item => Object.keys(errors).some(key => TAB_FIELDS[item.id].includes(key)));
                if (firstTab) setTab(firstTab.id);
            },
        });
    };

    const discardChanges = () => {
        settings.clearErrors();
        settings.setData(baseline.current);
        if (logoInput.current) logoInput.current.value = '';
    };

    const set = key => event => settings.setData(key, event.target.value);

    const imInvites = invites.filter(invite => !invite.expired && invite.url);
    const importerInviteUrl = imInvites[0]?.url || null;
    const inviteMessage = importerInviteUrl
        ? `Join ${company.name} on Spanhaul. Create your secure importer account here: ${importerInviteUrl}`
        : `Join ${company.name} on Spanhaul.`;
    const whatsappInviteUrl = `https://wa.me/?text=${encodeURIComponent(inviteMessage)}`;
    const airPreview = buildPreviewAddressFields({
        prefix: settings.data.warehouse_receiver_prefix,
        region: settings.data.china_warehouse_region,
        address: settings.data.china_warehouse_address,
        receiver: settings.data.china_warehouse_receiver,
        contact: settings.data.china_warehouse_contact,
        zip: settings.data.china_warehouse_zip,
    });
    const seaPreview = buildPreviewAddressFields({
        prefix: settings.data.warehouse_receiver_prefix,
        region: settings.data.china_sea_warehouse_region,
        address: settings.data.china_sea_warehouse_address,
        receiver: settings.data.china_sea_warehouse_receiver || settings.data.china_warehouse_receiver,
        contact: settings.data.china_sea_warehouse_contact || settings.data.china_warehouse_contact,
        zip: settings.data.china_sea_warehouse_zip,
    });
    const sampleMark = airPreview.sampleMark;
    const setFieldValue = (key, value) => settings.setData(key, value);
    const bulkFillFields = (mapped) => settings.setData(prev => ({ ...prev, ...mapped }));
    const copyAirToSea = () => settings.setData(prev => ({
        ...prev,
        china_sea_warehouse_region: prev.china_warehouse_region,
        china_sea_warehouse_address: prev.china_warehouse_address,
        china_sea_warehouse_receiver: prev.china_warehouse_receiver,
        china_sea_warehouse_contact: prev.china_warehouse_contact,
        china_sea_warehouse_zip: prev.china_warehouse_zip,
    }));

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

        settings.clearErrors('logo_data');
        setLogoProcessing(true);
        try {
            settings.setData('logo_data', await optimiseLogo(file));
        } catch (error) {
            settings.setError('logo_data', error.message || 'Choose another logo file.');
            event.target.value = '';
        } finally {
            setLogoProcessing(false);
        }
    };

    // Warehouses and Paystack keep their own endpoints, so they stay out of the
    // Save Changes form. Their inputs are plain fields with explicit buttons.
    const blockEnterSubmit = event => { if (event.key === 'Enter' && event.target.tagName === 'INPUT') event.preventDefault(); };

    const warehouseForm = useForm({ name: '', city: '', country_code: 'CN', address: '', shipping_method: 'both', timezone: 'Asia/Shanghai' });
    const addWarehouse = () => {
        warehouseForm.post(route('company.warehouses.store'), { onSuccess: () => { setAddingWarehouse(false); warehouseForm.reset(); } });
    };

    const paystackForm = useForm({
        business_name: company.paystack_business_name || company.name,
        bank_code: '',
        account_number: '',
        confirm_account: false,
    });
    const connectPaystack = () => {
        paystackForm.post(route('company.paystack.connect'), { preserveScroll: true, onSuccess: () => paystackForm.reset('bank_code', 'account_number', 'confirm_account') });
    };

    const missingWarehouseDetails = !settings.data.china_warehouse_address || !settings.data.china_warehouse_contact || !settings.data.warehouse_receiver_prefix;
    const errorCount = Object.keys(settings.errors).length;
    const firstError = Object.values(settings.errors)[0];

    return (
        <OperationsLayout>
            <Head title={tu("Company settings")} />
            <style>{`
                .company-settings-form { padding-bottom: 112px; }
                .company-save-bar { position: sticky; bottom: 0; }
                /* The staff bottom navigation is 72px tall up to 880px wide: keep the bar clear of it. */
                @media (max-width: 880px) {
                    .company-save-bar { bottom: calc(env(safe-area-inset-bottom, 0px) + 98px); }
                }
            `}</style>
            <PageHeading
                eyebrow={tu("Your company")}
                title={tu("Company settings")}
                description={tu("Your contact details, where importers send goods, and how you bill them.")}
                actions={<div className="warehouse-chip"><Building2 size={16} /><span><strong>{company.name}</strong><small>{tu("Administrator access")}</small></span></div>}
            />

            <style>{`
                .settings-hub { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin: 4px 0 16px; }
                .settings-hub-tabs { display: contents; }
                .settings-tile { display: flex; flex-direction: column; gap: 6px; text-align: left; background: #fff; border: 1px solid #E2E8F0; border-radius: 16px; padding: 16px; min-height: 96px; cursor: pointer; font: inherit; color: #0F172A; text-decoration: none; box-shadow: 0 2px 4px rgba(0,0,0,.02); }
                .settings-tile.is-active { border-color: #3B82F6; box-shadow: 0 0 0 1px #3B82F6; }
                .settings-tile-title { font-size: 15px; font-weight: 700; }
                .settings-tile-sub { font-size: 13px; color: #64748B; line-height: 1.35; }
                @media (min-width: 1024px) { .settings-hub { grid-template-columns: repeat(5, minmax(0, 1fr)); } }
            `}</style>
            <div className="settings-hub">
                <div role="tablist" aria-label={tu("Company settings sections")} className="settings-hub-tabs">
                    {TABS.map(item => {
                        const active = tab === item.id;
                        return (
                            <button
                                key={item.id}
                                type="button"
                                role="tab"
                                id={`company-tab-${item.id}`}
                                aria-selected={active}
                                aria-controls={`company-panel-${item.id}`}
                                onClick={() => setTab(item.id)}
                                className={`settings-tile${active ? ' is-active' : ''}`}
                            >
                                <span className="settings-tile-title">{tu(item.label)}</span>
                                <span className="settings-tile-sub">{tu(TILE_SUB[item.id])}</span>
                            </button>
                        );
                    })}
                </div>
                <Link className="settings-tile" href={route('team.index')}>
                    <span className="settings-tile-title">{tu("Team & Permissions")}</span>
                    <span className="settings-tile-sub">{tu("Staff accounts and what each can do")}</span>
                </Link>
            </div>

            <form className="company-settings-form" onSubmit={saveSettings} noValidate>
                {tab === 'brand' && (
                    <div role="tabpanel" id="company-panel-brand" aria-labelledby="company-tab-brand" className="settings-columns">
                        <Card
                            title={tu("Brand")}
                            description={tu("Your logo and colour appear on what importers see.")}
                            icon={<Building2 size={19} />}
                        >
                            <div className="form-grid" style={{ padding: '18px 20px 0' }}>
                                <Field label={tu("Company logo")} error={settings.errors.logo_data} who="importers" hint={logoProcessing ? tu("Preparing a compact logo…") : tu("PNG, JPEG, WebP or GIF. Large images are reduced automatically.")}>
                                    <input ref={logoInput} type="file" accept="image/png,image/jpeg,image/webp,image/gif" onChange={onLogoFile} disabled={logoProcessing} />
                                </Field>
                                <Field label={tu("Brand colour")} who="importers" hint={(() => { const ratio = brandContrastOnWhite(settings.data.brand_color); return ratio !== null && ratio < 4.5 ? <span role="status" style={{ color: '#9A3412' }}>{tu("This colour is too pale for text on white. Importers may find the company name hard to read. Choose a darker colour.")}</span> : undefined; })()}>
                                    <input type="color" value={settings.data.brand_color} onChange={set('brand_color')} style={{ height: 42, width: '100%', border: '1px solid var(--line-strong)', borderRadius: 8, background: '#fff' }} />
                                </Field>
                                <div className="span-2 brand-chip" style={{ padding: '0 0 6px' }}>
                                    {settings.data.logo_data ? <img className="company-logo-sm" src={settings.data.logo_data} alt={tu("logo preview")} /> : <span className="join-logo-fallback" style={{ background: settings.data.brand_color, width: 34, height: 34, fontSize: 16 }}>{company.name.split(' ').map(w => w[0]).slice(0, 2).join('')}</span>}
                                    <strong style={{ color: settings.data.brand_color }}>{company.name}</strong>
                                </div>
                            </div>
                        </Card>

                        <Card
                            title={tu("Importer invite link")}
                            description={tu("Share one link so importers can create their accounts. Each link lasts 24 hours.")}
                            icon={<MessageCircle size={19} />}
                        >
                            <div className="form-grid" style={{ padding: '18px 20px 0' }}>
                                <div className="span-2">
                                    {importerInviteUrl ? (
                                        <div className="invite-link-control">
                                            <input readOnly value={importerInviteUrl} onFocus={e => e.target.select()} aria-label={tu("Importer invite link")} />
                                            <button type="button" className="btn btn-secondary" onClick={copyInvite}>{copied ? tu("Copied") : tu("Copy link")}</button>
                                            <a className="btn btn-whatsapp" href={whatsappInviteUrl} target="_blank" rel="noreferrer"><MessageCircle size={16} />{tu("Share on WhatsApp")}</a>
                                        </div>
                                    ) : (
                                        <p className="invite-empty">{tu("No active invite link. Generate one below.")}</p>
                                    )}
                                    <div className="invite-actions">
                                        <button type="button" className="btn btn-primary" onClick={() => router.post(route('company.invites.store'), {}, { preserveScroll: true })}>
                                            <Plus size={16} />{' '}{tu("Generate new 24-hour link")}
                                        </button>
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
                                </div>
                            </div>
                        </Card>

                        <Card
                            title={tu("Contact details")}
                            description={tu("Who importers reach for help. Blank fields are simply not shown.")}
                            icon={<Phone size={19} />}
                        >
                            <div className="form-grid" style={{ padding: '18px 20px 0' }}>
                                <Field label={tu("Contact name")} error={settings.errors.contact_name} tip={tu("Your own team's contact. Shown to your team only unless you fill in the support fields below.")}>
                                    <input value={settings.data.contact_name} onChange={set('contact_name')} />
                                </Field>
                                <Field label={tu("Contact phone")} error={settings.errors.contact_phone} tip={tu("Used by your team for internal follow-up.")}>
                                    <input value={settings.data.contact_phone} onChange={set('contact_phone')} inputMode="tel" />
                                </Field>
                                <Field label={tu("Contact email")} error={settings.errors.contact_email} tip={tu("Used by your team for internal follow-up.")}>
                                    <input type="email" value={settings.data.contact_email} onChange={set('contact_email')} />
                                </Field>
                                <Field label={tu("Support phone")} error={settings.errors.support_phone} who="importers" tip={tu("Shown to importers on their tracking pages when they need help.")}>
                                    <input value={settings.data.support_phone} onChange={set('support_phone')} inputMode="tel" />
                                </Field>
                                <Field label={tu("Support email")} error={settings.errors.support_email} who="importers" className="span-2" tip={tu("Shown to importers on their tracking pages when they need help.")}>
                                    <input type="email" value={settings.data.support_email} onChange={set('support_email')} />
                                </Field>
                            </div>
                        </Card>
                    </div>
                )}

                {tab === 'warehouse' && (
                    <div role="tabpanel" id="company-panel-warehouse" aria-labelledby="company-tab-warehouse" className="warehouse-tab-stack">
                        <Card
                            title={tu("Shipping mark & China warehouse setup")}
                            description={tu("Step 1: Set your importer shipping mark prefix. Air and Sea warehouse fields are separate by default — switch on Merge if both use one address.")}
                            icon={<ShieldCheck size={19} />}
                        >
                            <div className="form-grid" style={{ padding: '18px 20px 6px' }}>
                                <Field
                                    label={tu("Receiver prefix")}
                                    required
                                    error={settings.errors.warehouse_receiver_prefix}
                                    who="importers"
                                    tip={tu("Two to ten letters or numbers, such as DCL. It starts every importer's shipping mark.")}
                                    hint={tu("Sample shipping mark: :value1", { value1: sampleMark })}
                                >
                                    <input
                                        required
                                        value={settings.data.warehouse_receiver_prefix}
                                        onChange={event => settings.setData('warehouse_receiver_prefix', event.target.value.replace(/[^A-Za-z0-9]/g, '').toUpperCase().slice(0, 10))}
                                        placeholder={tu("DCL")}
                                        maxLength={10}
                                    />
                                </Field>
                                <div style={{ display: 'flex', alignItems: 'center' }}>
                                    <Switch
                                        checked={!settings.data.has_separate_sea_warehouse}
                                        onChange={merge => settings.setData(prev => ({
                                            ...prev,
                                            has_separate_sea_warehouse: !merge,
                                            ...(merge && !prev.china_warehouse_address && prev.china_sea_warehouse_address ? {
                                                china_warehouse_region: prev.china_sea_warehouse_region,
                                                china_warehouse_address: prev.china_sea_warehouse_address,
                                                china_warehouse_receiver: prev.china_sea_warehouse_receiver,
                                                china_warehouse_contact: prev.china_sea_warehouse_contact,
                                                china_warehouse_zip: prev.china_sea_warehouse_zip,
                                            } : {}),
                                        }))}
                                        label={tu("Merge Air & Sea warehouse addresses")}
                                        description={tu("Switch on to merge Air and Sea into one shared China warehouse address. Off by default so Air and Sea stay separate.")}
                                        who="importers"
                                        tip={tu("Air and Sea forms start separate by default. Switch this on if Air and Sea parcels arrive at the same China address.")}
                                    />
                                </div>
                            </div>
                        </Card>

                        <div className={settings.data.has_separate_sea_warehouse ? 'china-address-pair' : 'china-address-single'}>
                            <ChinaAddressCard
                                mode={settings.data.has_separate_sea_warehouse ? 'air' : 'both'}
                                values={settings.data}
                                errors={settings.errors}
                                onChange={setFieldValue}
                                onBulkFill={bulkFillFields}
                                required
                                sampleMark={sampleMark}
                            />
                            {settings.data.has_separate_sea_warehouse && (
                                <ChinaAddressCard
                                    mode="sea"
                                    values={settings.data}
                                    errors={settings.errors}
                                    onChange={setFieldValue}
                                    onBulkFill={bulkFillFields}
                                    onCopyFromAir={copyAirToSea}
                                    required={false}
                                    sampleMark={sampleMark}
                                />
                            )}
                        </div>

                        <Card
                            title={tu("What importers copy for suppliers")}
                            description={tu("Live preview of the structured fields and full address block shown on each importer's dashboard.")}
                            icon={<MapPin size={19} />}
                        >
                            <div className="personalized-address-preview" style={{ margin: '18px 20px 0' }}>
                                {settings.data.has_separate_sea_warehouse ? (
                                    <div className="personalized-address-split">
                                        {[
                                            { key: 'air', pillClass: 'method-pill method-air', icon: <Plane size={13} />, label: tu("Air cargo address"), preview: airPreview, usingAirFallback: false },
                                            { key: 'sea', pillClass: 'method-pill method-sea', icon: <Ship size={13} />, label: tu("Sea cargo address"), preview: (settings.data.china_sea_warehouse_address || '').trim() ? seaPreview : airPreview, usingAirFallback: !(settings.data.china_sea_warehouse_address || '').trim() },
                                        ].map(item => (
                                            <div key={item.key} className="preview-method-box">
                                                <span className={item.pillClass}>{item.icon} {item.label}</span>
                                                {item.usingAirFallback && (
                                                    <small style={{ color: '#64748B', fontSize: 12 }}>
                                                        {tu("Sea address blank — importers use the Air address above until you fill Sea or merge Air & Sea.")}
                                                    </small>
                                                )}
                                                <dl className="preview-1688-dl">
                                                    <div><dt>{tu("Region")}</dt><dd>{item.preview.region || '—'}</dd></div>
                                                    <div><dt>{tu("Detailed address")}</dt><dd>{item.preview.addressWithMark}</dd></div>
                                                    <div><dt>{tu("Receiver")}</dt><dd>{item.preview.receiverWithMark}</dd></div>
                                                    <div><dt>{tu("Phone")}</dt><dd>{item.preview.contact || '—'}</dd></div>
                                                    {item.preview.zip && <div><dt>{tu("Zip code")}</dt><dd>{item.preview.zip}</dd></div>}
                                                </dl>
                                                <pre>{item.preview.block}</pre>
                                            </div>
                                        ))}
                                    </div>
                                ) : (
                                    <div className="preview-method-box">
                                        <span className="method-pill method-both"><MapPin size={13} /> {tu("China warehouse (Air & Sea)")}</span>
                                        <dl className="preview-1688-dl">
                                            <div><dt>{tu("Region")}</dt><dd>{airPreview.region || '—'}</dd></div>
                                            <div><dt>{tu("Detailed address")}</dt><dd>{airPreview.addressWithMark}</dd></div>
                                            <div><dt>{tu("Receiver")}</dt><dd>{airPreview.receiverWithMark}</dd></div>
                                            <div><dt>{tu("Phone")}</dt><dd>{airPreview.contact || '—'}</dd></div>
                                            {airPreview.zip && <div><dt>{tu("Zip code")}</dt><dd>{airPreview.zip}</dd></div>}
                                        </dl>
                                        <pre>{airPreview.block}</pre>
                                    </div>
                                )}
                            </div>
                            {missingWarehouseDetails && (
                                <div className="settings-warning" style={{ display: 'flex', gap: 10, alignItems: 'flex-start', marginBottom: 14 }}>
                                    <AlertTriangle size={18} style={{ flexShrink: 0 }} />
                                    <div>
                                        <strong>{tu("Complete the China warehouse details")}</strong>
                                        <p>{tu("The importer copy block needs a receiver prefix, warehouse phone number and physical address.")}</p>
                                    </div>
                                </div>
                            )}
                            <div style={{ height: 18 }} />
                        </Card>

                        <Card
                            title={tu("Ghana office & collection address")}
                            description={tu("Where importers come to clear or collect their goods in Ghana. Shown on bills, tracking and the importer portal.")}
                            icon={<Building2 size={19} />}
                        >
                            <div className="form-grid" style={{ padding: '18px 20px 6px' }}>
                                <Field label={tu("Ghana office address")} error={settings.errors.ghana_office_address} who="importers" className="span-2" tip={tu("Where importers collect their goods in Ghana.")}>
                                    <textarea rows={2} value={settings.data.ghana_office_address} onChange={set('ghana_office_address')} placeholder={tu("Where importers collect their goods in Ghana")} />
                                </Field>
                            </div>
                        </Card>

                        <section className="panel settings-card" onKeyDown={blockEnterSubmit}>
                            <div className="panel-head border-head">
                                <div>
                                    <h2>{tu("Internal receiving warehouses (staff desk)")}</h2>
                                    <p>{tu("Locations your China and Ghana staff pick when scanning incoming parcels. Only active warehouses appear at the receiving desk.")}</p>
                                </div>
                                <button type="button" className="btn btn-secondary" onClick={() => setAddingWarehouse(value => !value)}>
                                    <Plus size={17} />{tu("Add warehouse")}
                                </button>
                            </div>

                            <div className="table-wrap">
                                <table className="data-table">
                                    <thead>
                                        <tr><th>{tu("Warehouse")}</th><th>{tu("Cargo mode")}</th><th>{tu("Location")}</th><th>{tu("Address")}</th><th>{tu("Status")}</th><th /></tr>
                                    </thead>
                                    <tbody>
                                        {warehouses.map(warehouse => (
                                            <tr key={warehouse.id}>
                                                <td><div className="primary-cell"><strong>{warehouse.name}</strong><span>{warehouse.code}</span></div></td>
                                                <td>
                                                    <select
                                                        aria-label={tu("Cargo mode for :name", { name: warehouse.name })}
                                                        className="warehouse-mode-select"
                                                        value={warehouse.shipping_method || 'both'}
                                                        onChange={event => router.patch(route('company.warehouses.update', warehouse.id), { shipping_method: event.target.value }, { preserveScroll: true })}
                                                    >
                                                        <option value="both">{tu("Air & Sea")}</option>
                                                        <option value="air">{tu("Air only")}</option>
                                                        <option value="sea">{tu("Sea only")}</option>
                                                    </select>
                                                </td>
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
                                            <tr><td colSpan={6} className="muted-cell">{tu("No warehouses yet. Add one so staff can receive cargo against it.")}</td></tr>
                                        )}
                                    </tbody>
                                </table>
                            </div>
                            <div className="mobile-card-list" style={{ padding: '12px 14px 0' }}>
                                {warehouses.map(warehouse => (
                                    <div className="mobile-card" key={`m-${warehouse.id}`}>
                                        <div className="mobile-card-top">
                                            <div>
                                                <strong>{warehouse.name}</strong>
                                                <div className="muted-cell">{warehouse.code}{warehouse.city ? ` · ${warehouse.city}` : ''}</div>
                                            </div>
                                            <span className={`method-pill method-${warehouse.shipping_method || 'both'}`}>
                                                {warehouse.is_active ? tu("Active") : tu("Inactive")}
                                            </span>
                                        </div>
                                        <div className="muted-cell" style={{ fontSize: 13.5 }}>{warehouse.address || tu("Not set")}</div>
                                        <div className="mobile-card-meta" style={{ justifyContent: 'space-between', marginTop: 4 }}>
                                            <select
                                                aria-label={tu("Cargo mode for :name", { name: warehouse.name })}
                                                className="warehouse-mode-select"
                                                value={warehouse.shipping_method || 'both'}
                                                onChange={event => router.patch(route('company.warehouses.update', warehouse.id), { shipping_method: event.target.value }, { preserveScroll: true })}
                                            >
                                                <option value="both">{tu("Air & Sea")}</option>
                                                <option value="air">{tu("Air only")}</option>
                                                <option value="sea">{tu("Sea only")}</option>
                                            </select>
                                            <button
                                                type="button"
                                                className="btn btn-secondary btn-tiny"
                                                onClick={() => (!warehouse.is_active || window.confirm(tu("Deactivate :warehouse_name? It will no longer be available for receiving until reactivated.", { warehouse_name: warehouse.name }))) && router.post(route('company.warehouses.toggle', warehouse.id))}
                                            >
                                                <Power size={15} /> {warehouse.is_active ? tu("Deactivate") : tu("Activate")}
                                            </button>
                                        </div>
                                    </div>
                                ))}
                                {!warehouses.length && (
                                    <div className="muted-cell" style={{ padding: '10px 0' }}>{tu("No warehouses yet. Add one so staff can receive cargo against it.")}</div>
                                )}
                            </div>

                            {addingWarehouse && (
                                <div className="settings-inline-form">
                                    <div className="form-grid">
                                        <Field label={tu("Warehouse name")} required error={warehouseForm.errors.name}>
                                            <input value={warehouseForm.data.name} onChange={event => warehouseForm.setData('name', event.target.value)} placeholder={tu("Guangzhou Warehouse")} />
                                        </Field>
                                        <Field label={tu("City")} error={warehouseForm.errors.city}>
                                            <input value={warehouseForm.data.city} onChange={event => warehouseForm.setData('city', event.target.value)} placeholder={tu("Guangzhou")} />
                                        </Field>
                                        <Field label={tu("Country code")} required error={warehouseForm.errors.country_code}>
                                            <input maxLength={2} value={warehouseForm.data.country_code} onChange={event => warehouseForm.setData('country_code', event.target.value.toUpperCase())} placeholder={tu("CN")} />
                                        </Field>
                                        <Field label={tu("Cargo mode")} error={warehouseForm.errors.shipping_method}>
                                            <select value={warehouseForm.data.shipping_method} onChange={event => warehouseForm.setData('shipping_method', event.target.value)}>
                                                <option value="both">{tu("Air & Sea")}</option>
                                                <option value="air">{tu("Air only")}</option>
                                                <option value="sea">{tu("Sea only")}</option>
                                            </select>
                                        </Field>
                                        <Field label={tu("Timezone")} error={warehouseForm.errors.timezone}>
                                            <select value={warehouseForm.data.timezone} onChange={event => warehouseForm.setData('timezone', event.target.value)}>
                                                <option value="Asia/Shanghai">{tu("Asia/Shanghai (China)")}</option>
                                                <option value="Africa/Accra">{tu("Africa/Accra (Ghana)")}</option>
                                            </select>
                                        </Field>
                                        <Field label={tu("Street address")} error={warehouseForm.errors.address} className="span-2">
                                            <textarea rows={2} value={warehouseForm.data.address} onChange={event => warehouseForm.setData('address', event.target.value)} />
                                        </Field>
                                    </div>
                                    <div className="form-actions">
                                        <button type="button" className="btn btn-primary" onClick={addWarehouse} disabled={warehouseForm.processing}>
                                            <Plus size={17} />{tu("Add warehouse")}
                                        </button>
                                    </div>
                                </div>
                            )}
                        </section>
                    </div>
                )}

                {tab === 'billing' && (
                    <div role="tabpanel" id="company-panel-billing" aria-labelledby="company-tab-billing" className="settings-columns">
                        <Card
                            title={tu("Pricing")}
                            description={tu("Bills are quoted in cedis per CBM, or in dollars converted at your own rate.")}
                            icon={<WalletCards size={19} />}
                        >
                            <div className="form-grid" style={{ padding: '18px 20px 0' }}>
                                <Field label={tu("Price in")} error={settings.errors.billing_style} tip={tu("Dollar pricing needs your dollar rate. Every bill is charged to the importer in cedis.")}>
                                    <select value={settings.data.billing_style} onChange={set('billing_style')}>
                                        <option value="cedis">{tu("Cedis per CBM")}</option>
                                        <option value="usd">{tu("Dollars per CBM, converted")}</option>
                                    </select>
                                </Field>
                                {settings.data.billing_style === 'usd' && (
                                    <Field label={tu("Rate per CBM (USD)")} error={settings.errors.usd_rate_per_cbm} hint={tu("The figure you quote an importer, e.g. 180.")}>
                                        <input type="number" step="0.01" min="0" value={settings.data.usd_rate_per_cbm} onChange={set('usd_rate_per_cbm')} />
                                    </Field>
                                )}
                                <Field
                                    label={tu("Your dollar rate (GHS per USD 1.00)")}
                                    error={settings.errors.ghs_per_usd}
                                    tip={tu("Turns any dollar figure into cedis. Each bill keeps the rate it was priced with, so changing this never moves an old bill.")}
                                    hint={settings.data.billing_style === 'usd' ? tu("Required when you price in dollars, e.g. 12.5.") : tu("Optional, e.g. 12.5. Needed when any bill is worked out in dollars.")}
                                >
                                    <input type="number" step="0.0001" min="0" value={settings.data.ghs_per_usd} onChange={set('ghs_per_usd')} />
                                </Field>
                            </div>
                        </Card>

                        <Card
                            style={{ alignSelf: 'start' }}
                            title={tu("Measurements")}
                            description={tu("Weight and size are what a bill is worked out from.")}
                            icon={<Info size={19} />}
                        >
                            <div className="form-grid" style={{ padding: '18px 20px 0' }}>
                                <Field label={tu("Where cartons are measured")} className="span-2" error={settings.errors.cargo_detail_stage} who="team" tip={tu("This sets which screens ask for weight and size.")}>
                                    <select value={settings.data.cargo_detail_stage} onChange={set('cargo_detail_stage')}>
                                        <option value="china">{tu("In China, at the receiving desk")}</option>
                                        <option value="ghana">{tu("In Ghana, when the cargo arrives")}</option>
                                        <option value="both">{tu("Both: China starts it, Ghana completes it")}</option>
                                    </select>
                                </Field>
                            </div>
                            <p className="form-note" style={{ padding: '10px 20px 18px' }}>
                                {settings.data.cargo_detail_stage === 'china'
                                    ? tu("The receiving desk in China asks for weight and size.")
                                    : settings.data.cargo_detail_stage === 'ghana'
                                        ? tu("China logs each carton only. Ghana weighs and measures it on arrival, and bills follow.")
                                        : tu("China records what it can, and Ghana fills in whatever is still missing.")}
                            </p>
                        </Card>

                        <Card
                            title={tu("Charges on importer bills")}
                            description={tu("Off by default. Turning one on adds a line to every new bill.")}
                            icon={<ShieldCheck size={19} />}
                        >
                            <div style={{ padding: '4px 20px 12px' }}>
                                <Switch
                                    checked={settings.data.importer_bill_show_sms}
                                    onChange={value => settings.setData('importer_bill_show_sms', value)}
                                    label={tu("SMS cost")}
                                    description={tu("Show what importers' messages cost, in cedis.")}
                                    who="importers"
                                    tip={tu("Each bill adds what your importers' own messages cost. Leave it off and you absorb that cost in your rates instead.")}
                                />
                                <Switch
                                    checked={settings.data.importer_bill_show_platform_fee}
                                    onChange={value => settings.setData('importer_bill_show_platform_fee', value)}
                                    label={tu("Platform fee")}
                                    description={tu("Pass the per-shipment platform fee on to importers.")}
                                    who="importers"
                                    tip={tu("The platform fee is your own cost by default. Turn this on to add it to importers' bills too.")}
                                />
                            </div>
                        </Card>
                    </div>
                )}

                {tab === 'payments' && (
                    <div role="tabpanel" id="company-panel-payments" aria-labelledby="company-tab-payments" className="settings-columns">
                        <Card
                            title={tu("Mobile Money")}
                            description={tu("Printed on importer bills under “How to pay”, until online payment is on.")}
                            icon={<WalletCards size={19} />}
                        >
                            <div className="form-grid" style={{ padding: '18px 20px 0' }}>
                                <Field label={tu("Mobile Money number")} error={settings.errors.momo_number} who="importers" tip={tu("Required once you add an account name.")}>
                                    <input value={settings.data.momo_number} onChange={set('momo_number')} placeholder="e.g. 024 000 0000" inputMode="tel" />
                                </Field>
                                <Field label={tu("Account name")} error={settings.errors.momo_account_name} who="importers">
                                    <input value={settings.data.momo_account_name} onChange={set('momo_account_name')} placeholder={tu("Name on the MoMo account")} />
                                </Field>
                            </div>
                        </Card>

                        <section className="panel settings-card paystack-setup-card" onKeyDown={blockEnterSubmit}>
                            <div className="panel-head border-head">
                                <div><h2>{tu("Online payment")}</h2><p>{tu("Connect a Ghana settlement account so importers pay you directly.")}</p></div>
                                <ShieldCheck size={19} />
                            </div>
                            <div className="paystack-explainer">
                                <ShieldCheck size={20} /><span><strong>{tu("No Spanhaul platform fee at launch")}</strong><small>{tu("The payment provider runs checkout and settles your share to your verified account. The full account number is never stored by Spanhaul.")}</small></span>
                            </div>
                            {company.paystack_connection_status === 'connected' && <div className="paystack-connected"><CheckCircle2 size={20} /><span><strong>{company.paystack_account_name}</strong><small>{company.paystack_bank_name}{' '}{tu("· account ending")}{' '}{company.paystack_account_last4} · {company.paystack_mode || 'unknown'} mode{company.paystack_mode !== paystack.mode && paystack.enabled ? tu("· reconnect for the active mode") : ''}</small></span></div>}
                            {!paystack.enabled ? (
                                <div className="paystack-coming-soon"><strong>{tu("Online payment onboarding is coming soon")}</strong><p>{tu("You can already confirm bills, share balances between China and Ghana, and send in-app payment reminders.")}</p></div>
                            ) : (
                                <div className="form-body">
                                    {paystack.error && <p className="form-error" role="alert">{paystack.error}</p>}
                                    <div className="form-grid">
                                        <Field label={tu("Business name")} required error={paystackForm.errors.business_name}><input value={paystackForm.data.business_name} onChange={event => paystackForm.setData('business_name', event.target.value)} /></Field>
                                        <Field label={tu("Settlement bank")} required error={paystackForm.errors.bank_code}><select value={paystackForm.data.bank_code} onChange={event => paystackForm.setData('bank_code', event.target.value)}><option value="">{tu("Choose bank")}</option>{paystack.banks.map(bank => <option key={bank.code} value={bank.code}>{bank.name}</option>)}</select></Field>
                                        <Field label={tu("Account number")} required error={paystackForm.errors.account_number} className="span-2"><input inputMode="numeric" autoComplete="off" value={paystackForm.data.account_number} onChange={event => paystackForm.setData('account_number', event.target.value.replace(/\D/g, ''))} placeholder={tu("Checked before saving")} /></Field>
                                        <label className="checkbox-line span-2"><input type="checkbox" checked={paystackForm.data.confirm_account} onChange={event => paystackForm.setData('confirm_account', event.target.checked)} /><span><strong>{tu("I have checked the bank and account number")}</strong><small>{tu("Future importer payments will settle to this account.")}</small></span></label>
                                    </div>
                                    {paystackForm.errors.confirm_account && <p className="form-error">{paystackForm.errors.confirm_account}</p>}
                                    <div className="form-actions"><button className="btn btn-primary" type="button" onClick={connectPaystack} disabled={paystackForm.processing}><ShieldCheck size={17} />{tu("Verify and connect settlement")}</button></div>
                                </div>
                            )}
                        </section>
                    </div>
                )}

                {/* One Save Changes bar for every settings tab. Warehouses and online payment save on their own buttons. */}
                <div
                    className="company-save-bar"
                    style={{
                        zIndex: 20,
                        marginTop: 16,
                        display: 'flex',
                        alignItems: 'center',
                        justifyContent: 'space-between',
                        gap: 12,
                        flexWrap: 'wrap',
                        padding: '12px 18px',
                        background: '#fff',
                        border: '1px solid var(--line-strong, #E3E6EA)',
                        borderRadius: 12,
                        boxShadow: '0 -6px 18px rgba(22,50,79,.08)',
                    }}
                >
                    <div role="status" aria-live="polite" style={{ fontSize: 13, color: errorCount ? '#B42318' : '#4B5259', display: 'flex', alignItems: 'center', gap: 8 }}>
                        {errorCount
                            ? <><AlertTriangle size={16} /><span>{firstError || tu("Some details need attention.")}</span></>
                            : hasChanges
                                ? <strong>{tu("You have unsaved changes")}</strong>
                                : <span>{tu("All changes saved")}</span>}
                    </div>
                    <div style={{ display: 'flex', gap: 8 }}>
                        <button type="button" className="btn btn-secondary" onClick={discardChanges} disabled={!hasChanges || settings.processing}>
                            <Undo2 size={16} /> {tu("Discard")}
                        </button>
                        <button type="submit" className="btn btn-primary" disabled={!hasChanges || settings.processing || logoProcessing}>
                            <CheckCircle2 size={17} /> {logoProcessing ? tu("Preparing logo…") : (settings.processing ? tu("Saving…") : tu("Save changes"))}
                        </button>
                    </div>
                </div>
            </form>
        </OperationsLayout>
    );
}
