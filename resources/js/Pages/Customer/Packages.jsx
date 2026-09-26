import CustomerLayout from '@/Layouts/CustomerLayout';
import CustomerPackageRow from '@/Components/CustomerPackageRow';
import FormField from '@/Components/FormField';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, Check, ChevronDown, ClipboardList, MapPin, PackagePlus, Search, Send, X } from 'lucide-react';
import { packageStatusLabel } from '@/Components/ProductUI';
import { tu } from '@/Hooks/useI18n';
import { PACKAGE_FILTERS } from '@/lib/packageList';
import { useEffect, useRef, useState } from 'react';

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
                    <Link className="customer-back" href={route('customer.dashboard')}><ArrowLeft size={15} />{tu("Back to my shipments")}</Link>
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
                                <CustomerPackageRow pkg={pkg} showCompany={facets.companies.length > 1} onEdit={setEditing} />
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
                        <p>{tu("Only expected packages can be edited — this corrects the number the warehouse will scan.")}</p>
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
function PreAlertDialog({ facets, onClose }) {
    const form = useForm({
        customer_id: facets.companies[0]?.customer_id || '',
        shipping_method: 'air',
        numbers: '',
        description: '',
        expected_quantity: 1,
    });

    useEffect(() => {
        const onKey = event => { if (event.key === 'Escape') onClose(); };
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    }, [onClose]);

    const lines = form.data.numbers.split(/[\r\n,;\t]+/).map(line => line.trim()).filter(Boolean);

    const submit = event => {
        event.preventDefault();
        form.post(route('customer.packages.bulk'), {
            onSuccess: () => onClose(),
        });
    };

    return (
        <div className="modal-layer">
            <div className="modal-scrim" onClick={onClose} />
            <form className="modal" role="dialog" aria-modal="true" aria-label={tu("Pre-alert a list")} onSubmit={submit}>
                <div className="modal-head">
                    <div>
                        <span className="eyebrow">{lines.length} {tu("number(s) pasted")}</span>
                        <h2>{tu("Pre-alert a list")}</h2>
                        <p>{tu("Paste the tracking numbers your supplier gave you — one per line. We answer every one of them.")}</p>
                    </div>
                    <button type="button" className="icon-btn" aria-label={tu("Close")} onClick={onClose}><X size={20} /></button>
                </div>

                <FormField label={tu("Tracking numbers")} required error={form.errors.numbers} hint={tu("One per line. Up to 200 at a time.")}>
                    <textarea
                        rows={7}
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
                    <FormField label={tu("How it travels")} required error={form.errors.shipping_method}>
                        <select value={form.data.shipping_method} onChange={event => form.setData('shipping_method', event.target.value)}>
                            <option value="air">{tu("Air freight")}</option>
                            <option value="sea">{tu("Sea freight")}</option>
                        </select>
                    </FormField>
                    <FormField label={tu("What is in them")} error={form.errors.description} hint={tu("Optional — helps the warehouse match them.")}>
                        <input type="text" value={form.data.description} onChange={event => form.setData('description', event.target.value)} />
                    </FormField>
                    <FormField label={tu("Cartons each")} error={form.errors.expected_quantity} hint={tu("One record can hold several cartons.")}>
                        <input type="number" min="1" max="9999" value={form.data.expected_quantity} onChange={event => form.setData('expected_quantity', event.target.value)} />
                    </FormField>
                </div>

                <div className="modal-footer">
                    <button type="button" className="btn btn-secondary" onClick={onClose}>{tu("Cancel")}</button>
                    <button type="submit" className="btn btn-primary" disabled={form.processing || lines.length === 0}>
                        <Send size={16} />{lines.length > 1 ? `${tu("Add")} ${lines.length} ${tu("packages")}` : tu("Add package")}
                    </button>
                </div>
            </form>
        </div>
    );
}
