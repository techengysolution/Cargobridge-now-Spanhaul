import OperationsLayout from '@/Layouts/OperationsLayout';
import { Head, router, useForm } from '@inertiajs/react';
import { Building2, CheckCircle2, MapPin, Phone, Plus, Power } from 'lucide-react';
import { PageHeading } from '@/Components/ProductUI';
import FormField from '@/Components/FormField';
import { useState } from 'react';

export default function Company({ company, warehouses = [] }) {
    const [addingWarehouse, setAddingWarehouse] = useState(false);

    const form = useForm({
        contact_name: company.contact_name || '',
        contact_email: company.contact_email || '',
        contact_phone: company.contact_phone || '',
        support_email: company.support_email || '',
        support_phone: company.support_phone || '',
        china_warehouse_address: company.china_warehouse_address || '',
        ghana_office_address: company.ghana_office_address || '',
    });

    const warehouseForm = useForm({ name: '', city: '', country_code: 'CN', address: '', timezone: 'Asia/Shanghai' });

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
                        <div><h2>Address importers are shown</h2><p>This is copied straight into every importer's portal, with a copy button.</p></div>
                        <MapPin size={19} />
                    </div>

                    <div className="form-grid">
                        <FormField label="China warehouse address" error={form.errors.china_warehouse_address} className="span-2">
                            <textarea
                                rows={4}
                                value={form.data.china_warehouse_address}
                                onChange={event => form.setData('china_warehouse_address', event.target.value)}
                                placeholder={'Recipient name and phone\nStreet, district\nCity, province, China\nPostal code'}
                            />
                        </FormField>
                        <FormField label="Ghana office address" error={form.errors.ghana_office_address} className="span-2">
                            <textarea
                                rows={3}
                                value={form.data.ghana_office_address}
                                onChange={event => form.setData('ghana_office_address', event.target.value)}
                                placeholder="Where importers collect their goods in Ghana"
                            />
                        </FormField>
                    </div>

                    {!company.china_warehouse_address && (
                        <div className="settings-warning">
                            <strong>No China address yet</strong>
                            <p>Importers currently see “no address published” and will keep calling you for it.</p>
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
                </form>
            </div>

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
                                            onClick={() => router.post(route('company.warehouses.toggle', warehouse.id))}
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
