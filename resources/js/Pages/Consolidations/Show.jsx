import OperationsLayout from '@/Layouts/OperationsLayout';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft, Boxes, Check, RefreshCcw, Trash2, X } from 'lucide-react';
import FormField from '@/Components/FormField';
import { PageHeading, PrimaryButton, SecondaryButton, StatusBadge } from '@/Components/ProductUI';

const money = (amount, currency) =>
    amount === null || amount === undefined || amount === ''
        ? '—'
        : `${currency} ${Number(amount).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;

/**
 * One consolidation: its member packages, the volume math, and the single
 * charge. The importer pays once for the group.
 */
export default function Show({ consolidation, packages, computedCbm, computedCharge }) {
    const role = usePage().props.auth.user?.role;
    const canManage = role === 'company_admin' || role === 'china_warehouse';
    const form = useForm({
        rate_per_cbm: consolidation.rate_per_cbm ?? '',
        charge_amount: consolidation.charge_amount ?? '',
        total_cbm: consolidation.total_cbm ?? '',
        currency: consolidation.currency || 'GHS',
        notes: consolidation.notes || '',
    });

    // Live preview of the price while the operator types a rate.
    const previewCharge = form.data.charge_amount !== ''
        ? Number(form.data.charge_amount)
        : (form.data.rate_per_cbm !== '' ? Number(form.data.total_cbm || 0) * Number(form.data.rate_per_cbm) : null);

    const save = (event) => {
        event.preventDefault();
        form.put(route('consolidations.update', consolidation.id));
    };

    return (
        <OperationsLayout>
            <Head title={consolidation.reference} />
            <PageHeading
                eyebrow="Consolidation"
                title={consolidation.reference}
                description={`${consolidation.customer?.name || 'Importer'} · ${packages.length} packages charged as one`}
                actions={
                    <>
                        <Link className="btn btn-secondary" href={route('consolidations.index')}><ArrowLeft size={17} />Consolidations</Link>
                        {canManage && consolidation.status === 'draft' && (
                            <PrimaryButton icon={Check} onClick={() => router.post(route('consolidations.confirm', consolidation.id))}>
                                Confirm for billing
                            </PrimaryButton>
                        )}
                        {canManage && <button
                            type="button"
                            className="btn btn-danger-soft"
                            onClick={() => window.confirm(`Ungroup ${consolidation.reference}? The packages will remain, but this consolidated charge will be deleted.`) && router.post(route('consolidations.destroy', consolidation.id))}
                        >
                            <Trash2 size={17} />Ungroup
                        </button>}
                    </>
                }
            />

            <div className="owner-company-summary">
                <div className="panel company-profile-card">
                    <span className="company-logo company-logo-initials" style={{ width: 54, height: 54 }}><Boxes size={26} /></span>
                    <div>
                        <StatusBadge status={consolidation.status === 'confirmed' ? 'verified' : 'package_expected'} />
                        <h2>{consolidation.reference}</h2>
                        <p>{consolidation.customer?.name} · {consolidation.customer?.customer_code} · {consolidation.customer?.phone}</p>
                    </div>
                    <dl>
                        <div><dt>Packages</dt><dd>{packages.length}</dd></div>
                        <div><dt>Volume</dt><dd>{Number(consolidation.total_cbm).toFixed(3)} m³</dd></div>
                        <div><dt>Charge</dt><dd>{money(consolidation.charge_amount ?? computedCharge, consolidation.currency)}</dd></div>
                        <div><dt>Created by</dt><dd>{consolidation.creator?.name || '—'}</dd></div>
                    </dl>
                </div>
                <div className="owner-count-cards">
                    <div className="panel"><Boxes size={19} /><strong>{Number(computedCbm).toFixed(3)}</strong><span>CBM from carton dimensions</span></div>
                    <div className="panel"><Boxes size={19} /><strong>{consolidation.cbm_overridden ? 'Manual' : 'Auto'}</strong><span>volume source</span></div>
                    <div className="panel"><Boxes size={19} /><strong>{money(computedCharge, consolidation.currency)}</strong><span>charge at current rate</span></div>
                </div>
            </div>

            <div className="owner-detail-grid">
                <section className="panel">
                    <div className="panel-head border-head">
                        <div>
                            <h2>Member packages</h2>
                            <p>Each tracking number still exists — they simply bill together.</p>
                        </div>
                    </div>
                    <div className="table-wrap">
                        <table className="data-table report-table">
                            <thead>
                                <tr>
                                    <th>Tracking no.</th>
                                    <th>Mark</th>
                                    <th>Cartons</th>
                                    <th>Dimensions (cm)</th>
                                    <th className="num">CBM</th>
                                    <th>Status</th>
                                    {canManage && <th />}
                                </tr>
                            </thead>
                            <tbody>
                                {packages.map((pkg) => (
                                    <tr key={pkg.id}>
                                        <td>
                                            <div className="primary-cell">
                                                <strong>{pkg.courier_tracking_number}</strong>
                                                <span>{pkg.internal_package_id}</span>
                                            </div>
                                        </td>
                                        <td>{pkg.shipping_mark || '—'}</td>
                                        <td>{pkg.received_quantity || pkg.expected_quantity || '—'}</td>
                                        <td>
                                            {pkg.length_cm
                                                ? `${pkg.length_cm} × ${pkg.width_cm} × ${pkg.height_cm}`
                                                : 'not measured'}
                                        </td>
                                        <td className="num">{Number(pkg.cbm || 0).toFixed(3)}</td>
                                        <td><StatusBadge status={pkg.current_status} /></td>
                                        {canManage && <td>
                                            <button
                                                type="button"
                                                className="preview-account"
                                                title="Remove from this group"
                                                onClick={() => window.confirm(`Remove ${pkg.courier_tracking_number} from this consolidation?`) && router.post(route('consolidations.packages.remove', [consolidation.id, pkg.id]))}
                                            >
                                                <X size={13} />Remove
                                            </button>
                                        </td>}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                        {!packages.length && (
                            <div className="empty-state">
                                <Boxes size={28} />
                                <p>Every package was removed. Ungroup to delete this consolidation.</p>
                            </div>
                        )}
                    </div>
                </section>

                <section className="panel">
                    <div className="panel-head border-head">
                        <div>
                            <h2>Pricing</h2>
                            <p>One charge for the whole group, from volume × rate.</p>
                        </div>
                        {canManage && <button
                            type="button"
                            className="preview-account"
                            onClick={() => router.post(route('consolidations.recompute', consolidation.id))}
                        >
                            <RefreshCcw size={13} />Recompute volume
                        </button>}
                    </div>
                    <form className="form-body" onSubmit={save}>
                        <div className="form-grid">
                            <FormField label="Volume (CBM)" error={form.errors.total_cbm}>
                                <input
                                    type="number" step="0.001" min="0" disabled={!canManage}
                                    value={form.data.total_cbm}
                                    onChange={(event) => form.setData('total_cbm', event.target.value)}
                                />
                            </FormField>
                            <FormField label="Currency" error={form.errors.currency}>
                                <select disabled={!canManage} value={form.data.currency} onChange={(event) => form.setData('currency', event.target.value)}>
                                    <option value="GHS">GHS — Ghana cedi</option>
                                    <option value="USD">USD — US dollar</option>
                                </select>
                            </FormField>
                            <FormField label="Rate per CBM" error={form.errors.rate_per_cbm}>
                                <input
                                    type="number" step="0.01" min="0" disabled={!canManage}
                                    value={form.data.rate_per_cbm}
                                    onChange={(event) => form.setData('rate_per_cbm', event.target.value)}
                                />
                            </FormField>
                            <FormField label="Charge (overrides volume × rate)" error={form.errors.charge_amount}>
                                <input
                                    type="number" step="0.01" min="0" disabled={!canManage}
                                    value={form.data.charge_amount}
                                    onChange={(event) => form.setData('charge_amount', event.target.value)}
                                />
                            </FormField>
                            <FormField label="Notes" className="span-2" error={form.errors.notes}>
                                <textarea rows="3" disabled={!canManage} value={form.data.notes} onChange={(event) => form.setData('notes', event.target.value)} />
                            </FormField>
                        </div>

                        <div className="billing-summary" style={{ padding: '12px 0 0' }}>
                            <div className="panel">
                                <span>Charge preview</span>
                                <strong className="money">{previewCharge === null ? '—' : money(previewCharge, form.data.currency)}</strong>
                            </div>
                        </div>

                        {canManage && <div className="modal-footer" style={{ padding: '12px 0 0' }}>
                            <PrimaryButton type="submit" icon={Check} disabled={form.processing}>Save pricing</PrimaryButton>
                        </div>}
                    </form>
                </section>
            </div>
        </OperationsLayout>
    );
}
