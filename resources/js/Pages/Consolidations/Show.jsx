import { tu } from '@/Hooks/useI18n';
import OperationsLayout from '@/Layouts/OperationsLayout';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft, BellRing, Boxes, Check, Clock3, CreditCard, FileText, Printer, RefreshCcw, Send, Tag, Trash2, Truck, WalletCards, X } from 'lucide-react';
import FormField from '@/Components/FormField';
import PrintLink from '@/Components/PrintLink';
import PdfLink from '@/Components/PdfLink';
import { PackageStatusBadge, PageHeading, PrimaryButton, SecondaryButton, StatusBadge } from '@/Components/ProductUI';

const money = (amount, currency) =>
    amount === null || amount === undefined || amount === ''
        ? '—'
        : `${currency} ${Number(amount).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;

/**
 * One consolidation: its member packages, the volume math, and the single
 * charge. The importer pays once for the group.
 */
export default function Show({ consolidation, packages, computedCbm, computedCharge, settlement, payments = [], canManageFinance = false, progress = [], cargo = { total: 0 }, paystack = {}, shipment = { batches: [], unchosen: packages?.length || 0, choices: [], can_assign: false } }) {
    const role = usePage().props.auth.user?.role;
    const canManage = role === 'company_admin' || role === 'china_warehouse';
    // Label printing is limited to the roles that pack and load the cartons.
    const canPrintLabels = canManage && packages.length > 0;
    const canPrice = canManage && consolidation.status === 'draft';
    const form = useForm({
        rate_per_cbm: consolidation.rate_per_cbm ?? '',
        // The currency the rate is quoted in, and — for a dollar quote — the rate
        // that turns it into what the importer owes. Both are kept on the bill.
        rate_currency: consolidation.rate_currency || consolidation.currency || 'GHS',
        fx_rate: consolidation.fx_rate ?? '',
        charge_amount: consolidation.charge_amount ?? '',
        total_cbm: consolidation.total_cbm ?? '',
        currency: consolidation.currency || 'GHS',
        notes: consolidation.notes || '',
    });
    const finance = useForm({
        amount_paid: consolidation.amount_paid ?? 0,
        payment_note: consolidation.payment_note || '',
    });
    const bill = useForm({ bill_due_at: settlement.due_at?.slice(0, 10) || '' });

    // Live preview of the price while the operator types a rate.
    const quotedInDollars = (form.data.rate_currency || 'GHS') === 'USD';
    const previewQuoted = form.data.rate_per_cbm !== '' ? Number(form.data.total_cbm || 0) * Number(form.data.rate_per_cbm) : null;
    // Live preview of the price while the operator types a rate.
    const previewCharge = form.data.charge_amount !== ''
                ? Number(form.data.charge_amount)
                : (previewQuoted === null
                    ? null
                    : (quotedInDollars
                        ? (form.data.fx_rate !== '' ? previewQuoted * Number(form.data.fx_rate) : null)
                        : previewQuoted));
    const nextStep = progress.find(step => step.current) || null;

    /* Putting the whole group on a shipment, in one action — the owner's
       "we should be able to assign a consolidated goods to a shipment batch"
       (29 September 2026). If one carton cannot travel the request is refused
       whole and names that carton; nothing moves half-way. */
    const shipmentForm = useForm({ shipment_batch_id: '' });
    /* Every open shipment is offered now: the importer's own method leads the
       list, and one stated otherwise is marked and loads only when the desk
       insists (owner's rule, 30 September 2026). A shipment that cannot take the
       group for a reason that does not bend is still kept out, with its reason. */
    const fitting = (shipment.choices || []).filter(choice => choice.can_take_this_group);
    const chosenShipment = fitting.find(choice => String(choice.id) === String(shipmentForm.data.shipment_batch_id));

    const submitToShipment = event => {
        event.preventDefault();

        const insist = Boolean(chosenShipment && chosenShipment.agrees === false);

        if (insist) {
            const ship = String(chosenShipment.shipping_method || '').toUpperCase();
            const question = `${chosenShipment.against_sentence || ''} ${tu('Load the group anyway? Its cartons will be recorded as :ship cargo.', { ship })}`;
            if (!window.confirm(question.trim())) return;
        }

        shipmentForm
            .transform(data => (insist ? { ...data, insist: true } : data))
            .post(route('consolidations.shipment.attach', consolidation.id), {
                preserveScroll: true,
                onFinish: () => shipmentForm.transform({}),
            });
    };

    const previewPaid = Number(finance.data.amount_paid || 0);
    const previewOutstanding = previewCharge === null ? null : Math.max(0, previewCharge - previewPaid);

    const save = (event) => {
        event.preventDefault();
        form.put(route('consolidations.update', consolidation.id));
    };

    return (
        <OperationsLayout>
            <Head title={consolidation.reference} />
            {/* Every phone rule for this screen is scoped to .consolidation-page.
                The importer-portal work taught the lesson: a bare class name in
                this stylesheet is shared with three earlier eras, and a rule
                written for one screen silently restyles another. */}
            <div className="consolidation-page">
            <PageHeading
                eyebrow={tu("Consolidation")}
                title={consolidation.reference}
                description={tu(":value1 · :packages_length packages charged as one", { value1: consolidation.customer?.name || 'Importer', packages_length: packages.length })}
                actions={
                    <>
                        <Link className="btn btn-secondary" href={route('consolidations.index')}><ArrowLeft size={17} />{tu("Consolidations")}</Link>
                        {canManage && consolidation.status === 'draft' && (
                            <PrimaryButton icon={Check} onClick={() => router.post(route('consolidations.confirm', consolidation.id))}>{tu("Confirm for billing")}{' '}</PrimaryButton>
                        )}
                        {canManage && consolidation.status === 'draft' && <button
                            type="button"
                            className="btn btn-danger-soft"
                            disabled={Number(consolidation.amount_paid || 0) > 0}
                            title={Number(consolidation.amount_paid || 0) > 0 ? tu("Correct the recorded payment before ungrouping") : tu("Ungroup this consolidation")}
                            onClick={() => window.confirm(tu("Ungroup :consolidation_reference? The packages will remain, but this consolidated charge will be deleted.", { consolidation_reference: consolidation.reference })) && router.post(route('consolidations.destroy', consolidation.id))}
                        >
                            <Trash2 size={17} />{tu("Ungroup")} </button>}
                    </>
                }
            />

            {/* The first thing on the group's page, because it is the question the
                owner came here to answer: "I still can't see how to add those
                groups to a batch or shipment." It used to sit below the progress
                strip, the documents and the whole money block — a long scroll on a
                phone, and invisible on the list. */}
            <section className="panel" data-group-shipment>
                <div className="panel-head border-head">
                    <div>
                        <h2>{tu("Put this group on a shipment")}</h2>
                        <p>{tu("A consolidated group travels like a package: it goes on a shipment batch as one unit.")}</p>
                    </div>
                </div>

                {shipment.batches.length > 0 && (
                    <div className="table-wrap">
                        <table className="data-table">
                            <thead>
                                <tr><th>{tu("On shipment")}</th><th>{tu("Mode")}</th><th>{tu("Status")}</th><th /></tr>
                            </thead>
                            <tbody>
                                {shipment.batches.map(batch => (
                                    <tr key={batch.id}>
                                        <td><strong>{batch.reference}</strong></td>
                                        <td>{batch.shipping_method === 'sea' ? tu('Sea') : tu('Air')}</td>
                                        <td><StatusBadge status={batch.status} /></td>
                                        <td className="num">
                                            <Link className="btn btn-secondary btn-sm" href={route('batches.show', batch.id)}>
                                                <Truck size={14} /> {tu("Open shipment")}
                                            </Link>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}

                {shipment.unchosen > 0 && shipment.can_assign ? (
                    <form onSubmit={submitToShipment} style={{ display: 'grid', gap: 10, marginTop: 12 }} data-add-to-shipment>
                        <p style={{ margin: 0, fontWeight: 600 }}>
                            1. {shipment.unchosen} {tu("carton(s) of this group are not on a shipment yet.")}
                        </p>
                        {fitting.length > 0 ? (
                            <>
                                <p style={{ margin: 0, fontWeight: 600 }}>{tu("2. Press the shipment this group travels on")}</p>
                                {/* Tappable rows, not a dropdown: on a phone a list you can
                                    read — reference, mode, route, and whose method it is —
                                    is faster than opening a picker and guessing. */}
                                <ul className="picker-list shipment-choice-list">
                                    {fitting.map(choice => (
                                        <li
                                            key={choice.id}
                                            className={`${String(choice.id) === String(shipmentForm.data.shipment_batch_id) ? 'picked' : ''} ${choice.agrees === false ? 'stated-other' : ''}`}
                                            data-shipment-choice={choice.id}
                                            data-agrees={choice.agrees === false ? 'no' : 'yes'}
                                        >
                                            <label>
                                                <input
                                                    type="radio"
                                                    name="shipment_batch_id"
                                                    value={choice.id}
                                                    checked={String(choice.id) === String(shipmentForm.data.shipment_batch_id)}
                                                    onChange={event => shipmentForm.setData('shipment_batch_id', event.target.value)}
                                                />
                                                <span className="picker-row">
                                                    <span className="picker-row-top">
                                                        <code>{choice.reference}</code>
                                                        <b>{choice.shipping_method === 'sea' ? tu('Sea') : tu('Air')}</b>
                                                    </span>
                                                    <span className="picker-row-meta">
                                                        <span>{choice.origin} → {choice.destination}</span>
                                                        <span>{choice.status.replaceAll('_', ' ')}</span>
                                                    </span>
                                                    {choice.agrees === false && (
                                                        <span className="picker-flag" data-stated-other>
                                                            {tu('Importer says :method', { method: String(choice.declared_method || '').toUpperCase() })}
                                                        </span>
                                                    )}
                                                </span>
                                            </label>
                                        </li>
                                    ))}
                                </ul>
                                <button type="submit" className="btn btn-primary btn-block" disabled={!shipmentForm.data.shipment_batch_id || shipmentForm.processing} data-group-assign>
                                    <Truck size={17} /> {tu("Add the whole group to this shipment")}
                                </button>
                            </>
                        ) : (
                            <p className="muted-cell" style={{ margin: 0 }}>
                                {tu("No open shipment can take this group yet. Every carton must be received and verified in China, and the shipment must still be open.")}
                            </p>
                        )}
                        {chosenShipment && chosenShipment.agrees === false && (
                            <p className="picker-flag" data-will-notice style={{ margin: 0 }}>
                                {tu('Importer says :method', { method: String(chosenShipment.declared_method || '').toUpperCase() })}
                                {' · '}
                                {tu('Loading it here records the cartons as :ship cargo.', { ship: String(chosenShipment.shipping_method || '').toUpperCase() })}
                            </p>
                        )}
                        {shipmentForm.errors.shipment_batch_id && (
                            <p role="alert" style={{ margin: 0, color: '#B42318' }}>{shipmentForm.errors.shipment_batch_id}</p>
                        )}
                    </form>
                ) : (
                    <p className="muted-cell" style={{ marginTop: 12 }}>
                        {shipment.unchosen > 0
                            ? tu("Ask a company administrator or the China warehouse to put this group on a shipment.")
                            : tu("Every carton in this group is on a shipment.")}
                    </p>
                )}
            </section>

            {/* "How do we advance its state?" — two journeys share this screen
                and only one of them is the bill's, so both are labelled. The
                carton line is the rollup of the members' real statuses: nobody
                has to remember to move the group. */}
            <section className="consolidation-progress panel">
                <div className="consolidation-progress-head">
                    <div>
                        <span className="eyebrow">{tu("Progress")}</span>
                        <strong>{nextStep ? nextStep.label : tu("Settled")}</strong>
                        <p>{nextStep ? nextStep.hint : tu("This bill is paid. The cartons finish their journey under their own tracking numbers.")}</p>
                    </div>
                    <span className={`consolidation-cargo-stage ${cargo?.stage || ''}`}>
                        <Truck size={15} />
                        {cargo?.total
                            ? tu(":value1 of :value2 cartons · :value3", { value1: cargo.counts?.[cargo.stage] || 0, value2: cargo.total, value3: cargo.stage ? cargo.stage.replaceAll('_', ' ') : '' })
                            : tu("No cartons yet")}
                    </span>
                </div>
                <ol className="consolidation-steps">
                    {progress.map((step) => (
                        <li key={step.key} className={`${step.done ? 'done' : ''} ${step.current ? 'current' : ''}`}>
                            <span className="consolidation-step-dot">{step.done ? <Check size={12} /> : step.current ? <Clock3 size={12} /> : null}</span>
                            <span>{step.label}</span>
                        </li>
                    ))}
                </ol>
            </section>

            {/* Every document this shipment has, side by side: the file to send
                and the page to print. The owner asked for both on 28 September
                and for them to read the same — one presenter per document, so
                they do. */}
            <section className="panel" style={{ marginBottom: 16 }}>
                <div className="panel-head border-head">
                    <div>
                        <h2>{tu("Documents")}</h2>
                        <p>{tu("Print it, or download it as a PDF to send. The figures are the same either way.")}</p>
                    </div>
                </div>
                {[
                    consolidation.status !== 'draft' && { label: tu("Bill"), print: route('documents.bill', consolidation.id), pdf: route('documents.bill.pdf', consolidation.id) },
                    { label: tu("Proof of delivery"), print: route('documents.pod', consolidation.id), pdf: route('documents.pod.pdf', consolidation.id) },
                    { label: tu("Delivery note"), print: route('documents.delivery-note', consolidation.id), pdf: route('documents.delivery-note.pdf', consolidation.id) },
                    { label: tu("Waybill"), print: route('documents.waybill', consolidation.id), pdf: route('documents.waybill.pdf', consolidation.id) },
                    canPrintLabels && { label: tu("Carton labels"), print: route('documents.labels', consolidation.id), pdf: route('documents.labels.pdf', consolidation.id) },
                ].filter(Boolean).map(document => (
                    <div key={document.label} style={{ display: 'flex', flexWrap: 'wrap', gap: 8, alignItems: 'center', padding: '12px 19px', borderTop: '1px solid var(--line)' }}>
                        <strong style={{ flex: '1 1 140px', fontSize: 14 }}>{document.label}</strong>
                        <PrintLink href={document.print}>{tu("Print")}</PrintLink>
                        <PdfLink href={document.pdf}>{tu("Download PDF")}</PdfLink>
                    </div>
                ))}
            </section>


            <div className="owner-company-summary">
                <div className="panel company-profile-card">
                    <span className="company-logo company-logo-initials" style={{ width: 54, height: 54 }}><Boxes size={26} /></span>
                    <div>
                        <StatusBadge status={consolidation.status === 'confirmed' ? 'verified' : 'package_expected'} />
                        <h2>{consolidation.reference}</h2>
                        <p>{consolidation.customer?.name} · {consolidation.customer?.customer_code} · {consolidation.customer?.phone}</p>
                    </div>
                    <dl>
                        <div><dt>{tu("Packages")}</dt><dd>{packages.length}</dd></div>
                        <div><dt>{tu("Volume")}</dt><dd>{Number(consolidation.total_cbm).toFixed(3)} m³</dd></div>
                        <div><dt>{tu("Charge")}</dt><dd>{money(settlement.charge, consolidation.currency)}</dd></div>
                        <div><dt>{tu("Paid")}</dt><dd>{money(settlement.paid, consolidation.currency)}</dd></div>
                        <div><dt>{tu("Outstanding")}</dt><dd>{money(settlement.outstanding, consolidation.currency)}</dd></div>
                        <div><dt>{tu("Payment status")}</dt><dd>{settlement.status.replaceAll('_', ' ')}</dd></div>
                        <div><dt>{tu("Created by")}</dt><dd>{consolidation.creator?.name || '—'}</dd></div>
                    </dl>
                </div>
                <div className="owner-count-cards">
                    <div className="panel"><Boxes size={19} /><strong>{Number(computedCbm).toFixed(3)}</strong><span>{tu("CBM from carton dimensions")}</span></div>
                    <div className="panel"><Boxes size={19} /><strong>{consolidation.cbm_overridden ? tu("Manual") : tu("Auto")}</strong><span>{tu("volume source")}</span></div>
                    <div className="panel"><Boxes size={19} /><strong>{money(computedCharge, consolidation.currency)}</strong><span>{tu("charge at current rate")}</span></div>
                    <div className="panel"><WalletCards size={19} /><strong>{settlement.status.replaceAll('_', ' ')}</strong><span>{money(settlement.outstanding, consolidation.currency)} outstanding</span></div>
                </div>
            </div>


            <div className="owner-detail-grid">
                <section className="panel">
                    <div className="panel-head border-head">
                        <div>
                            <h2>{tu("Member packages")}</h2>
                            <p>{tu("Each tracking number remains valid and is billed together with the group.")}</p>
                        </div>
                    </div>
                    {/* A 6-column table at 390px is a sideways scroll and a
                        clipped column — the owner's rule is that this is a phone
                        app first. The same cartons are listed as rows on a phone
                        and as a table on a wide screen. */}
                    <div className="consolidation-member-list">
                        {packages.map((pkg) => (
                            <article key={pkg.id}>
                                <div className="consolidation-member-main">
                                    <strong>{pkg.courier_tracking_number}</strong>
                                    <PackageStatusBadge status={pkg.current_status} />
                                </div>
                                <p>
                                    {pkg.internal_package_id}
                                    {' · '}{pkg.received_quantity || pkg.expected_quantity || 1} {tu("cartons")}
                                    {' · '}{Number(pkg.cbm || 0).toFixed(3)} CBM
                                    {pkg.length_cm ? ` · ${pkg.length_cm}×${pkg.width_cm}×${pkg.height_cm} cm` : ` · ${tu("not measured")}`}
                                </p>
                                {canPrice && (
                                    <button
                                        type="button"
                                        className="preview-account"
                                        onClick={() => window.confirm(tu("Remove :pkg_courier_tracking_number from this consolidation?", { pkg_courier_tracking_number: pkg.courier_tracking_number })) && router.post(route('consolidations.packages.remove', [consolidation.id, pkg.id]))}
                                    >
                                        <X size={13} />{tu("Remove")}
                                    </button>
                                )}
                            </article>
                        ))}
                    </div>
                    <div className="table-wrap consolidation-member-table">
                        <table className="data-table report-table">
                            <thead>
                                <tr>
                                    <th>{tu("Tracking no.")}</th>
                                    <th>{tu("Mark")}</th>
                                    <th>{tu("Cartons")}</th>
                                    <th>{tu("Dimensions (cm)")}</th>
                                    <th className="num">CBM</th>
                                    <th>{tu("Status")}</th>
                                    {canPrice && <th />}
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
                                                : tu("not measured")}
                                        </td>
                                        <td className="num">{Number(pkg.cbm || 0).toFixed(3)}</td>
                                        <td><PackageStatusBadge status={pkg.current_status} /></td>
                                        {canPrice && <td>
                                            <button
                                                type="button"
                                                className="preview-account"
                                                title={tu("Remove from this group")}
                                                onClick={() => window.confirm(tu("Remove :pkg_courier_tracking_number from this consolidation?", { pkg_courier_tracking_number: pkg.courier_tracking_number })) && router.post(route('consolidations.packages.remove', [consolidation.id, pkg.id]))}
                                            >
                                                <X size={13} />{tu("Remove")} </button>
                                        </td>}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                        {!packages.length && (
                            <div className="empty-state">
                                <Boxes size={28} />
                                <p>{tu("Every package was removed. Ungroup to delete this consolidation.")}</p>
                            </div>
                        )}
                    </div>
                </section>

                <section className="panel">
                    <div className="panel-head border-head">
                        <div>
                            <h2>{tu("Pricing")}</h2>
                            <p>{tu("One charge for the whole group, from volume × rate.")}</p>
                        </div>
                        {canPrice && <button
                            type="button"
                            className="preview-account"
                            onClick={() => router.post(route('consolidations.recompute', consolidation.id))}
                        >
                            <RefreshCcw size={13} />{tu("Recompute volume")}{' '}</button>}
                    </div>
                    <form className="form-body" onSubmit={save}>
                        <div className="form-grid">
                            <FormField label={tu("Volume (CBM)")} error={form.errors.total_cbm}>
                                <input
                                    type="number" step="0.001" min="0" disabled={!canPrice}
                                    value={form.data.total_cbm}
                                    onChange={(event) => form.setData('total_cbm', event.target.value)}
                                />
                            </FormField>
<FormField label={tu("Importer pays")} error={form.errors.currency} hint={tu("Cedis, always. A dollar quote shows its cedi total using the rate on this bill.")}>
                                <input type="text" value={tu("Cedis (GHS)")} readOnly disabled />
                            </FormField>
                            <FormField label={quotedInDollars ? tu("Rate per CBM (USD)") : tu("Rate per CBM")} error={form.errors.rate_per_cbm}>
                                <input
                                    type="number" step="0.01" min="0" disabled={!canPrice}
                                    value={form.data.rate_per_cbm}
                                    onChange={(event) => form.setData('rate_per_cbm', event.target.value)}
                                />
                            </FormField>
                            {quotedInDollars && (
                                <FormField label={tu("Your rate (GHS per USD 1.00)")} error={form.errors.fx_rate}>
                                    <input
                                        type="number" step="0.0001" min="0" disabled={!canPrice}
                                        value={form.data.fx_rate}
                                        onChange={(event) => form.setData('fx_rate', event.target.value)}
                                    />
                                </FormField>
                            )}
                            {quotedInDollars && previewQuoted !== null && previewCharge !== null && (
                                <p className="form-note span-2">
                                    {tu(":value1 CBM × USD :value2 = USD :value3 · :form_data_currency :value5 at :value6", { value1: Number(form.data.total_cbm || 0).toFixed(3), value2: Number(form.data.rate_per_cbm || 0).toFixed(2), value3: previewQuoted.toFixed(2), form_data_currency: form.data.currency, value5: previewCharge.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }), value6: Number(form.data.fx_rate || 0).toFixed(4) })}
                                </p>
                            )}
                            <FormField label={tu("Charge (overrides volume × rate)")} error={form.errors.charge_amount}>
                                <input
                                    type="number" step="0.01" min="0" disabled={!canPrice}
                                    value={form.data.charge_amount}
                                    onChange={(event) => form.setData('charge_amount', event.target.value)}
                                />
                            </FormField>
                            <FormField label={tu("Internal notes")} className="span-2" error={form.errors.notes}>
                                <textarea rows="3" disabled={!canPrice} value={form.data.notes} onChange={(event) => form.setData('notes', event.target.value)} />
                            </FormField>
                        </div>

                        <div className="billing-summary" style={{ padding: '12px 0 0' }}>
                            <div className="panel">
                                <span>{tu("Charge preview")}</span>
                                <strong className="money">{previewCharge === null ? '—' : money(previewCharge, form.data.currency)}</strong>
                            </div>
                            {consolidation.status === 'confirmed' && <>
                                <div className="panel"><span>{tu("Recorded payment")}</span><strong className="money">{money(previewPaid, form.data.currency)}</strong></div>
                                <div className="panel"><span>{tu("Outstanding")}</span><strong className="money">{previewOutstanding === null ? '—' : money(previewOutstanding, form.data.currency)}</strong></div>
                            </>}
                        </div>

                        {canPrice && <div className="modal-footer" style={{ padding: '12px 0 0' }}>
                            <PrimaryButton type="submit" icon={Check} disabled={form.processing}>{consolidation.status === 'confirmed' ? tu("Save pricing & payment") : tu("Save pricing")}</PrimaryButton>
                        </div>}
                    </form>
                </section>
            </div>

            {consolidation.status === 'confirmed' && <section className="panel staff-billing-card">
                <div className="panel-head border-head"><div><h2>{tu("Bill, payment & reminders")}</h2><p>{tu("China and Ghana staff see this same status. Only company administrators and Ghana operations may send reminders or correct a manual settlement.")}</p></div><StatusBadge status={settlement.bill_status}/></div>
                <div className="billing-shared-summary"><div><span>{tu("Confirmed bill")}</span><strong>{money(settlement.charge, consolidation.currency)}</strong></div><div><span>{tu("Paid")}</span><strong>{money(settlement.paid, consolidation.currency)}</strong></div><div><span>{tu("Outstanding")}</span><strong>{money(settlement.outstanding, consolidation.currency)}</strong></div><div><span>{tu("Due")}</span><strong>{settlement.due_at ? new Date(settlement.due_at).toLocaleDateString() : tu("Not set")}</strong></div></div>
                <div className="staff-billing-layout">
                    <div className="billing-action-column">
                        <div className={`paystack-state ${paystack.enabled && paystack.company_connected ? 'ready' : ''}`}><CreditCard size={20}/><span><strong>{paystack.enabled && paystack.company_connected ? tu("Online checkout ready (:paystack_mode)", { paystack_mode: paystack.mode }) : tu("Instant online payment is coming soon")}</strong><small>{paystack.company_connected ? tu("Successful checkout settles directly to this company’s verified subaccount. No Spanhaul platform fee is taken at launch.") : tu("Bills and manual payment status work now. A company administrator connects the settlement account in Company settings when onboarding opens.")}</small></span></div>
                        {canManageFinance && <form className="bill-send-form" onSubmit={event=>{event.preventDefault();bill.post(route('consolidations.bill.send',consolidation.id),{preserveScroll:true})}}>
                            <FormField label={tu("Payment due date")} required error={bill.errors.bill_due_at}><input type="date" min={new Date().toISOString().slice(0,10)} value={bill.data.bill_due_at} onChange={event=>bill.setData('bill_due_at',event.target.value)}/></FormField>
                            <PrimaryButton type="submit" icon={Send} disabled={bill.processing||!bill.data.bill_due_at}>{settlement.sent_at ? tu("Resend bill details") : tu("Send bill to importer")}</PrimaryButton>
                            <SecondaryButton icon={BellRing} disabled={!settlement.sent_at||Number(settlement.outstanding)<=0||bill.processing} onClick={()=>router.post(route('consolidations.bill.remind',consolidation.id),{}, {preserveScroll:true})}>{tu("Send payment reminder")}</SecondaryButton>
                        </form>}
                        {settlement.sent_at && <p className="bill-meta">{tu("Sent")} {new Date(settlement.sent_at).toLocaleString()}{settlement.sent_by ? tu(" by :value1", { value1: settlement.sent_by }) : ''}{settlement.last_reminder_at ? tu("· last reminder :value1", { value1: new Date(settlement.last_reminder_at).toLocaleString() }) : ''}</p>}
                    </div>
                    <div className="billing-action-column">
                        <h3>{tu("Manual settlement correction")}</h3>
                        <p>{tu("Use only for verified cash, bank or mobile-money receipts. Online payments update automatically from the provider’s signed webhook.")}</p>
                        {canManageFinance ? <form onSubmit={event=>{event.preventDefault();finance.put(route('consolidations.update',consolidation.id),{preserveScroll:true})}}><div className="form-grid"><FormField label={tu("Total amount paid")} error={finance.errors.amount_paid}><input type="number" step="0.01" min="0" max={settlement.charge} value={finance.data.amount_paid} onChange={event=>finance.setData('amount_paid',event.target.value)}/></FormField><FormField label={tu("Receipt / correction note")} error={finance.errors.payment_note}><input value={finance.data.payment_note} onChange={event=>finance.setData('payment_note',event.target.value)} placeholder={tu("Method and receipt reference")}/></FormField></div><div className="form-actions"><PrimaryButton type="submit" icon={Check} disabled={finance.processing}>{tu("Save verified settlement")}</PrimaryButton></div></form> : <p className="readonly-finance-note">{tu("Read-only for this role. Contact a company administrator or Ghana operations to correct a payment.")}</p>}
                    </div>
                </div>
                <div className="payment-transaction-list"><h3>{tu("Online payment attempts")}</h3>{payments.length ? <div className="table-wrap"><table className="data-table"><thead><tr><th>{tu("Reference")}</th><th>{tu("Started")}</th><th>{tu("Amount")}</th><th>{tu("Channel")}</th><th>{tu("Status")}</th></tr></thead><tbody>{payments.map(payment=><tr key={payment.id}><td><strong>{payment.reference}</strong>{['success','paid','completed','settled'].includes(String(payment.status||'').toLowerCase())&&<a className="receipt-link" href={route('documents.receipt',payment.id)} target="_blank" rel="noopener noreferrer"><Printer size={14}/> {tu("Receipt")}</a>}</td><td>{new Date(payment.created_at).toLocaleString()}</td><td>{money(payment.amount,payment.currency)}{Number(payment.refunded_amount)>0&&<small className="payment-refund"> · {money(payment.refunded_amount,payment.currency)} refunded</small>}</td><td>{payment.channel||tu("Checkout pending")}</td><td><StatusBadge status={payment.status}/></td></tr>)}</tbody></table></div> : <p className="muted-cell">{tu("No online payment has been started for this bill.")}</p>}</div>
            </section>}
            </div>
        </OperationsLayout>
    );
}
