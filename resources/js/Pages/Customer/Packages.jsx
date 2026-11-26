import CustomerLayout from '@/Layouts/CustomerLayout';
import CustomerPackageRow from '@/Components/CustomerPackageRow';
import FormField from '@/Components/FormField';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, Check, ChevronDown, ClipboardList, MapPin, PackagePlus, Search, Send, Trash2, X } from 'lucide-react';
import { packageStatusLabel } from '@/Components/ProductUI';
import { tu } from '@/Hooks/useI18n';
import { PACKAGE_FILTERS } from '@/lib/packageList';
import { useEffect, useMemo, useRef, useState } from 'react';

/**
 * Everything the importer owns.
 *
 * "Importers cannot search for items, they can only register" and "more package
 * tracking numbers cannot be seen on a single screen" were the owner's words on
 * 25 September; the dashboard then answered them for the twelve newest cartons
 * only. This page is the rest of the answer (owner's "Batch 1", 26 September):
 *
 *   A · every package, searched on the server so the search covers all of them,
 *       with collected cargo behind its own Archive tab and filters for company,
 *       status and the dates it was registered;
 *   B · a supplier's list pre-alerted in one action, with every line answered;
 *   C · the journey of each carton — the stages it has reached, each with the
 *       date it reached them.
 *
 * Mobile first: the rows are the same measured, compact rows the dashboard
 * uses, so an importer who has learnt this list already knows this list.
 */
export default function Packages({ packages, filters, facets, report = null }) {
    const [query, setQuery] = useState(filters.q || '');
    const [expanded, setExpanded] = useState(null);
    const [preAlertOpen, setPreAlertOpen] = useState(false);
    const [editing, setEditing] = useState(null);
    const [openPhotos, setOpenPhotos] = useState(null);
    const [photoView, setPhotoView] = useState(null);

    useEffect(() => {
        if (!photoView) return undefined;
        const onKey = event => { if (event.key === 'Escape') setPhotoView(null); };
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    }, [photoView]);
    const searchTimer = useRef(null);
    const view = filters.view === 'archive' ? 'archive' : 'active';

    /* The search is the server's: the answer has to include cartons that are not
       on this page, so it cannot be filtered in the browser. Debounced, because
       every keystroke would otherwise be a round trip on a phone. */
    const applyFilters = (next = {}) => {
        const merged = { q: query, status: filters.status, company: filters.company, from: filters.from, to: filters.to, view, ...next };
        router.get(route('customer.packages.index'), merged, { preserveState: true, preserveScroll: true, replace: true });
    };

    useEffect(() => {
        if (searchTimer.current) clearTimeout(searchTimer.current);
        if ((filters.q || '') === query) return undefined;
        searchTimer.current = setTimeout(() => applyFilters({ q: query }), 350);
        return () => clearTimeout(searchTimer.current);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [query]);

    const filtersActive = Boolean(filters.q || filters.status || filters.company || filters.from || filters.to);
    const clearFilters = () => { setQuery(''); applyFilters({ q: '', status: '', company: '', from: '', to: '' }); };

    return (
        <CustomerLayout>
            <Head title={tu("All packages")} />

            <div className="customer-page-head">
                <div>
                    <Link className="customer-back" href={route('customer.dashboard')} aria-label={tu("Back to my shipments")}><ArrowLeft size={15} /><span className="customer-back-text">{tu("Back to my shipments")}</span></Link>
                    <h1>{tu("All packages")}</h1>
                    <p>{tu("Every package in your account, with the journey each one has made.")}</p>
                </div>
                <button type="button" className="btn btn-primary" onClick={() => setPreAlertOpen(true)}>
                    <PackagePlus size={17} />{tu("Pre-alert a list")}
                </button>
            </div>

            {/* What the last paste did, line by line. A one-line toast cannot
                tell an importer which of forty numbers was refused and why. */}
            {report && (
                <section className="customer-report-card" role="status">
                    <div className="customer-report-head">
                        <strong>{report.message}</strong>
                        {report.rejected?.length > 0 && <span>{report.rejected.length} {tu("not added")}</span>}
                    </div>
                    {report.accepted?.length > 0 && (
                        <ul className="customer-report-list accepted">
                            {report.accepted.map((item, index) => (
                                <li key={`ok-${index}`}>
                                    <Check size={14} aria-hidden="true" />
                                    <strong>{item.number}</strong>
                                    <span>{item.state === 'claimed' ? tu("we already had this carton — now yours") : item.state === 'already_mine' ? tu("already in your account") : `${tu("added as")} ${item.reference}`}</span>
                                </li>
                            ))}
                        </ul>
                    )}
                    {report.rejected?.length > 0 && (
                        <ul className="customer-report-list rejected">
                            {report.rejected.map((item, index) => (
                                <li key={`no-${index}`}>
                                    <X size={14} aria-hidden="true" />
                                    <strong>{item.number}</strong>
                                    <span>{item.reason}</span>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            )}

            <section className="customer-packages-card">
                {/* Active / Archive: collected cargo is history, and mixing it
                    with what is still coming is what made the old list hard to
                    read for an importer who has been shipping for years. */}
                <div className="customer-view-tabs" role="tablist" aria-label={tu("Which packages")}>
                    <button type="button" role="tab" aria-selected={view === 'active'} className={view === 'active' ? 'active' : ''} onClick={() => applyFilters({ view: 'active' })}>
                        {tu("On the way")}<span>{facets.active}</span>
                    </button>
                    <button type="button" role="tab" aria-selected={view === 'archive'} className={view === 'archive' ? 'active' : ''} onClick={() => applyFilters({ view: 'archive' })}>
                        {tu("Collected")}<span>{facets.archive}</span>
                    </button>
                </div>

                <div className="customer-filter-bar">
                    <label className="customer-package-search">
                        <Search size={15} />
                        <input
                            type="search"
                            value={query}
                            onChange={event => setQuery(event.target.value)}
                            placeholder={tu("Tracking number, reference or goods")}
                            aria-label={tu("Search all your packages")}
                        />
                        {query && <button type="button" aria-label={tu("Clear search")} onClick={() => setQuery('')}><X size={15} /></button>}
                    </label>

                    <div className="customer-filter-row">
                        {view === 'active' && (
                            <label>
                                <span>{tu("Stage")}</span>
                                <select value={filters.status || ''} onChange={event => applyFilters({ status: event.target.value })}>
                                    <option value="">{tu("Any stage")}</option>
                                    {PACKAGE_FILTERS.filter(([key]) => key !== 'all').map(([key, label]) => (
                                        <option key={key} value={key}>{tu(label)}</option>
                                    ))}
                                </select>
                            </label>
                        )}
                        {facets.companies.length > 1 && (
                            <label>
                                <span>{tu("Company")}</span>
                                <select value={filters.company || ''} onChange={event => applyFilters({ company: event.target.value })}>
                                    <option value="">{tu("All companies")}</option>
                                    {facets.companies.map(item => <option key={item.company_id} value={item.company_id}>{item.name}</option>)}
                                </select>
                            </label>
                        )}
                        <label>
                            <span>{tu("Registered from")}</span>
                            <input type="date" value={filters.from || ''} onChange={event => applyFilters({ from: event.target.value })} />
                        </label>
                        <label>
                            <span>{tu("to")}</span>
                            <input type="date" value={filters.to || ''} onChange={event => applyFilters({ to: event.target.value })} />
                        </label>
                        {filtersActive && <button type="button" className="customer-filter-clear" onClick={clearFilters}>{tu("Clear filters")}</button>}
                    </div>
                </div>

                <div className="customer-section-head">
                    <div>
                        <h2>{view === 'archive' ? tu("Collected packages") : tu("Your packages")}</h2>
                        <p>
                            {packages.total} {packages.total === 1 ? tu("package") : tu("packages")}
                            {packages.last_page > 1 ? ` · ${tu("page")} ${packages.current_page} ${tu("of")} ${packages.last_page}` : ''}
                            {' · '}{tu("Tap a package for its journey")}
                        </p>
                    </div>
                </div>

                {packages.data.length === 0 ? (
                    <div className="customer-empty">
                        <ClipboardList size={30} />
                        <h3>{filtersActive ? tu("Nothing matches that") : view === 'archive' ? tu("Nothing collected yet") : tu("No packages yet")}</h3>
                        <p>{filtersActive ? tu("Try a different number, stage or date — or clear the filters.") : tu("Register an expected package and it appears here.")}</p>
                        {filtersActive
                            ? <button type="button" className="btn btn-secondary" onClick={clearFilters}>{tu("Clear filters")}</button>
                            : <button type="button" className="btn btn-primary" onClick={() => setPreAlertOpen(true)}><PackagePlus size={16} />{tu("Pre-alert a list")}</button>}
                    </div>
                ) : (
                    <div className="customer-package-list">
                        {packages.data.map(pkg => (
                            <div className="customer-journey-wrap" key={pkg.id}>
                                {/* The same row the dashboard uses, so a
                                    typo in an expected package can still be
                                    fixed here — the button only appears while
                                    the carton is still only expected. */}
                                <CustomerPackageRow
                                    pkg={pkg}
                                    showCompany={facets.companies.length > 1}
                                    onEdit={setEditing}
                                    photosOpen={openPhotos === pkg.id}
                                    onTogglePhotos={() => setOpenPhotos(openPhotos === pkg.id ? null : pkg.id)}
                                    onOpenPhoto={(photo, selected) => setPhotoView({ photo, pkg: selected })}
                                />
                                <button
                                    type="button"
                                    className={`customer-journey-toggle ${expanded === pkg.id ? 'open' : ''}`}
                                    aria-expanded={expanded === pkg.id}
                                    onClick={() => setExpanded(expanded === pkg.id ? null : pkg.id)}
                                >
                                    <ChevronDown size={14} />
                                    {expanded === pkg.id ? tu("Hide where it is") : tu("Where is it?")}
                                </button>
                                {expanded === pkg.id && <JourneyLine pkg={pkg} />}
                            </div>
                        ))}
                    </div>
                )}

                {/* Page through the whole history on a phone: big, separate
                    controls, never 20 page numbers to aim at. */}
                {packages.last_page > 1 && (
                    <div className="customer-pager">
                        <button
                            type="button"
                            className="btn btn-secondary"
                            disabled={packages.current_page <= 1}
                            onClick={() => router.get(route('customer.packages.index'), { ...filters, page: packages.current_page - 1 }, { preserveScroll: true })}
                        >
                            {tu("Previous")}
                        </button>
                        <span>{tu("Page")} {packages.current_page} / {packages.last_page}</span>
                        <button
                            type="button"
                            className="btn btn-secondary"
                            disabled={packages.current_page >= packages.last_page}
                            onClick={() => router.get(route('customer.packages.index'), { ...filters, page: packages.current_page + 1 }, { preserveScroll: true })}
                        >
                            {tu("Next")}
                        </button>
                    </div>
                )}
            </section>

            {preAlertOpen && <PreAlertDialog facets={facets} onClose={() => setPreAlertOpen(false)} />}
            {editing && <EditPackageDialog pkg={editing} onClose={() => setEditing(null)} />}
            {photoView && (
                <div className="carton-lightbox" role="dialog" aria-modal="true" onClick={() => setPhotoView(null)}>
                    <figure onClick={event => event.stopPropagation()}>
                        <img src={photoView.photo.url} alt={tu("Your carton at the warehouse")} />
                        <figcaption>
                            <strong>{photoView.pkg.courier_tracking_number || photoView.pkg.internal_package_id}</strong>
                            <button type="button" className="btn btn-secondary" onClick={() => setPhotoView(null)}>{tu("Close")}</button>
                        </figcaption>
                    </figure>
                </div>
            )}
        </CustomerLayout>
    );
}

/**
 * The journey of one carton, in the order it happened, each stage with the date
 * it reached it. Only what actually happened is shown — a stage the carton has
 * not reached is absent, not empty, because an empty stage reads as a delay.
 */
function JourneyLine({ pkg }) {
    const stages = Array.isArray(pkg.journey) ? pkg.journey : [];
    const when = value => (value ? new Date(value).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' }) : '');

    return (
        <div className="customer-journey">
            <ol>
                {stages.map((step, index) => (
                    <li key={`${step.status}-${index}`} className={index === stages.length - 1 ? 'current' : ''}>
                        <span className="customer-journey-dot" aria-hidden="true" />
                        <div>
                            <strong>{packageStatusLabel(step.status)}</strong>
                            <small>{when(step.at)}{step.location ? ` · ${step.location}` : ''}</small>
                        </div>
                    </li>
                ))}
                {pkg.batch?.estimated_arrival_at && pkg.current_status !== 'ready_for_collection' && pkg.current_status !== 'delivered' && (
                    <li className="expected">
                        <span className="customer-journey-dot" aria-hidden="true" />
                        <div>
                            <strong>{tu("Expected in Ghana")}</strong>
                            <small>{when(pkg.batch.estimated_arrival_at)}</small>
                        </div>
                    </li>
                )}
            </ol>
            {pkg.warehouse_location && (
                <p className="customer-journey-note"><MapPin size={13} />{tu("Storage location")}: <strong>{pkg.warehouse_location}</strong></p>
            )}
        </div>
    );
}

/** Fix a typo on an expected carton, without leaving the list. */
function EditPackageDialog({ pkg, onClose }) {
    const form = useForm({
        courier_tracking_number: pkg.courier_tracking_number || '',
        shipping_method: pkg.shipping_method || 'air',
        description: pkg.description || '',
        expected_quantity: pkg.expected_quantity || 1,
        expected_weight: pkg.expected_weight ?? '',
    });

    useEffect(() => {
        const onKey = event => { if (event.key === 'Escape') onClose(); };
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    }, [onClose]);

    const submit = event => {
        event.preventDefault();
        form.put(route('customer.packages.update', pkg.id), { onSuccess: () => onClose() });
    };

    return (
        <div className="modal-layer">
            <div className="modal-scrim" onClick={onClose} />
            <form className="modal" role="dialog" aria-modal="true" aria-label={tu("Fix package details")} onSubmit={submit}>
                <div className="modal-head">
                    <div>
                        <span className="eyebrow">{pkg.internal_package_id}</span>
                        <h2>{tu("Fix package details")}</h2>
                        <p>{tu("Yours to correct until the warehouse receives the carton — the number, what is in it, how many, how heavy, and how it travels.")}</p>
                    </div>
                    <button type="button" className="icon-btn" aria-label={tu("Close")} onClick={onClose}><X size={20} /></button>
                </div>
                <FormField label={tu("Tracking number")} required error={form.errors.courier_tracking_number}>
                    <input type="text" value={form.data.courier_tracking_number} onChange={event => form.setData('courier_tracking_number', event.target.value)} required />
                </FormField>
                <div className="form-grid">
                    <FormField label={tu("How it travels")} required error={form.errors.shipping_method}>
                        <select value={form.data.shipping_method} onChange={event => form.setData('shipping_method', event.target.value)}>
                            <option value="air">{tu("Air freight")}</option>
                            <option value="sea">{tu("Sea freight")}</option>
                        </select>
                    </FormField>
                    <FormField label={tu("Cartons")} error={form.errors.expected_quantity}>
                        <input type="number" min="1" value={form.data.expected_quantity} onChange={event => form.setData('expected_quantity', event.target.value)} />
                    </FormField>
                    <FormField label={tu("Weight kg")} error={form.errors.expected_weight} hint={tu("Your estimate — the warehouse weighs it when it lands.")}>
                        <input type="number" step="0.01" min="0" inputMode="decimal" value={form.data.expected_weight} onChange={event => form.setData('expected_weight', event.target.value)} />
                    </FormField>
                </div>
                <FormField label={tu("What is in them")} error={form.errors.description}>
                    <input type="text" value={form.data.description} onChange={event => form.setData('description', event.target.value)} />
                </FormField>
                <div className="modal-footer">
                    <button type="button" className="btn btn-secondary" onClick={onClose}>{tu("Cancel")}</button>
                    <button type="submit" className="btn btn-primary" disabled={form.processing}>{tu("Save changes")}</button>
                </div>
            </form>
        </div>
    );
}

/**
 * Pre-alert a supplier's list.
 *
 * One number per line — a column pasted straight out of a supplier's sheet
 * works, including a comma-separated one. The server answers every line, and
 * the answer comes back as the report at the top of the list, so nothing is
 * silently dropped.
 */
const AIR = 'air';
const SEA = 'sea';

/**
 * One line of the paste as one row of the table.
 *
 * The importer's list arrives in whatever shape their supplier sent it: a bare
 * column of numbers, or a spreadsheet row per carton with the item, the count
 * and the weight beside the number. So the first token is the tracking number
 * and the rest is read by what it LOOKS like — a whole number is a carton count,
 * a decimal (or something ending in "kg") is a weight, "air"/"sea" is how it
 * travels, and anything else is the item. The importer sees the reading in the
 * table and can put every cell right before anything is submitted, so a wrong
 * guess costs a correction, not a wrong record.
 */
function readRow(line, fallbackMethod) {
    const parts = line.split(/[\t,;|]+/).map(part => part.trim()).filter(Boolean);
    const number = (parts.shift() || '').replace(/\s+/g, '').toUpperCase();

    const row = { number, description: '', expected_quantity: '', expected_weight: '', shipping_method: fallbackMethod };
    const words = [];

    parts.forEach(part => {
        const lower = part.toLowerCase();

        if (lower === 'air' || lower === 'air freight') { row.shipping_method = AIR; return; }
        if (lower === 'sea' || lower === 'sea freight') { row.shipping_method = SEA; return; }

        const kilos = /^([0-9]+(?:\.[0-9]+)?)\s*(kg|kgs|kilo|kilos)$/i.exec(part);
        if (kilos) { row.expected_weight = kilos[1]; return; }

        if (/^[0-9]+$/.test(part) && Number(part) >= 1 && Number(part) <= 9999) { row.expected_quantity = part; return; }

        if (/^[0-9]+(?:\.[0-9]+)$/.test(part)) { row.expected_weight = part; return; }

        words.push(part);
    });

    row.description = words.join(' ').trim();

    return row;
}

function PreAlertDialog({ facets, onClose }) {
    const form = useForm({
        customer_id: facets.companies[0]?.customer_id || '',
        shipping_method: 'air',
        numbers: '',
        description: '',
        expected_quantity: 1,
        rows: '',
    });

    /* What the importer has typed against each number. Keyed by the number, not
       by position, so correcting the paste box does not throw away the details
       already entered on the lines that did not change. */
    const [typed, setTyped] = useState({});

    useEffect(() => {
        const onKey = event => { if (event.key === 'Escape') onClose(); };
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    }, [onClose]);

    const lines = form.data.numbers.split(/[\r\n]+/).map(line => line.trim()).filter(Boolean);

    const rows = useMemo(() => {
        const seen = new Set();

        return lines
            .map(line => readRow(line, form.data.shipping_method))
            .filter(row => row.number !== '')
            .filter(row => (seen.has(row.number) ? false : seen.add(row.number)))
            .map(row => ({ ...row, ...(typed[row.number] || {}) }));
    }, [form.data.numbers, form.data.shipping_method, typed]);

    const setCell = (number, key, value) => setTyped(previous => ({ ...previous, [number]: { ...(previous[number] || {}), [key]: value } }));

    /* Forty lines do not want forty taps to say "all of it flies". */
    const setAllMethods = method => setTyped(previous => {
        const next = { ...previous };
        rows.forEach(row => { next[row.number] = { ...(next[row.number] || {}), shipping_method: method }; });
        return next;
    });

    /* Removing a line removes it from the box, which is the list. */
    const removeRow = number => {
        const kept = lines.filter(line => readRow(line, AIR).number !== number);
        form.setData('numbers', kept.join('\n'));
        setTyped(previous => { const next = { ...previous }; delete next[number]; return next; });
    };

    const submit = event => {
        event.preventDefault();
        /* The table is what the importer checked; the box stays the list of
           numbers, so the server's own reading, dedupe and reporting are
           untouched, and a client that sends only numbers still works. */
        form.transform(data => ({
            ...data,
            rows: JSON.stringify(rows.map(row => ({
                number: row.number,
                description: row.description,
                expected_quantity: row.expected_quantity,
                expected_weight: row.expected_weight,
                shipping_method: row.shipping_method,
            }))),
        }));
        form.post(route('customer.packages.bulk'), {
            onSuccess: () => onClose(),
        });
    };

    return (
        <div className="modal-layer">
            <div className="modal-scrim" onClick={onClose} />
            <form className="modal prealert-modal" role="dialog" aria-modal="true" aria-label={tu("Pre-alert a list")} onSubmit={submit}>
                <div className="modal-head">
                    <div>
                        
                        <h2>{tu("Pre-alert a list")}</h2>
                        <p>{tu("Paste one tracking number per line.")}</p>
                    </div>
                    <button type="button" className="icon-btn" aria-label={tu("Close")} onClick={onClose}><X size={20} /></button>
                </div>

                <FormField className="prealert-field" label={tu("Tracking numbers")} required error={form.errors.numbers} hint={tu("One per line. Columns from a sheet work too — item, cartons, weight, air or sea.")}>
                    <textarea
                        rows={rows.length > 0 ? 4 : 7}
                        value={form.data.numbers}
                        onChange={event => form.setData('numbers', event.target.value)}
                        placeholder={'YT893472501CN\n435322492298732\n1Z999AA10123456784'}
                        required
                    />
                </FormField>

                <div className="form-grid">
                    <FormField label={tu("Shipping company")} required error={form.errors.customer_id}>
                        <select value={form.data.customer_id} onChange={event => form.setData('customer_id', event.target.value)}>
                            {facets.companies.map(item => <option key={item.customer_id} value={item.customer_id}>{item.name}</option>)}
                        </select>
                    </FormField>
                    <FormField label={tu("How it travels")} required error={form.errors.shipping_method} hint={tu("The default for every line below — change any line on its own.")}>
                        <select value={form.data.shipping_method} onChange={event => form.setData('shipping_method', event.target.value)}>
                            <option value="air">{tu("Air freight")}</option>
                            <option value="sea">{tu("Sea freight")}</option>
                        </select>
                    </FormField>
                </div>

                {rows.length > 0 && (
                    <div className="prealert-rows" data-prealert-rows>
                        <div className="prealert-rows-head">
                            <div>
                                <strong>{rows.length} {rows.length === 1 ? tu("carton") : tu("cartons")}</strong>
                                <span>{tu("Say what is in each one. The warehouse matches your list against the cargo.")}</span>
                            </div>
                            <div className="prealert-rows-all">
                                <button type="button" className="text-button" onClick={() => setAllMethods(AIR)}>{tu("All by air")}</button>
                                <button type="button" className="text-button" onClick={() => setAllMethods(SEA)}>{tu("All by sea")}</button>
                            </div>
                        </div>

                        <div className="prealert-row prealert-row-head" aria-hidden="true">
                            <span>{tu("Tracking number")}</span>
                            <span>{tu("What is in it")}</span>
                            <span>{tu("Cartons")}</span>
                            <span>{tu("Weight kg")}</span>
                            <span>{tu("Travels by")}</span>
                            <span />
                        </div>

                        {rows.map(row => (
                            <div className="prealert-row" key={row.number} data-prealert-row data-number={row.number}>
                                <label className="prealert-cell prealert-cell-number">
                                    <span>{tu("Tracking number")}</span>
                                    <code>{row.number}</code>
                                </label>
                                <label className="prealert-cell">
                                    <span>{tu("What is in it")}</span>
                                    <input
                                        type="text"
                                        value={row.description}
                                        onChange={event => setCell(row.number, 'description', event.target.value)}
                                        placeholder={tu("e.g. shoes, 2 pairs")}
                                        data-cell="description"
                                    />
                                </label>
                                <label className="prealert-cell prealert-cell-figure">
                                    <span>{tu("Cartons")}</span>
                                    <input
                                        type="number"
                                        min="1"
                                        max="9999"
                                        inputMode="numeric"
                                        value={row.expected_quantity}
                                        onChange={event => setCell(row.number, 'expected_quantity', event.target.value)}
                                        placeholder="1"
                                        data-cell="expected_quantity"
                                    />
                                </label>
                                <label className="prealert-cell prealert-cell-figure">
                                    <span>{tu("Weight kg")}</span>
                                    <input
                                        type="number"
                                        step="0.01"
                                        min="0"
                                        inputMode="decimal"
                                        value={row.expected_weight}
                                        onChange={event => setCell(row.number, 'expected_weight', event.target.value)}
                                        placeholder="—"
                                        data-cell="expected_weight"
                                    />
                                </label>
                                <label className="prealert-cell">
                                    <span>{tu("Travels by")}</span>
                                    <select
                                        value={row.shipping_method}
                                        onChange={event => setCell(row.number, 'shipping_method', event.target.value)}
                                        data-cell="shipping_method"
                                    >
                                        <option value="air">{tu("Air")}</option>
                                        <option value="sea">{tu("Sea")}</option>
                                    </select>
                                </label>
                                <button type="button" className="prealert-remove" onClick={() => removeRow(row.number)} aria-label={tu("Remove this line")} data-remove-row>
                                    <Trash2 size={15} />
                                </button>
                            </div>
                        ))}

                        <p className="prealert-rows-note">
                            {tu("Anything you leave blank is fine — register the number now and add the details later, until the warehouse receives the carton.")}
                        </p>
                    </div>
                )}

                <div className="modal-footer">
                    <button type="button" className="btn btn-secondary" onClick={onClose}>{tu("Cancel")}</button>
                    <button type="submit" className="btn btn-primary" disabled={form.processing || rows.length === 0}>
                        <Send size={16} />{rows.length > 1 ? `${tu("Add")} ${rows.length} ${tu("packages")}` : tu("Add package")}
                    </button>
                </div>
            </form>
        </div>
    );
}
