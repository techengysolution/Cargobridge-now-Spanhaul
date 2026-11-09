import { useState } from 'react';
import { tu } from '@/Hooks/useI18n';
import OperationsLayout from '@/Layouts/OperationsLayout';
import { PageHeading } from '@/Components/ProductUI';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Camera, Ruler } from 'lucide-react';
import CartonPriceNote from '@/Components/CartonPriceNote';

/**
 * Cargo details recorded on arrival in Ghana.
 *
 * Some offices weigh and measure each carton in China; others only do it when
 * the cargo lands here. This is the desk for the second way: every arrived
 * carton still missing a weight or a measurement, in one list, with the numbers
 * to type straight into the row. Recording them does not move cargo — it only
 * tells the system what the carton is, so the importer's bill and record end up
 * complete.
 *
 * The volume column updates as the numbers are typed, because that figure is
 * what the importer is billed on and seeing it change is how the person with the
 * tape measure knows the measurement landed.
 */
function DetailRow({ row }) {
    const form = useForm({
        received_quantity: row.cartons ?? row.expected_cartons ?? '',
        actual_weight: row.actual_weight ?? '',
        length_cm: row.length_cm ?? '',
        width_cm: row.width_cm ?? '',
        height_cm: row.height_cm ?? '',
        warehouse_location: row.warehouse_location ?? '',
    });

    const { data, setData, errors } = form;
    const cartons = Number(data.received_quantity || 0);
    const volume = ['length_cm', 'width_cm', 'height_cm'].every(key => Number(data[key]) > 0)
        ? (Number(data.length_cm) * Number(data.width_cm) * Number(data.height_cm) / 1_000_000) * (cartons || 1)
        : null;

    // Photos already on this carton, and whether one is on its way up.
    const [photos, setPhotos] = useState(row.photos ?? 0);
    const [uploading, setUploading] = useState(false);

    const save = () => form.post(route('packages.details.store', row.id), { preserveScroll: true, preserveState: true });

    /** A phone camera and a file both end up as one image on the package. */
    const uploadPhoto = (file, input) => {
        const reader = new FileReader();
        setUploading(true);
        reader.onload = () => router.post(route('packages.details.photo', row.id), { photo: reader.result }, {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => setPhotos(count => count + 1),
            onFinish: () => { setUploading(false); if (input) input.value = ''; },
        });
        reader.onerror = () => { setUploading(false); if (input) input.value = ''; };
        reader.readAsDataURL(file);
    };
    const field = (key, label, extra = {}) => (
        <input
            className="input"
            type="number"
            step="0.01"
            min="0"
            aria-label={label}
            value={data[key]}
            onChange={event => setData(key, event.target.value)}
            {...extra}
        />
    );

    return <tr>
        <td data-label={tu("Package")}>
            <strong>{row.internal_package_id}</strong>
            <small className="cell-note">{row.courier_tracking_number}{row.shipping_mark ? ` · ${row.shipping_mark}` : ''}</small>
        </td>
        <td data-label={tu("Importer")}>
            {row.importer || <span className="muted">—</span>}
            {row.customer_code ? <small className="cell-note">{row.customer_code}</small> : null}
        </td>
        <td data-label={tu("Arrived")} className="num">{row.arrived_days_ago === null ? '—' : `${row.arrived_days_ago} ${tu("days")}`}</td>
        <td data-label={tu("Cartons")} className="num" style={{ width: '5.5rem' }}>{field('received_quantity', tu("Cartons"))}</td>
        <td data-label={tu("Actual weight (kg)")} className="num" style={{ width: '6.5rem' }}>{field('actual_weight', tu("Actual weight (kg)"))}</td>
        <td data-label={tu("Length (cm)")} className="num" style={{ width: '15rem' }}>
            <div className="detail-measures">
                {field('length_cm', tu("Length (cm)"), { placeholder: 'L' })}
                {field('width_cm', tu("Width (cm)"), { placeholder: 'W' })}
                {field('height_cm', tu("Height (cm)"), { placeholder: 'H' })}
            </div>
            {errors.length_cm || errors.width_cm || errors.height_cm ? <small className="field-error">{errors.length_cm || errors.width_cm || errors.height_cm}</small> : null}
        </td>
        <td data-label={CBM} className="num">{volume === null ? <span className="muted">—</span> : `${volume.toFixed(3)} CBM`}</td>
        {/* What the importer pays for this carton, beside the numbers that
            decide it — so a mistyped measurement is caught here, not on the
            bill weeks later. */}
        <td data-label={tu("Importer's price")} className="num" style={{ width: '11rem' }}><CartonPriceNote price={row.price} compact /></td>
        <td data-label={tu("Location")} style={{ width: '8rem' }}>{field('warehouse_location', tu("Location"))}</td>
        <td data-label={tu("Photos")} style={{ width: '9rem' }}>
            <div className="detail-photo">
                <label className="btn btn-secondary">
                    <Camera size={14} /> {uploading ? '…' : tu("Add photo")}
                    <input
                        type="file"
                        accept="image/*"
                        capture="environment"
                        hidden
                        onChange={event => {
                            const file = event.target.files?.[0];
                            if (file) uploadPhoto(file, event.target);
                        }}
                    />
                </label>
                <small className="cell-note">
                    {photos === 0 ? tu("No photo yet") : `${photos} ${tu("photos")}`}
                </small>
            </div>
        </td>
        <td className="num" style={{ width: '6.5rem' }}>
            <button type="button" className="btn btn-secondary" disabled={form.processing} onClick={save}>
                {form.processing ? '…' : tu("Save details")}
            </button>
        </td>
    </tr>;
}

export default function Details({ company, rows = [], waiting = 0, arrived = 0 }) {
    const { just_measured: justMeasured } = usePage().props;

    return <OperationsLayout>
        <Head title={tu("Cargo details to record")} />
        <PageHeading eyebrow={tu("Ghana arrival")} title={tu("Cargo details to record")}
            description={tu(":company_name — Weigh and measure cartons that arrived without details, so bills and importer records are complete.", { company_name: company.name })} />

        {/* The carton just measured has left this worklist — it is no longer
            missing anything — so its price is shown here: the answer to the
            numbers the desk typed, which is the whole point of showing it. */}
        {justMeasured && (
            <section className="panel" data-just-measured={justMeasured.internal_package_id}>
                <div className="panel-head border-head">
                    <div>
                        <h2><Ruler size={17} /> {tu("Details saved for")} {justMeasured.internal_package_id}</h2>
                        <CartonPriceNote price={justMeasured.price} />
                    </div>
                </div>
            </section>
        )}

        <section className="panel">
            <div className="panel-head border-head">
                <div>
                    <h2><Ruler size={17} /> {waiting === 1 ? tu("1 carton is waiting for details") : tu(":waiting cartons are waiting for details", { waiting: waiting })}</h2>
                    <p>{tu("Recording a weight or a measurement does not change a package's status. It only completes what the importer will be billed on.")}</p>
                </div>
            </div>

            {rows.length === 0
                ? <p className="empty-note">{arrived === 0
                    /* Nothing has landed yet, so "everything is recorded" would
                       be a sentence about nothing — and the owner read exactly
                       that on his own account on 29 September 2026, with nine
                       cartons still in China. Say which quiet this is. */
                    ? tu("No cartons have arrived in Ghana yet. This list fills itself as cargo arrives.")
                    : tu("Every arrived carton has its details recorded. Nothing is waiting.")}</p>
                : <div className="table-wrap">
                    <table className="data-table details-table">
                        <thead>
                            <tr>
                                <th>{tu("Package")}</th>
                                <th>{tu("Importer")}</th>
                                <th className="num">{tu("Arrived")}</th>
                                <th className="num">{tu("Cartons")}</th>
                                <th className="num">{tu("Actual weight (kg)")}</th>
                                <th className="num">{tu("Length (cm)")} × {tu("Width (cm)")} × {tu("Height (cm)")}</th>
                                <th className="num">CBM</th>
                                <th className="num">{tu("Importer's price")}</th>
                                <th>{tu("Location")}</th>
                                <th>{tu("Photos")}</th>
                                <th />
                            </tr>
                        </thead>
                        <tbody>
                            {rows.map(row => <DetailRow key={row.id} row={row} />)}
                        </tbody>
                    </table>
                </div>}

            {waiting > rows.length ? <p className="empty-note">{tu(":value1 more are waiting — save these and the next page loads.", { value1: waiting - rows.length })}</p> : null}
        </section>
    </OperationsLayout>;
}
