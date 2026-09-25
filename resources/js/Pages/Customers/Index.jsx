import OperationsLayout from '@/Layouts/OperationsLayout';
import { Head, router, useForm } from '@inertiajs/react';
import { Check, Eye, KeyRound, Mail, MessageCircle, Pencil, Plus, Power, Search, Smartphone, X } from 'lucide-react';
import { Avatar, PageHeading, PrimaryButton, SecondaryButton } from '@/Components/ProductUI';
import FormField from '@/Components/FormField';
import { useState } from 'react';
import { tu } from '@/Hooks/useI18n';

const blank = { name: '', location: '', phone: '', whatsapp_number: '', email: '', preferred_channels: ['sms'], communication_consent: true };

export default function Index({ customers, filters }) {
    const [createOpen, setCreateOpen] = useState(false);
    const [editing, setEditing] = useState(null);
    const [pinFor, setPinFor] = useState(null);
    const [pinValue, setPinValue] = useState('');
    const [search, setSearch] = useState(filters.search || '');

    const form = useForm(blank);
    const editForm = useForm(blank);

    const openEdit = customer => {
        setEditing(customer);
        editForm.setData({
            name: customer.name || '',
            location: customer.location || '',
            phone: customer.phone || '',
            whatsapp_number: customer.whatsapp_number || '',
            email: customer.email || '',
            preferred_channels: customer.preferred_channels?.length ? customer.preferred_channels : ['sms'],
            communication_consent: Boolean(customer.communication_consent),
        });
    };

    const submitCreate = event => {
        event.preventDefault();
        form.post(route('customers.store'), { onSuccess: () => { setCreateOpen(false); form.reset(); } });
    };

    const submitEdit = event => {
        event.preventDefault();
        editForm.put(route('customers.update', editing.id), { onSuccess: () => setEditing(null) });
    };

    const toggleChannel = (setData, current, channel, checked) => setData(
        'preferred_channels',
        checked ? [...new Set([...current, channel])] : current.filter(value => value !== channel)
    );

    const CustomerFields = ({ data, setData, errors }) => (
        <>
            <div className="form-grid">
                <FormField label={tu("Full name")} required error={errors.name}>
                    <input required value={data.name} onChange={event => setData('name', event.target.value)} />
                </FormField>
                <FormField label={tu("City / location")} required error={errors.location} hint={tu("Included in new warehouse shipping marks.")}>
                    <input required value={data.location} onChange={event => setData('location', event.target.value)} placeholder={tu("e.g. Accra")} />
                </FormField>
                <FormField label={tu("Phone")} required error={errors.phone}>
                    <input required value={data.phone} onChange={event => setData('phone', event.target.value)} placeholder="+233..." />
                </FormField>
                <FormField label={tu("WhatsApp number")}>
                    <input value={data.whatsapp_number} onChange={event => setData('whatsapp_number', event.target.value)} placeholder="+233..." />
                </FormField>
                <FormField label={tu("Email")} error={errors.email}>
                    <input type="email" value={data.email} onChange={event => setData('email', event.target.value)} />
                </FormField>
            </div>

            <div className="channel-checkboxes">
                <label>
                    <input
                        type="checkbox"
                        checked={data.preferred_channels.includes('sms')}
                        onChange={event => toggleChannel(setData, data.preferred_channels, 'sms', event.target.checked)}
                    />
                    <Smartphone size={16} />SMS
                </label>
                <label>
                    <input
                        type="checkbox"
                        checked={data.preferred_channels.includes('whatsapp')}
                        onChange={event => toggleChannel(setData, data.preferred_channels, 'whatsapp', event.target.checked)}
                    />
                    <MessageCircle size={16} />WhatsApp
                </label>
                <label>
                    <input
                        type="checkbox"
                        checked={data.preferred_channels.includes('email')}
                        onChange={event => toggleChannel(setData, data.preferred_channels, 'email', event.target.checked)}
                    />
                    <Mail size={16} />Email
                </label>
            </div>

            <label className="consent-check">
                <input
                    type="checkbox"
                    checked={Boolean(data.communication_consent)}
                    onChange={event => setData('communication_consent', event.target.checked)}
                />
                <span>
                    <strong>{tu("Customer communication consent recorded")}</strong>
                    <small>{tu("The customer agrees to receive shipment updates on the selected channels.")}</small>
                </span>
            </label>
        </>
    );

    return (
        <OperationsLayout>
            <Head title={tu("Customers")} />
            <PageHeading
                eyebrow="Your importers"
                title={tu("Customers")}
                description={tu("Manage contact details, how each importer is contacted, and their access.")}
                actions={<PrimaryButton icon={Plus} onClick={() => setCreateOpen(true)}>{tu("Add customer")}</PrimaryButton>}
            />

            <div className="customer-stats">
                <div><strong>{customers.total}</strong><span>{tu("Total customers")}</span></div>
                <div><strong>{customers.data.filter(customer => customer.is_active).length}</strong><span>{tu("Active on this page")}</span></div>
                <div><strong>{customers.data.filter(customer => customer.preferred_channels?.includes('sms')).length}</strong><span>{tu("SMS enabled")}</span></div>
                <div><strong>{customers.data.filter(customer => customer.preferred_channels?.includes('whatsapp')).length}</strong><span>{tu("WhatsApp enabled")}</span></div>
                <div><strong>{customers.data.reduce((total, customer) => total + customer.packages_count, 0)}</strong><span>{tu("Recorded packages")}</span></div>
            </div>

            <div className="panel list-panel">
                <div className="list-tabs simple-tools">
                    <div><h2>{tu("Customer directory")}</h2><p>{tu("Contact and notification preferences")}</p></div>
                    <div className="list-tools">
                        <form className="table-search" role="search" onSubmit={event => { event.preventDefault(); router.get(route('customers.index'), { search }); }}>
                            <Search size={17} />
                            <input aria-label={tu("Search customers")} value={search} onChange={event => setSearch(event.target.value)} placeholder={tu("Search customers")} />
                        </form>
                    </div>
                </div>

                <div className="table-wrap">
                    <table className="data-table customer-table">
                        <thead>
                            <tr><th>{tu("Customer")}</th><th>{tu("Contact")}</th><th>{tu("Preferred channel")}</th><th>{tu("Packages")}</th><th>{tu("Status")}</th><th /></tr>
                        </thead>
                        <tbody>
                            {customers.data.map((customer, index) => (
                                <tr key={customer.id} className={customer.is_active ? '' : 'row-muted'}>
                                    <td>
                                        <div className="person-cell">
                                            <Avatar name={customer.name} tone={index % 2 ? 'blue' : 'violet'} />
                                            <span><strong>{customer.name}</strong><small>{customer.shipping_mark || customer.customer_code}{customer.shipping_mark ? ` · ${customer.customer_code}` : ''}</small></span>
                                        </div>
                                    </td>
                                    <td><div className="primary-cell"><strong>{customer.phone}</strong><span>{customer.location || tu("Location not recorded")} · {customer.email || tu("No email")}</span></div></td>
                                    <td>
                                        <span className="channel-cell">
                                            {customer.preferred_channels?.includes('sms') && <Smartphone size={15} />}
                                            {customer.preferred_channels?.includes('whatsapp') && <MessageCircle size={15} />}
                                            {customer.preferred_channels?.includes('email') && <Mail size={15} />}
                                            {customer.preferred_channels?.join(' + ')}
                                        </span>
                                    </td>
                                    <td>{customer.packages_count}</td>
                                    <td><span className="active-customer"><i />{customer.is_active ? 'Active' : 'Inactive'}</span></td>
                                    <td>
                                        <div className="row-actions">
                                            <button type="button" className="btn btn-secondary btn-tiny" onClick={() => router.post(route('customers.preview', customer.id))} title={tu("Preview importer portal for training")}>
                                                <Eye size={14} /> Preview
                                            </button>
                                            <button type="button" className="btn btn-secondary btn-tiny" onClick={() => { setPinFor(customer); setPinValue(''); }}>
                                                <KeyRound size={14} />{' '}{tu("Set PIN")}{' '}</button>
                                            <button type="button" className="btn btn-secondary btn-tiny" onClick={() => openEdit(customer)}>
                                                <Pencil size={14} /> Edit
                                            </button>
                                            <button
                                                type="button"
                                                className={`btn btn-secondary btn-tiny ${customer.is_active ? 'danger-ghost' : ''}`}
                                                onClick={() => (!customer.is_active || window.confirm(tu("Deactivate :customer_name? They will be unable to open their customer portal until reactivated.", { customer_name: customer.name }))) && router.post(route('customers.toggle', customer.id))}
                                            >
                                                <Power size={14} /> {customer.is_active ? 'Deactivate' : 'Reactivate'}
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>

                <div className="mobile-card-list" style={{ gap: 6, marginTop: 12 }}>
                    {customers.data.map((customer, index) => (
                        <div key={customer.id} className="mobile-card" style={{ padding: '8px 10px', gap: 4, borderRadius: 10 }} onClick={() => router.post(route('customers.preview', customer.id))}>
                            <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 6 }}>
                                <div style={{ display: 'flex', gap: 6, alignItems: 'center', flex: 1, minWidth: 0 }}>
                                    <Avatar name={customer.name} tone={index % 2 ? 'blue' : 'violet'} />
                                    <div style={{ minWidth: 0, flex: 1 }}>
                                        <strong style={{ display: 'block', fontSize: 15, color: '#16212A', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{customer.name}</strong>
                                        <small style={{ fontSize: 12, color: '#8B9299', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{customer.shipping_mark || customer.customer_code} · {customer.phone}</small>
                                    </div>
                                </div>
                                <span className="active-customer" style={{ fontSize: 12 }}><i />{customer.is_active ? 'Active' : 'Inactive'}</span>
                            </div>
                            <div style={{ display: 'flex', gap: 4, alignItems: 'center', fontSize: 13, color: '#6F767D' }}>
                                <span style={{ whiteSpace: 'nowrap' }}>{customer.location || tu("No location")}</span>
                                <span>·</span>
                                <span>{customer.packages_count} pkgs</span>
                                <span>·</span>
                                <span style={{ display: 'flex', gap: 2, alignItems: 'center' }}>
                                    {customer.preferred_channels?.includes('sms') && <Smartphone size={11} />}
                                    {customer.preferred_channels?.includes('whatsapp') && <MessageCircle size={11} />}
                                    {customer.preferred_channels?.includes('email') && <Mail size={11} />}
                                </span>
                                <span style={{ marginLeft: 'auto', background: '#eff6ff', color: '#16324F', padding: '2px 6px', borderRadius: 999, fontSize: 12, display: 'flex', alignItems: 'center', gap: 3 }}><Eye size={10} /> Preview</span>
                            </div>
                        </div>
                    ))}
                </div>
            </div>

            {createOpen && (
                <div className="modal-layer">
                    <div className="modal-scrim" onClick={() => setCreateOpen(false)} />
                    <form className="modal" onSubmit={submitCreate}>
                        <div className="modal-head">
                            <div>
                                <span className="eyebrow">{tu("Customer record")}</span>
                                <h2>{tu("Add customer")}</h2>
                                <p>{tu("Communication consent is required for automatic updates.")}</p>
                            </div>
                            <button type="button" className="icon-btn" aria-label={tu("Close dialog")} onClick={() => setCreateOpen(false)}><X size={20} /></button>
                        </div>
                        <div className="modal-body">
                            <CustomerFields data={form.data} setData={form.setData} errors={form.errors} />
                        </div>
                        <div className="modal-footer">
                            <SecondaryButton onClick={() => setCreateOpen(false)}>{tu("Cancel")}</SecondaryButton>
                            <PrimaryButton type="submit" icon={Check}>{tu("Create customer")}</PrimaryButton>
                        </div>
                    </form>
                </div>
            )}

            {editing && (
                <div className="modal-layer">
                    <div className="modal-scrim" onClick={() => setEditing(null)} />
                    <form className="modal" onSubmit={submitEdit}>
                        <div className="modal-head">
                            <div>
                                <span className="eyebrow">{editing.customer_code}</span>
                                <h2>Edit {editing.name}</h2>
                                <p>{tu("Turning consent off stops all automatic updates to this importer immediately.")}</p>
                            </div>
                            <button type="button" className="icon-btn" aria-label={tu("Close dialog")} onClick={() => setEditing(null)}><X size={20} /></button>
                        </div>
                        <div className="modal-body">
                            <CustomerFields data={editForm.data} setData={editForm.setData} errors={editForm.errors} />
                        </div>
                        <div className="modal-footer">
                            <SecondaryButton onClick={() => setEditing(null)}>{tu("Cancel")}</SecondaryButton>
                            <PrimaryButton type="submit" icon={Check}>{tu("Save changes")}</PrimaryButton>
                        </div>
                    </form>
                </div>
            )}

            {pinFor && (
                <div className="modal-layer">
                    <div className="modal-scrim" onClick={() => setPinFor(null)} />
                    <form className="modal" onSubmit={event => {
                        event.preventDefault();
                        router.post(route('customers.pin.reset', pinFor.id), { pin: pinValue }, { onSuccess: () => setPinFor(null) });
                    }}>
                        <div className="modal-head">
                            <div>
                                <span className="eyebrow">{pinFor.name}</span>
                                <h2>{tu("Set a new PIN")}</h2>
                                <p>{tu("Give it to")}{' '}{pinFor.name}{' '}{tu("securely. It signs them in with their phone number.")}</p>
                            </div>
                            <button type="button" className="icon-btn" aria-label={tu("Close dialog")} onClick={() => setPinFor(null)}><X size={20} /></button>
                        </div>
                        <div className="modal-body">
                            <FormField label={tu("New PIN (4-8 digits)")} required>
                                <input value={pinValue} onChange={event => setPinValue(event.target.value.replace(/\D/g, '').slice(0, 8))} inputMode="numeric" autoFocus />
                            </FormField>
                        </div>
                        <div className="modal-footer">
                            <SecondaryButton onClick={() => setPinFor(null)}>{tu("Cancel")}</SecondaryButton>
                            <PrimaryButton type="submit" disabled={pinValue.length < 4}>{tu("Save PIN")}</PrimaryButton>
                        </div>
                    </form>
                </div>
            )}
        </OperationsLayout>
    );
}
