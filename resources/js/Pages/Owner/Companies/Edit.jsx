import OwnerLayout from '@/Layouts/OwnerLayout';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, Save } from 'lucide-react';
import CompanyLogo from '@/Components/CompanyLogo';
import FormField from '@/Components/FormField';
import { PageHeading, PrimaryButton, SecondaryButton, StatusBadge } from '@/Components/ProductUI';

const PLANS = ['pilot', 'starter', 'growth', 'enterprise'];

/**
 * Company edit screen.
 *
 * Before this existed a company could be created but never corrected — a typo
 * in a contact email was permanent. Name, contacts, support details, addresses,
 * plan and staff allowance are all editable here.
 */
export default function Edit({ company }) {
    const form = useForm({
        name: company.name || '',
        contact_name: company.contact_name || '',
        contact_email: company.contact_email || '',
        contact_phone: company.contact_phone || '',
        support_email: company.support_email || '',
        support_phone: company.support_phone || '',
        ghana_office_address: company.ghana_office_address || '',
        china_warehouse_address: company.china_warehouse_address || '',
        plan: company.plan || 'pilot',
        staff_limit: company.staff_limit ?? 10,
    });

    const submit = (event) => {
        event.preventDefault();
        form.put(route('owner.companies.update', company.id));
    };

    return (
        <OwnerLayout>
            <Head title={`Edit ${company.name}`} />
            <PageHeading
                eyebrow={tu("Shipping company")}
                title={`Edit ${company.name}`}
                description={tu("Correct contact details, change the plan or adjust the staff allowance.")}
                actions={
                    <>
                        <Link className="btn btn-secondary" href={route('owner.companies.show', company.id)}>
                            <ArrowLeft size={17} />Back to company
                        </Link>
                        <PrimaryButton icon={Save} onClick={submit} disabled={form.processing}>
                            Save changes
                        </PrimaryButton>
                    </>
                }
            />

            <form className="owner-detail-grid" onSubmit={submit}>
                <section className="panel">
                    <div className="panel-head border-head">
                        <div>
                            <h2>{tu("Company identity")}</h2>
                            <p>{tu("The name importers see, and how you find it here.")}</p>
                        </div>
                        <StatusBadge status={company.status} />
                    </div>
                    <div className="form-body">
                        <div className="company-identity-preview">
                            <CompanyLogo company={company} size={54} />
                            <div>
                                <strong>{company.name}</strong>
                                <small>{company.slug}</small>
                                <small>{tu("Logo and brand colour are set by the company in its own settings.")}</small>
                            </div>
                        </div>
                        <div className="form-grid">
                            <FormField label={tu("Company name")} required error={form.errors.name} className="span-2">
                                <input value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} />
                            </FormField>
                            <FormField label={tu("Plan")}>
                                <select value={form.data.plan} onChange={(event) => form.setData('plan', event.target.value)}>
                                    {PLANS.map((plan) => <option key={plan} value={plan}>{plan[0].toUpperCase()}{plan.slice(1)}</option>)}
                                </select>
                            </FormField>
                            <FormField label={tu("Staff limit")} error={form.errors.staff_limit}>
                                <input type="number" min="1" max="500" value={form.data.staff_limit} onChange={(event) => form.setData('staff_limit', event.target.value)} />
                            </FormField>
                        </div>
                    </div>
                </section>

                <section className="panel">
                    <div className="panel-head border-head">
                        <div>
                            <h2>{tu("Primary contact")}</h2>
                            <p>{tu("Who you call about the account.")}</p>
                        </div>
                    </div>
                    <div className="form-body">
                        <div className="form-grid">
                            <FormField label={tu("Contact name")} required error={form.errors.contact_name}>
                                <input value={form.data.contact_name} onChange={(event) => form.setData('contact_name', event.target.value)} />
                            </FormField>
                            <FormField label={tu("Contact phone")} required error={form.errors.contact_phone}>
                                <input value={form.data.contact_phone} onChange={(event) => form.setData('contact_phone', event.target.value)} />
                            </FormField>
                            <FormField label={tu("Contact email")} required error={form.errors.contact_email} className="span-2">
                                <input type="email" value={form.data.contact_email} onChange={(event) => form.setData('contact_email', event.target.value)} />
                            </FormField>
                        </div>
                    </div>
                </section>

                <section className="panel">
                    <div className="panel-head border-head">
                        <div>
                            <h2>{tu("Support details shown to importers")}</h2>
                            <p>{tu("Left blank, the primary contact details are used instead.")}</p>
                        </div>
                    </div>
                    <div className="form-body">
                        <div className="form-grid">
                            <FormField label={tu("Support email")} error={form.errors.support_email}>
                                <input type="email" value={form.data.support_email} onChange={(event) => form.setData('support_email', event.target.value)} />
                            </FormField>
                            <FormField label={tu("Support phone")} error={form.errors.support_phone}>
                                <input value={form.data.support_phone} onChange={(event) => form.setData('support_phone', event.target.value)} />
                            </FormField>
                        </div>
                    </div>
                </section>

                <section className="panel">
                    <div className="panel-head border-head">
                        <div>
                            <h2>{tu("Addresses")}</h2>
                            <p>{tu("Importers are shown the China address so their supplier can label cartons correctly.")}</p>
                        </div>
                    </div>
                    <div className="form-body">
                        <div className="form-grid">
                            <FormField label={tu("Ghana office address")} className="span-2" error={form.errors.ghana_office_address}>
                                <textarea rows="3" value={form.data.ghana_office_address} onChange={(event) => form.setData('ghana_office_address', event.target.value)} />
                            </FormField>
                            <FormField label={tu("China warehouse address")} className="span-2" error={form.errors.china_warehouse_address}>
                                <textarea rows="3" value={form.data.china_warehouse_address} onChange={(event) => form.setData('china_warehouse_address', event.target.value)} />
                            </FormField>
                        </div>
                    </div>
                </section>

                <div className="form-footer-bar">
                    <SecondaryButton onClick={() => router.visit(route('owner.companies.show', company.id))}>{tu("Cancel")}</SecondaryButton>
                    <PrimaryButton type="submit" icon={Save} disabled={form.processing}>{tu("Save changes")}</PrimaryButton>
                </div>
            </form>
        </OwnerLayout>
    );
}

import { tu } from '@/Hooks/useI18n';
