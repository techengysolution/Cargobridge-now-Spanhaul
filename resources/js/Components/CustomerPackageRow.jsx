import { Link } from '@inertiajs/react';
import { ArrowRight, Check, Clock3, Copy, Image, Pencil, Plane, Ship, Truck } from 'lucide-react';
import { useState } from 'react';
import { MethodBadge, PackageStatusBadge } from '@/Components/ProductUI';
import { copyText } from '@/lib/copyText';
import { tu } from '@/Hooks/useI18n';

/**
 * One package, as the importer sees it in their list.
 *
 * Extracted from the dashboard so its size can be measured rather than asserted:
 * the owner's complaint was that the card was "big and so more package tracking
 * numbers cannot be seen on a single screen", and a claim about height is only
 * worth anything if something measures it. preview/package-density/ mounts this
 * component with the real stylesheet and reports how many fit on a phone.
 *
 * Everything the old card carried is still here — including the warehouse
 * photos, which are now behind a tap instead of occupying the row.
 */
export default function CustomerPackageRow({ pkg, photosOpen = false, showCompany = false, onTogglePhotos, onEdit, onOpenPhoto }) {
    /* The one piece of state this row owns: whether its own number was copied.
       It is here rather than in the page because the two pages that draw this
       row would otherwise both have to keep a map of "which row copied". */
    const [copied, setCopied] = useState(false);
    const number = pkg.courier_tracking_number || pkg.internal_package_id;
    const copyNumber = async () => {
        if (!await copyText(number)) return;
        setCopied(true);
        setTimeout(() => setCopied(false), 2000);
    };

    return (
<div className="customer-package-row" key={pkg.id}>
    <span className={`customer-package-mode ${pkg.shipping_method}`}>{pkg.shipping_method === 'air' ? <Plane size={18} /> : <Ship size={18} />}</span>
    <div className="customer-package-main">
        {/* Compact by design: the importer is scanning the list for one
            number, so the number leads and the rest stays small. The
            warehouse photos are still here — behind a tap, instead of
            taking half a screen each. */}
        {/* One line for the number, and only the number. Measured, not guessed:
            on a 390px phone the row has 226px of usable width, a 13-digit
            tracking number takes about 120 of them, and the status badge takes
            about 140 — so "number + badge on one line" always wrapped and cost
            every row a second line (104px). The badge moved down to the meta
            line, where it still reads first. */}
        <span className="customer-package-title">
            <Link className="customer-package-ref" href={route('tracking.show', pkg.secure_token)}>{number}</Link>
            {/* The number is a link, and on a phone a long press on a link
                offers "copy link address" — which is how a string of text
                (a URL) ended up on an importer's clipboard instead of their
                tracking number (owner, 26 September 2026). So the number
                carries the copy itself: the exact value, one tap, no
                hand-selection. It sits on the number's own line, where the row
                has spare width, so no other line has to wrap for it. */}
            <button
                type="button"
                className={`customer-package-copy${copied ? ' is-copied' : ''}`}
                aria-label={copied ? tu("Tracking number copied") : tu("Copy tracking number :value1", { value1: number })}
                title={copied ? tu("Copied") : tu("Copy tracking number")}
                onClick={copyNumber}
            >
                {copied ? <Check size={13} /> : <Copy size={13} />}
            </button>
        </span>
        <p className="customer-package-meta">
            <PackageStatusBadge status={pkg.current_status} />
            {/* Only offered where the page can actually take the edit: a
                control that does nothing when tapped is worse than no control. */}
            {pkg.current_status === 'package_expected' && typeof onEdit === 'function' && (
                <button
                    type="button"
                    className="customer-package-editable"
                    title={tu("Fix typo / edit")}
                    onClick={() => onEdit(pkg)}
                >
                    <Pencil size={11} />{tu("Editable")}
                </button>
            )}
            {showCompany && (
                <span className="brand-chip customer-package-company">{pkg.company?.logo_data && <img className="company-logo-sm" src={pkg.company.logo_data} alt="" />}{pkg.company?.name}</span>
            )}
            {pkg.description && <span className="customer-package-desc">{pkg.description}</span>}
            {/* The plane/ship tile already says the method on a phone — the word
                is kept for wide screens, where the tile sits further away. */}
            <span className="customer-package-method"><MethodBadge method={pkg.shipping_method} /></span>
            {pkg.actual_weight && <span className="customer-package-weight">{pkg.actual_weight} kg</span>}
            {pkg.expected_quantity && <span className="customer-package-qty">{pkg.expected_quantity} {tu("cartons")}</span>}
            <span className="customer-package-updated">{tu("Updated")} {new Date(pkg.updated_at).toLocaleDateString()}</span>
        </p>
        {/* The shipment sits on its own line rather than the old third/fourth
            line: one line per row is one more tracking number on the screen,
            which is what this list is for. On a phone the words "On shipment"
            and "ETA" drop away and the truck icon carries their meaning —
            "· ETA" is wrapped in a span for exactly that. */}
        <p className="customer-package-meta customer-package-meta-secondary">
            {pkg.batch
                ? <span className="customer-package-shipment"><Truck size={12} /><span className="customer-package-shipment-word">{tu("On shipment")} </span><strong>{pkg.batch.reference}</strong>{pkg.batch.estimated_arrival_at && <><span>{' '}<span className="customer-package-shipment-word">{tu("· ETA")} </span></span>{new Date(pkg.batch.estimated_arrival_at).toLocaleDateString('en-GB', { day: 'numeric', month: 'short' })}</>}</span>
                : <span className="customer-package-shipment waiting"><Clock3 size={12} />{pkg.current_status === 'package_expected' ? tu("Waiting for the China warehouse scan") : tu("Not yet assigned to a shipment")}</span>}
        </p>
        {/* Photos get their own line, and only on the rows that have them: the
            tap that opens them costs nothing on the other rows. */}
        {pkg.photos?.length > 0 && (
            <p className="customer-package-meta customer-package-photos-line">
                <button
                    type="button"
                    className="customer-package-photos-toggle"
                    onClick={() => onTogglePhotos(pkg)}
                    aria-expanded={photosOpen}
                >
                    <Image size={12} />
                    {pkg.photos.length === 1 ? tu("1 warehouse photo") : tu(":pkg_photos_length warehouse photos", { pkg_photos_length: pkg.photos.length })}
                </button>
            </p>
        )}
        {photosOpen && pkg.photos?.length > 0 && (
            <div className="carton-photos">
                <div className="carton-photos-strip">
                    {pkg.photos.slice(0, 4).map(photo => (
                        <button
                            key={photo.id}
                            type="button"
                            className="carton-photo"
                            onClick={() => onOpenPhoto(photo, pkg)}
                            aria-label={tu("Open a photo of your carton")}
                        >
                            <img src={photo.url} alt={tu("Your carton at the warehouse")} loading="lazy" />
                        </button>
                    ))}
                    {/* Was `setPhotoView(...)` here: the parent's state setter, carried over
                        when this row was lifted out of Dashboard.jsx. It only fired on the
                        fifth photo, so nothing in this harness reached it — found by
                        tools/guards/extracted-components.mjs, which is why that guard exists.
                        The row owns no state: it asks the parent to open one. */}
                    {pkg.photos.length > 4 && (
                        <button type="button" className="carton-photo carton-photo-more" onClick={() => onOpenPhoto(pkg.photos[4], pkg)}>
                            +{pkg.photos.length - 4}
                        </button>
                    )}
                </div>
            </div>
        )}
    </div>
    <div className="customer-package-actions">
        {pkg.current_status === 'package_expected' && (
            <button type="button" className="icon-btn" aria-label={tu("Edit :value1", { value1: pkg.internal_package_id })} title={tu("Fix typo / edit")} onClick={() => onEdit(pkg)}>
                <Pencil size={16} />
            </button>
        )}
        <Link href={route('tracking.show', pkg.secure_token)} aria-label={tu("Track :value1", { value1: pkg.internal_package_id })} title={tu("Track :value1", { value1: pkg.internal_package_id })}><ArrowRight size={18} /></Link>
    </div>
</div>
    );
}
