import OperationsLayout from '@/Layouts/OperationsLayout';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Boxes, Download, Filter, Link2, MoreHorizontal, MoreVertical, Pencil, Plane, Plus, Printer, Search, SlidersHorizontal, UserCheck, X } from 'lucide-react';
import { Avatar, MethodBadge, PackageStatusBadge, packageStatusLabel, PageHeading, StatusBadge } from '@/Components/ProductUI';
import FormField from '@/Components/FormField';
import ImporterPicker from '@/Components/ImporterPicker';
import React, { useEffect, useState } from 'react';

const PACKAGE_STATUSES = [
    'package_expected', 'received_verified_china', 'loaded_for_shipment', 'departed_china',
    'in_transit', 'arrived_ghana', 'customs_clearance', 'ready_for_collection', 'delivered',
];
const EXCEPTION_STATUSES = ['unidentified_package', 'discrepancy_reported', 'damaged_package'];
const BULK_STATUS_OPTIONS = [
    ['received_verified_china', 'Received'],
    ['loaded_for_shipment', 'Loaded'],
    ['departed_china', 'Departed China'],
    ['in_transit', 'In transit / shipped'],
    ['arrived_ghana', 'Arrived Ghana'],
    ['customs_clearance', 'Customs clearance'],
    ['ready_for_collection', 'Ready for collection'],
    /* "Collected" is the screen's word for the delivered status: the goods
       have left the counter. The database keeps `delivered`. */
    ['delivered', 'Collected'],
];
const CHINA_BULK_STATUSES = new Set(['received_verified_china', 'loaded_for_shipment', 'departed_china', 'in_transit']);

const dateOnly = value => (value ? new Date(value).toLocaleDateString() : '—');

export default function Index({ packages, filters, awaitingOwner = 0, tabCounts = {}, customers = [], batches = [] }) {
    const { auth, errors = {} } = usePage().props;
    const role = auth.user?.role;
    const canManage = role === 'company_admin' || role === 'china_warehouse';
    const [search, setSearch] = useState(filters.search || '');
    const [menuId, setMenuId] = useState(null);
    const [openCards, setOpenCards] = useState([]);
    const toggleCard = id => setOpenCards(list => (list.includes(id) ? list.filter(x => x !== id) : [...list, id]));
    const [menuPos, setMenuPos] = useState({ x: 0, y: 0 });
    const [assignFor, setAssignFor] = useState(null);
    const [detailsFor, setDetailsFor] = useState(null);
    // The selection survives a trip to a package and back: it is kept in
    // sessionStorage and restored on load. It is cleared only by the Clear
    // buttons, by a completed bulk action, or when the tab closes.
    const SELECTED_KEY = 'packages.selectedIds';
    const [selected, setSelected] = useState(() => {
        try {
            const saved = JSON.parse(sessionStorage.getItem(SELECTED_KEY) || '[]');
            return Array.isArray(saved) ? saved : [];
        } catch (error) {
            return [];
        }
    });
    useEffect(() => {
        try {
            if (selected.length) sessionStorage.setItem(SELECTED_KEY, JSON.stringify(selected));
            else sessionStorage.removeItem(SELECTED_KEY);
        } catch (error) {
            // Storage unavailable: the selection still works for this page view.
        }
    }, [selected]);
    const [bulkStatus, setBulkStatus] = useState('loaded_for_shipment');
    /* Collection records WHO took the goods, because the proof of delivery
       prints it. The fields only exist for the "Collected" option — every
       other status has nobody at the counter. */
    const [collector, setCollector] = useState({ name: '', phone: '', relation: '' });
    const [bulkBatch, setBulkBatch] = useState('');
    const [bulkCustomer, setBulkCustomer] = useState('');
    const [newShipment, setNewShipment] = useState(false);
    const [allMatching, setAllMatching] = useState(false);
    const lastIndex = React.useRef(null);
    const [copied, setCopied] = useState(null);
    // Mobile only: which bottom sheet is open, the More menu, and the draft filter values.
    const [sheet, setSheet] = useState(null);
    const [menuOpen, setMenuOpen] = useState(false);
    const [draft, setDraft] = useState({});
    const [batchPick, setBatchPick] = useState('');

    // Close the row menu on any outside click / escape.
    useEffect(() => {
        const close = () => setMenuId(null);
        const key = event => { if (event.key === 'Escape') setMenuId(null); };
        window.addEventListener('click', close);
        window.addEventListener('keydown', key);
        return () => { window.removeEventListener('click', close); window.removeEventListener('keydown', key); };
    }, []);

    const submit = event => { event.preventDefault(); router.get(route('packages.index'), { ...filters, search }, { preserveState: true, replace: true }); };

    const openMenu = (event, id) => {
        event.preventDefault(); event.stopPropagation();
        setMenuPos({
            x: Math.min(event.clientX, window.innerWidth - 230),
            y: Math.min(event.clientY + 4, window.innerHeight - 280),
        });
        setMenuId(current => current === id ? null : id);
    };

    const copyLink = pkg => {
        const url = `${route('tracking.home').replace(/\/$/, '')}/?q=${encodeURIComponent(pkg.courier_tracking_number || pkg.internal_package_id)}`;
        const done = () => { setCopied(pkg.id); setTimeout(() => setCopied(null), 1600); setMenuId(null); };
        if (navigator.clipboard?.writeText) navigator.clipboard.writeText(url).then(done).catch(done);
        else done();
    };

    const idsOnPage = packages.data.map(pkg => pkg.id);
    const allOnPage = idsOnPage.length > 0 && idsOnPage.every(id => selected.includes(id));
    const toggle = (id, index, shiftKey) => {
        if (shiftKey && lastIndex.current !== null) {
            const [a, b] = [lastIndex.current, index].sort((x, y) => x - y);
            const range = idsOnPage.slice(a, b + 1);
            setSelected(current => [...new Set([...current, ...range])]);
        } else {
            setSelected(current => current.includes(id) ? current.filter(x => x !== id) : [...current, id]);
        }
        lastIndex.current = index;
        setAllMatching(false);
    };
    const toggleAll = () => setSelected(allOnPage ? selected.filter(id => !idsOnPage.includes(id)) : [...new Set([...selected, ...idsOnPage])]);
    const runBulk = (action, extra = {}) => {
        const payload = allMatching
            ? { all_matching: true, f_search: filters.search || '', f_status: filters.status || '', f_method: filters.method || '', f_awaiting: filters.awaiting_owner ? 1 : 0, action, ...extra }
            : { ids: selected, action, ...extra };
        router.post(route('packages.bulk'), payload, { onSuccess: () => { setSelected([]); setAllMatching(false); } });
    };
    const selectedCount = allMatching ? packages.total : selected.length;
    const collecting = bulkStatus === 'delivered';
    const collectorMissing = collecting && (!collector.name.trim() || !collector.phone.trim());
    const applyStatus = () => runBulk('status', collecting
        ? { status: bulkStatus, collected_by_name: collector.name, collected_by_phone: collector.phone, collected_by_relation: collector.relation }
        : { status: bulkStatus });
    const exportUrl = route('packages.export', {
        search: filters.search || undefined,
        status: filters.status || undefined,
        method: filters.method || undefined,
        awaiting_owner: filters.awaiting_owner ? 1 : undefined,
        from: filters.from || undefined,
        to: filters.to || undefined,
    });
    const activeFilterCount = [filters.status, filters.method, filters.from, filters.to, filters.awaiting_owner].filter(Boolean).length;
    const openFilters = () => {
        setDraft({ status: filters.status || '', method: filters.method || '', from: filters.from || '', to: filters.to || '', awaiting: !!filters.awaiting_owner });
        setSheet('filters');
    };
    const applyFilters = () => {
        router.get(route('packages.index'), {
            search: filters.search || undefined,
            status: draft.status || undefined,
            method: draft.method || undefined,
            from: draft.from || undefined,
            to: draft.to || undefined,
            awaiting_owner: draft.awaiting ? 1 : undefined,
        }, { preserveState: true, replace: true, onSuccess: () => setSheet(null) });
    };
    const assignBatch = () => {
        setSheet(null);
        runBulk('assign_batch', { shipment_batch_id: batchPick });
        setBatchPick('');
    };
    // One carton label per ticked package, on a single printable sheet.
    const printLabels = () => {
        const query = selected.map(id => `ids[]=${id}`).join('&');
        window.open(`${route('documents.packages-labels')}?${query}`, '_blank', 'noopener');
    };

    return (
        <OperationsLayout>
            <Head title={tu("Packages")} />
            <style>{`
                .pk-mobile-bar, .pk-float-bar, .pk-sheet-layer { display: none; }
                .list-tabs.pk-desktop-tools, .filter-bar.pk-desktop-tools, .active-filter-line.pk-desktop-tools { display: none !important; }
                @media (max-width: 680px) {
                    .pk-desktop-tools { display: none !important; }
                }
                @media (min-width: 0px) {
                    /* The list panel clips its content (overflow: hidden). A sticky bar inside a clipping
                       panel pins to the panel, not the screen, and it covered the first card. */
                    .list-panel { overflow: visible; min-width: 0; max-width: 100%; }
                    .pk-mobile-bar { display: flex; gap: 8px; align-items: center; padding: 12px 14px; background: #fff; border-bottom: 1px solid var(--line, #E4DDD1); position: sticky; top: 64px; z-index: 20; }
                    .pk-m-search { flex: 1; min-width: 0; display: flex; align-items: center; gap: 8px; height: 44px; padding: 0 12px; border: 1px solid #DCD4C6; border-radius: 10px; background: #FAF8F4; }
                    .pk-m-search input { flex: 1; min-width: 0; height: 100%; border: 0; background: transparent; font-size: 16px; }
                    .pk-m-search input:focus { outline: 0; }
                    .pk-icon-btn { position: relative; width: 44px; height: 44px; flex: 0 0 44px; display: inline-flex; align-items: center; justify-content: center; border: 1px solid #DCD4C6; border-radius: 10px; background: #fff; color: #16212A; cursor: pointer; }
                    .pk-badge { position: absolute; top: -6px; right: -6px; min-width: 18px; height: 18px; padding: 0 4px; border-radius: 9px; background: #16324F; color: #fff; font-size: 11px; display: inline-flex; align-items: center; justify-content: center; }
                    .pk-m-menu { position: absolute; right: 0; top: 50px; z-index: 60; min-width: 190px; padding: 6px; background: #fff; border: 1px solid #DCD4C6; border-radius: 10px; box-shadow: 0 10px 24px rgba(0,0,0,.14); }
                    .pk-m-menu a { display: flex; align-items: center; gap: 8px; padding: 12px; border-radius: 8px; color: #16212A; font-size: 15px; text-decoration: none; }
                    .pk-m-menu a:active { background: #F3F6FA; }

                    .pk-card { display: grid; grid-template-columns: 1fr auto; gap: 10px; align-items: start; padding: 12px 14px; background: #fff; border: 1px solid #E4DDD1; border-radius: 10px; }
                    .pk-card.is-selected { border-color: #16324F; box-shadow: inset 3px 0 0 #16324F; }
                    .pk-card-body { min-width: 0; }
                    .pk-line1 { display: flex; justify-content: space-between; align-items: flex-start; gap: 8px; }
                    .pk-track { font-size: 17px; font-weight: 700; line-height: 1.25; color: #16212A; overflow-wrap: anywhere; min-width: 0; }
                    .pk-line2 { margin-top: 6px; font-size: 14px; line-height: 1.35; color: #3E464E; overflow-wrap: anywhere; }
                    .pk-line3 { margin-top: 4px; font-size: 13px; color: #6F767D; }
                    .pk-check { width: 24px; height: 24px; margin-top: 2px; accent-color: #16324F; }
                    .pk-expand { margin-top: 8px; min-height: 36px; padding: 0 10px; border: 1px solid #DCD4C6; border-radius: 8px; background: #fff; color: #16324F; font-size: 13px; font-weight: 600; }
                    .pk-details { margin: 10px 0 0; padding-top: 10px; border-top: 1px solid #EEE8DC; display: grid; grid-template-columns: 1fr 1fr; gap: 8px 12px; font-size: 13px; }
                    .pk-details dt { color: #6F767D; font-size: 12px; }
                    .pk-details dd { margin: 0; color: #16212A; overflow-wrap: anywhere; }

                    .pk-float-bar { display: flex; flex-wrap: wrap; position: fixed; left: 10px; right: 10px; bottom: calc(env(safe-area-inset-bottom, 0px) + 82px); z-index: 50; align-items: center; gap: 8px; padding: 10px 10px 10px 14px; background: #16212A; color: #fff; border-radius: 12px; box-shadow: 0 8px 24px rgba(0,0,0,.28); }
                    .pk-float-bar > strong { flex: 1 1 auto; font-size: 14px; white-space: nowrap; }
                    .pk-float-btn { flex: 1 1 calc(50% - 4px); min-width: 0; display: inline-flex; align-items: center; justify-content: center; gap: 6px; height: 42px; padding: 0 8px; border-radius: 8px; border: 1px solid rgba(255,255,255,.3); background: transparent; color: #fff; font-size: 14px; font-weight: 600; white-space: nowrap; }
                    .pk-float-btn.primary { background: #fff; color: #16212A; border-color: #fff; }
                    .pk-float-btn:disabled { opacity: .45; } .pk-float-btn.pk-float-icon { flex: 0 0 42px; width: 42px; padding: 0; }
                    .pk-float-x { flex: 0 0 36px; width: 36px; height: 36px; border: 0; background: transparent; color: #fff; display: inline-flex; align-items: center; justify-content: center; }

                    .pk-sheet-layer { display: block; position: fixed; inset: 0; z-index: 70; }
                    .pk-scrim { position: absolute; inset: 0; background: rgba(22,33,42,.45); }
                    .pk-sheet { position: absolute; left: 0; right: 0; bottom: 0; max-height: 85vh; overflow: auto; padding: 16px 16px calc(env(safe-area-inset-bottom, 0px) + 16px); background: #fff; border-radius: 16px 16px 0 0; box-shadow: 0 -10px 30px rgba(0,0,0,.2); }
                    .pk-sheet-head { display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; }
                    .pk-sheet-head h2 { font-size: 18px; margin: 0; }
                    .pk-sheet-note { font-size: 14px; color: #6F767D; margin: 0 0 12px; }
                    .pk-field { display: flex; flex-direction: column; gap: 6px; margin-bottom: 12px; font-size: 14px; font-weight: 600; color: #16212A; }
                    .pk-field select, .pk-field input { height: 46px; padding: 0 12px; border: 1px solid #DCD4C6; border-radius: 8px; background: #fff; font-size: 16px; font-weight: 500; }
                    .pk-field-row { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 10px; }
                    .pk-field { min-width: 0; }
                    .pk-field input[type=date] { width: 100%; min-width: 0; }
                    .pk-check-line { display: flex; align-items: center; gap: 10px; min-height: 44px; font-size: 15px; font-weight: 600; color: #16212A; }
                    .pk-check-line input { width: 20px; height: 20px; accent-color: #16324F; }
                    .pk-batch-item { display: flex; justify-content: space-between; align-items: center; width: 100%; min-height: 50px; padding: 0 14px; margin-bottom: 8px; border: 1px solid #DCD4C6; border-radius: 10px; background: #fff; font-size: 15px; font-weight: 600; color: #16212A; text-align: left; }
                    .pk-batch-item.on { border-color: #16324F; background: #F3F6FA; box-shadow: inset 0 0 0 1px #16324F; }
                    .pk-sheet-foot { display: flex; justify-content: flex-end; gap: 10px; margin-top: 14px; flex-wrap: wrap; }
                }
                .mobile-card-list { gap: 12px; }
                .pk-card { border-radius: 16px; position: relative; cursor: pointer; display: flex; flex-direction: column; gap: 6px; padding: 12px 14px; }
                .pk-card:hover { border-color: #C9D3E0; }
                @media (min-width: 681px) {
                    .table-wrap:has(.mobile-card-list) .data-table, .table-wrap:has(+ .mobile-card-list) .data-table { display: none !important; }
                    .mobile-card-list { display: grid !important; grid-template-columns: repeat(2, minmax(0, 1fr)); }
                }
                @media (min-width: 1024px) {
                    .mobile-card-list { grid-template-columns: repeat(3, minmax(0, 1fr)); }
                }
                @media (min-width: 1440px) {
                    .mobile-card-list { grid-template-columns: repeat(4, minmax(0, 1fr)); }
                }
                .pk-top { display: flex; align-items: center; gap: 8px; min-width: 0; }
                .pk-top .pk-check { flex: 0 0 22px; width: 22px; height: 22px; margin: 0; accent-color: #16324F; }
                .pk-top .pk-track { flex: 1 1 auto; min-width: 0; font-size: 16px; line-height: 1.25; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
                .pk-status-small { flex: 0 1 auto; min-width: 0; max-width: 55%; overflow: hidden; display: flex; }
                .pk-status-small .status { max-width: 100%; white-space: normal; line-height: 1.2; text-align: left; }
                .pk-top .pk-menu-btn { flex-shrink: 0; }
                .pk-top .pk-track { flex: 1 1 0; width: 0; min-width: 0; }
                .pk-card, .pk-top { min-width: 0; width: 100%; box-sizing: border-box; }
                .pk-menu-btn { flex: 0 0 34px; width: 34px; height: 34px; display: inline-flex; align-items: center; justify-content: center; border: 1px solid #DCD4C6; border-radius: 8px; background: #fff; color: #16212A; }
                .pk-card .pk-line2, .pk-card .pk-line3 { margin: 0; }
                .pk-card .pk-line3 { font-size: 13px; }
                .pk-card .pk-expand, .pk-card .pk-details { display: none; }
                @media (min-width: 681px) {
                    .pk-float-bar { left: 50%; right: auto; bottom: 16px; transform: translateX(-50%); width: min(560px, calc(100% - 32px)); border-radius: 16px; box-shadow: 0 12px 28px rgba(15,23,42,.25); }
                }
                @media (max-width: 680px) {
                    .mobile-card-list { gap: 6px; min-width: 0; width: 100%; max-width: 100%; overflow: hidden; }
                    /* Card: two rows. Row 1 = checkbox, tracking, status, menu. Row 2 = importer, mark, weight, date on one line. */
                    .pk-card { display: block; min-width: 0; width: 100%; max-width: 100%; padding: 8px 12px; gap: 0; overflow: hidden; white-space: nowrap; text-overflow: ellipsis; }
                    .pk-top { display: flex; flex-wrap: nowrap; align-items: center; gap: 6px; min-width: 0; }
                    .pk-top .pk-check { flex: 0 0 18px; width: 18px; height: 18px; }
                    .pk-top .pk-track { flex: 1 1 auto; min-width: 0; width: auto; font-size: 15px; line-height: 1.25; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
                    .pk-status-small { flex: 0 0 auto; max-width: 50%; overflow: hidden; }
                    .pk-status-small .status { padding: 2px 6px; font-size: 10px; line-height: 1.3; }
                    .pk-top .pk-menu-btn { flex: 0 0 26px; width: 26px; height: 26px; }
                    .pk-card .pk-line2 { display: inline; margin: 2px 0 0; font-size: 12.5px; color: #3E464E; }
                    .pk-card .pk-line3 { display: inline; margin: 0; font-size: 12.5px; color: #6F767D; }
                    .pk-card .pk-line3::before { content: ' • '; }
                }
                /* Floating action bar: one thin horizontal row, light toolbar, clear of the bottom nav. */
                .pk-float-bar { display: flex; flex-wrap: nowrap; align-items: center; gap: 6px; padding: 6px; background: #fff; color: #16212A; border: 1px solid #DCD4C6; border-radius: 12px; box-shadow: 0 6px 16px rgba(15, 23, 42, .18); bottom: calc(env(safe-area-inset-bottom, 0px) + 96px); }
                .pk-float-bar > strong { flex: 0 0 auto; font-size: 13px; padding: 0 6px; color: #16212A; white-space: nowrap; }
                .pk-float-btn { flex: 1 1 0; min-width: 0; height: 36px; padding: 0 8px; gap: 4px; font-size: 13px; border: 1px solid #16212A; background: #fff; color: #16212A; border-radius: 8px; }
                .pk-float-btn.primary { background: #16212A; color: #fff; border-color: #16212A; } .pk-float-btn.pk-float-icon { flex: 0 0 42px; width: 42px; padding: 0; }
                .pk-float-x { flex: 0 0 32px; width: 32px; height: 32px; color: #16212A; }
            `}</style>
            <PageHeading
                eyebrow={tu("Inventory")}
                title={tu("Packages")}
                description={tu("Search, filter and manage every registered item.")}
                actions={<a className="btn btn-secondary package-export-desktop" href={exportUrl}><Download size={17} />{tu("Export CSV")}</a>}
            />

            <div className="panel list-panel">
                <div className="pk-mobile-bar">
                    <form className="pk-m-search" onSubmit={submit} role="search">
                        <Search size={17} />
                        <input aria-label={tu("Search packages")} value={search} onChange={event => setSearch(event.target.value)} placeholder={tu("Search packages")} />
                    </form>
                    <button type="button" className="pk-icon-btn" aria-label={tu("Filters")} onClick={openFilters}>
                        <SlidersHorizontal size={19} />
                        {activeFilterCount > 0 && <b className="pk-badge">{activeFilterCount}</b>}
                    </button>
                    <div style={{ position: 'relative' }}>
                        <button type="button" className="pk-icon-btn" aria-label={tu("More actions")} aria-expanded={menuOpen} onClick={() => setMenuOpen(value => !value)}>
                            <MoreVertical size={19} />
                        </button>
                        {menuOpen && (
                            <div className="pk-m-menu" onClick={() => setMenuOpen(false)}>
                                <a href={exportUrl}><Download size={15} />{tu("Export CSV")}</a>
                            </div>
                        )}
                    </div>
                </div>

                <div className="list-tabs pk-desktop-tools">
                    <div className="tab-row">
                        <Link className={!filters.status && !filters.awaiting_owner ? 'active' : ''} href={route('packages.index')}>{tu("All packages")}<b>{tabCounts.all ?? 0}</b></Link>
                        <Link className={filters.status === 'package_expected' ? 'active' : ''} href={route('packages.index', { status: 'package_expected' })}>{t('statuses.package_expected', null, 'Expected')}<b>{tabCounts.package_expected ?? 0}</b></Link>
                        <Link className={filters.status === 'received_verified_china' ? 'active' : ''} href={route('packages.index', { status: 'received_verified_china' })}>{t('statuses.received_verified_china', null, 'Received')}<b>{tabCounts.received_verified_china ?? 0}</b></Link>
                        <Link className={filters.status === 'in_transit' ? 'active' : ''} href={route('packages.index', { status: 'in_transit' })}>{t('statuses.in_transit', null, 'In transit')}<b>{tabCounts.in_transit ?? 0}</b></Link>
                        <Link className={filters.status === 'arrived_ghana' ? 'active' : ''} href={route('packages.index', { status: 'arrived_ghana' })}>{t('statuses.arrived_ghana', null, 'Arrived Ghana')}<b>{tabCounts.arrived_ghana ?? 0}</b></Link>
                        <Link className={filters.status === 'delivered' ? 'active' : ''} href={route('packages.index', { status: 'delivered' })}>{packageStatusLabel('delivered')}<b>{tabCounts.delivered ?? 0}</b></Link>
                        <Link className={filters.awaiting_owner ? 'active' : ''} href={route('packages.index', { awaiting_owner: 1 })}>{tu("Lost & Found")}<b>{awaitingOwner}</b></Link>
                    </div>
                    <div className="list-tools">
                        <form className="table-search" onSubmit={submit} role="search"><Search size={17} /><input aria-label={tu("Search packages")} value={search} onChange={event => setSearch(event.target.value)} placeholder={tu("Search packages")} /></form>
                        <a className="btn btn-secondary package-export-mobile" href={exportUrl} aria-label={tu("Export filtered packages as CSV")} title={tu("Export CSV")}><Download size={17} /><span>{tu("Export CSV")}</span></a>
                    </div>
                </div>

                <form className="filter-bar pk-desktop-tools" onSubmit={event => event.preventDefault()}>
                    <select value={filters.status || ''} aria-label={tu("Filter by status")}
                        onChange={event => router.get(route('packages.index'), { ...filters, status: event.target.value || undefined, page: undefined }, { preserveState: true })}>
                        <option value="">{tu("Every status")}</option>
                        {PACKAGE_STATUSES.map(status => <option key={status} value={status}>{packageStatusLabel(status)}</option>)}
                        {EXCEPTION_STATUSES.map(status => <option key={status} value={status}>{t(`statuses.${status}`, null, status.replaceAll('_', ' '))}</option>)}
                    </select>
                    <select value={filters.method || ''} aria-label={tu("Filter by method")}
                        onChange={event => router.get(route('packages.index'), { ...filters, method: event.target.value || undefined, page: undefined }, { preserveState: true })}>
                        <option value="">{tu("Air and sea")}</option>
                        <option value="air">{tu("Air only")}</option>
                        <option value="sea">{tu("Sea only")}</option>
                    </select>
                    <label className="filter-date">{tu("Registered from")}<input type="date" value={filters.from || ''}
                            onChange={event => router.get(route('packages.index'), { ...filters, from: event.target.value || undefined, page: undefined }, { preserveState: true })} />
                    </label>
                    <label className="filter-date">{tu("to")}<input type="date" value={filters.to || ''}
                            onChange={event => router.get(route('packages.index'), { ...filters, to: event.target.value || undefined, page: undefined }, { preserveState: true })} />
                    </label>
                    {(filters.status || filters.method || filters.from || filters.to) && (
                        <button type="button" className="filter-chip" onClick={() => router.get(route('packages.index'), { search: filters.search || undefined })}>{tu("Clear filters")}</button>
                    )}
                </form>

                <div className="active-filter-line pk-desktop-tools"><span>{packages.total} results</span></div>

                {canManage && selected.length > 0 && (
                    <div className="bulk-bar pk-desktop-tools">
                        <strong>{allMatching ? tu("All :value1 matching", { value1: packages.total }) : tu(":value1 selected", { value1: selected.length })}</strong>
                        {!allMatching && packages.total > idsOnPage.length && <button type="button" className="btn btn-secondary btn-tiny" onClick={() => setAllMatching(true)}>{tu("Select all")} {packages.total} matching</button>}
                        {allMatching && <button type="button" className="btn btn-secondary btn-tiny" onClick={() => setAllMatching(false)}>{tu("Back to ticked only")}</button>}
                        <span className="bulk-sep" />
                        <select value={bulkStatus} onChange={event => setBulkStatus(event.target.value)} aria-label={tu("New status")}>
                            {BULK_STATUS_OPTIONS
                                .filter(([status]) => role !== 'china_warehouse' || CHINA_BULK_STATUSES.has(status))
                                .map(([status, label]) => <option key={status} value={status}>{label}</option>)}
                        </select>
                        <button
                            type="button"
                            className="btn btn-primary btn-tiny"
                            disabled={collectorMissing}
                            title={collectorMissing ? tu("Name and phone of the person collecting are required") : undefined}
                            onClick={applyStatus}
                        >{tu("Apply status")}</button>
                        {collecting && (
                            <>
                                <input
                                    className="bulk-input"
                                    value={collector.name}
                                    onChange={event => setCollector(current => ({ ...current, name: event.target.value }))}
                                    placeholder={tu("Collected by — name")}
                                    aria-label={tu("Collected by — name")}
                                    required
                                />
                                <input
                                    className="bulk-input"
                                    value={collector.phone}
                                    onChange={event => setCollector(current => ({ ...current, phone: event.target.value }))}
                                    placeholder={tu("Phone")}
                                    aria-label={tu("Collector phone")}
                                    inputMode="tel"
                                    required
                                />
                                <input
                                    className="bulk-input"
                                    value={collector.relation}
                                    onChange={event => setCollector(current => ({ ...current, relation: event.target.value }))}
                                    placeholder={tu("Relation (optional)")}
                                    aria-label={tu("Relation to the importer")}
                                />
                            </>
                        )}
                        <span className="bulk-sep" />
                        <select value={bulkBatch} onChange={event => setBulkBatch(event.target.value)} aria-label={tu("Shipment")}>
                            <option value="">{tu("Add to shipment…")}</option>
                            {batches.map(b => <option key={b.id} value={b.id}>{b.reference}</option>)}
                        </select>
                        <button type="button" className="btn btn-secondary btn-tiny" disabled={!bulkBatch} onClick={() => runBulk('assign_batch', { shipment_batch_id: bulkBatch })}>{tu("Add selected")}</button>
                        <span className="bulk-sep" />
                        <div style={{minWidth: 240, flex: '1 1 240px'}}>
                            <ImporterPicker
                                id="bulk-importer"
                                importers={customers}
                                value={bulkCustomer}
                                onChange={setBulkCustomer}
                                placeholder={tu("Assign to importer…")}
                            />
                        </div>
                        <button type="button" className="btn btn-secondary btn-tiny" disabled={!bulkCustomer} onClick={() => runBulk('assign_customer', { customer_id: bulkCustomer })}>{tu("Assign selected")}</button>
                        <button type="button" className="btn btn-secondary btn-tiny" onClick={() => setNewShipment(true)}><Plane size={14} />{tu("New shipment from selected")}</button>
                        <button type="button" className="btn btn-secondary btn-tiny" title={tu("Group one importer’s packages into a single CBM charge")} onClick={() => router.post(route('consolidations.store'), { ids: selected })}><Boxes size={14} />{tu("Group as one")}</button>
                        <button type="button" className="btn btn-secondary btn-tiny" onClick={() => setSelected([])}>{tu("Clear")}</button>
                    </div>
                )}
                {(errors.ids || errors.shipment_batch_id || errors.shipping_method || errors.collected_by_name || errors.collected_by_phone) && (
                    <p className="bulk-error" role="alert">{errors.ids || errors.shipment_batch_id || errors.shipping_method || errors.collected_by_name || errors.collected_by_phone}</p>
                )}

                <div className="table-wrap">
                    <table className="data-table package-table">
                        <thead><tr>{canManage && <th className="sel-col"><input type="checkbox" aria-label={tu("Select all on page")} checked={allOnPage} onChange={toggleAll} /></th>}<th>{tu("Package")}</th><th>{tu("Customer")}</th><th>{tu("Description")}</th><th>{tu("Method")}</th><th>{tu("Status")}</th><th>{tu("Registered")}</th><th>{tu("Received")}</th><th>{tu("Weight")}</th><th>{tu("Location")}</th><th /></tr></thead>
                        <tbody>
                            {packages.data.map((pkg, i) => (
                                <tr key={pkg.id} onContextMenu={event => openMenu(event, pkg.id)} className={selected.includes(pkg.id) ? 'row-selected' : ''}>
                                    {canManage && <td className="sel-col"><input type="checkbox" aria-label={tu("Select :value1", { value1: pkg.internal_package_id })} checked={allMatching || selected.includes(pkg.id)} onChange={event => toggle(pkg.id, i, event.nativeEvent.shiftKey)} /></td>}
                                    <td><div className="primary-cell"><strong>{pkg.courier_tracking_number || pkg.internal_package_id}</strong><span>{pkg.courier_tracking_number ? pkg.internal_package_id : tu("No tracking number yet")}</span></div></td>
                                    <td>
                                        <div className="person-cell">
                                            <Avatar name={pkg.customer?.name || pkg.shipping_mark || 'Unidentified'} tone={i % 2 ? 'blue' : 'violet'} size="sm" />
                                            <span>
                                                <strong>{pkg.customer?.name || pkg.shipping_mark || tu("Unidentified")}</strong>
                                                <small>{pkg.customer ? `${pkg.current_shipping_mark || pkg.customer.shipping_mark || pkg.customer.customer_code} · ${pkg.customer.customer_code}` : (pkg.shipping_mark ? tu("Shipping mark — not in system") : tu("No mark"))}</small>
                                            </span>
                                            {!pkg.customer && <span className={`needs-owner${pkg.shipping_mark ? ' not-in-system' : ''}`}>{pkg.shipping_mark ? tu("Not in system") : tu("Needs owner")}</span>}
                                        </div>
                                    </td>
                                    <td>{pkg.description || '—'}</td>
                                    <td><MethodBadge method={pkg.shipping_method} /></td>
                                    <td><PackageStatusBadge status={pkg.current_status} /></td>
                                    <td className="muted-cell">{dateOnly(pkg.created_at)}</td>
                                    <td className="muted-cell">{dateOnly(pkg.received_at)}</td>
                                    <td>{pkg.actual_weight ? `${pkg.actual_weight} kg` : '—'}</td>
                                    <td className="muted-cell">{pkg.warehouse_location || pkg.warehouse?.name || '—'}</td>
                                    <td>
                                        <div className="row-menu-wrap">
                                            <button type="button" className="icon-btn" aria-label={tu("Package actions")} onClick={event => openMenu(event, pkg.id)}><MoreHorizontal size={17} /></button>
                                            {menuId === pkg.id && (
                                                <div className="row-menu" style={{ top: menuPos.y, left: menuPos.x }} onClick={event => event.stopPropagation()}>
                                                    {canManage && <button type="button" onClick={() => { setAssignFor(pkg); setMenuId(null); }}><UserCheck size={15} />{pkg.customer ? tu("Change importer") : tu("Match to importer")}</button>}
                                                    {canManage && <button type="button" onClick={() => { setDetailsFor(pkg); setMenuId(null); }}><Pencil size={15} />{tu("Record details & note")}</button>}
                                                    <button type="button" onClick={() => copyLink(pkg)}><Link2 size={15} />{copied === pkg.id ? tu("Link copied") : tu("Copy tracking link")}</button>
                                                    <button type="button" onClick={() => router.visit(route('packages.show', pkg.id))}><MoreHorizontal size={15} />{tu("Full page")}</button>
                                                </div>
                                            )}
                                        </div>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                    {!packages.data.length && <div className="empty-state"><Search size={30} /><h3>{tu("No packages found")}</h3><p>{tu("Register a package or try another search.")}</p></div>}
                </div>

                <div className="mobile-card-list">
                    {packages.data.map((pkg, i) => {
                        const isSelected = allMatching || selected.includes(pkg.id);
                        const importer = pkg.customer?.name || pkg.shipping_mark || tu("Unidentified");
                        const mark = pkg.current_shipping_mark || pkg.customer?.shipping_mark || pkg.shipping_mark;
                        const location = pkg.warehouse_location || pkg.warehouse?.name;
                        const line2 = [importer, mark].filter(Boolean).join(' • ');
                        const weight = pkg.actual_weight ? `${Number(pkg.actual_weight).toFixed(2)}kg` : tu("Weight pending");
                        return (
                            <div key={pkg.id} className={`pk-card${isSelected ? ' is-selected' : ''}`} onClick={() => router.visit(route('packages.show', pkg.id))}>
                                <div className="pk-top">
                                    {canManage && (
                                        <input
                                            type="checkbox"
                                            className="pk-check"
                                            aria-label={tu("Select :value1", { value1: pkg.courier_tracking_number || pkg.internal_package_id })}
                                            checked={isSelected}
                                            onClick={event => event.stopPropagation()}
                                            onChange={event => toggle(pkg.id, i, event.nativeEvent.shiftKey)}
                                        />
                                    )}
                                    <strong className="pk-track">{pkg.courier_tracking_number || pkg.internal_package_id}</strong>
                                    <span className="pk-status-small"><PackageStatusBadge status={pkg.current_status} /></span>
                                    <button type="button" className="pk-menu-btn" aria-label={tu("Package actions")} aria-expanded={menuId === pkg.id} onClick={event => openMenu(event, pkg.id)}>
                                        <MoreVertical size={16} />
                                    </button>
                                </div>
                                <div className="pk-line2">{line2 || tu("No mark")}</div>
                                <div className="pk-line3">{[weight, dateOnly(pkg.created_at), location].filter(Boolean).join(' • ')}</div>
                                {menuId === pkg.id && (
                                    <div className="row-menu" style={{ top: menuPos.y, left: menuPos.x }} onClick={event => event.stopPropagation()}>
                                        <button type="button" onClick={() => router.visit(route('packages.show', pkg.id))}><MoreHorizontal size={15} />{tu("Open details")}</button>
                                        {canManage && <button type="button" onClick={() => { setSelected([pkg.id]); setAllMatching(false); setMenuId(null); setSheet('batch'); }}><Plane size={15} />{tu("Assign to batch")}</button>}
                                        <button type="button" onClick={() => { window.open(`${route('documents.packages-labels')}?ids[]=${pkg.id}`, '_blank', 'noopener'); setMenuId(null); }}><Printer size={15} />{tu("Print label")}</button>
                                    </div>
                                )}
                            </div>
                        );
                    })}
                    {!packages.data.length && <div className="empty-state"><Search size={30} /><h3>{tu("No packages found")}</h3><p>{tu("Register a package or try another search.")}</p></div>}
                </div>

                <div className="pagination"><span>{tu("Showing")} {packages.from || 0}–{packages.to || 0} of {packages.total}</span><div>{packages.links.map((link, i) => <button key={i} disabled={!link.url} className={link.active ? 'active' : ''} onClick={() => link.url && router.get(link.url)} dangerouslySetInnerHTML={{ __html: link.label }} />)}</div></div>
            </div>

            {canManage && selected.length > 0 && (
                <div className="pk-float-bar" role="region" aria-label={tu("Selected packages")}>
                    <strong>{tu(":value1 selected", { value1: selected.length })}</strong>
                    <button type="button" className="pk-float-btn primary" onClick={() => setSheet('batch')}><Plane size={16} />{tu("Assign to batch")}</button>
                    <button type="button" className="pk-float-btn pk-float-icon" aria-label={tu("Group as one")} title={tu("Group as one")} disabled={allMatching} onClick={() => router.post(route('consolidations.store'), { ids: selected })}><Boxes size={16} /></button>
                    <button type="button" className="pk-float-btn" onClick={printLabels} disabled={allMatching}><Printer size={16} />{tu("Print labels")}</button>
                    <button type="button" className="pk-float-x" aria-label={tu("Clear selection")} onClick={() => setSelected([])}><X size={18} /></button>
                </div>
            )}

            {sheet === 'filters' && (
                <div className="pk-sheet-layer">
                    <div className="pk-scrim" onClick={() => setSheet(null)} />
                    <div className="pk-sheet" role="dialog" aria-modal="true" aria-label={tu("Filters")}>
                        <div className="pk-sheet-head"><h2>{tu("Filters")}</h2><button type="button" className="pk-icon-btn" aria-label={tu("Close dialog")} onClick={() => setSheet(null)}><X size={19} /></button></div>
                        <label className="pk-field"><span>{tu("Status")}</span>
                            <select value={draft.status} onChange={event => setDraft(current => ({ ...current, status: event.target.value }))}>
                                <option value="">{tu("Every status")}</option>
                                {PACKAGE_STATUSES.map(status => <option key={status} value={status}>{packageStatusLabel(status)}</option>)}
                                {EXCEPTION_STATUSES.map(status => <option key={status} value={status}>{t(`statuses.${status}`, null, status.replaceAll('_', ' '))}</option>)}
                            </select>
                        </label>
                        <label className="pk-field"><span>{tu("Air or sea")}</span>
                            <select value={draft.method} onChange={event => setDraft(current => ({ ...current, method: event.target.value }))}>
                                <option value="">{tu("Air and sea")}</option>
                                <option value="air">{tu("Air only")}</option>
                                <option value="sea">{tu("Sea only")}</option>
                            </select>
                        </label>
                        <div className="pk-field-row">
                            <label className="pk-field"><span>{tu("Registered from")}</span><input type="date" value={draft.from} onChange={event => setDraft(current => ({ ...current, from: event.target.value }))} /></label>
                            <label className="pk-field"><span>{tu("to")}</span><input type="date" value={draft.to} onChange={event => setDraft(current => ({ ...current, to: event.target.value }))} /></label>
                        </div>
                        <label className="pk-check-line"><input type="checkbox" checked={!!draft.awaiting} onChange={event => setDraft(current => ({ ...current, awaiting: event.target.checked }))} />{tu("Awaiting owner only")}</label>
                        <div className="pk-sheet-foot">
                            <button type="button" className="btn btn-secondary" onClick={() => setDraft({ status: '', method: '', from: '', to: '', awaiting: false })}>{tu("Clear")}</button>
                            <button type="button" className="btn btn-primary" onClick={applyFilters}>{tu("Show results")}</button>
                        </div>
                    </div>
                </div>
            )}

            {sheet === 'batch' && (
                <div className="pk-sheet-layer">
                    <div className="pk-scrim" onClick={() => setSheet(null)} />
                    <div className="pk-sheet" role="dialog" aria-modal="true" aria-label={tu("Assign to batch")}>
                        <div className="pk-sheet-head"><h2>{tu("Assign to batch")}</h2><button type="button" className="pk-icon-btn" aria-label={tu("Close dialog")} onClick={() => setSheet(null)}><X size={19} /></button></div>
                        <p className="pk-sheet-note">{tu(":value1 packages will be added to the shipment you choose.", { value1: selected.length })}</p>
                        {batches.length === 0 && <p className="pk-sheet-note">{tu("No shipments yet. Create one from these packages.")}</p>}
                        {batches.map(b => (
                            <button type="button" key={b.id} className={`pk-batch-item${String(batchPick) === String(b.id) ? ' on' : ''}`} aria-pressed={String(batchPick) === String(b.id)} onClick={() => setBatchPick(String(b.id))}>
                                <span>{b.reference}</span>{String(batchPick) === String(b.id) && <span aria-hidden="true">✓</span>}
                            </button>
                        ))}
                        <div className="pk-sheet-foot">
                            <button type="button" className="btn btn-secondary" onClick={() => { setSheet(null); setNewShipment(true); }}><Plane size={16} />{tu("New shipment")}</button>
                            <button type="button" className="btn btn-primary" disabled={!batchPick} onClick={assignBatch}>{tu("Add to shipment")}</button>
                        </div>
                    </div>
                </div>
            )}

            {assignFor && <AssignModal pkg={assignFor} customers={customers} onClose={() => setAssignFor(null)} />}
            {detailsFor && <DetailsModal pkg={detailsFor} onClose={() => setDetailsFor(null)} />}
            {newShipment && <NewShipmentModal ids={selected} onDone={() => { setNewShipment(false); setSelected([]); }} onClose={() => setNewShipment(false)} />}
        </OperationsLayout>
    );
}

function AssignModal({ pkg, customers, onClose }) {
    const form = useForm({ customer_id: '', shipping_mark: pkg.shipping_mark || '' });

    const enteredMark = form.data.shipping_mark.trim().toLowerCase();
    const suggested = customers.find(c =>
        [c.shipping_mark, c.customer_code, c.name].some(value => value && value.toLowerCase() === enteredMark)
    );

    const submit = event => {
        event.preventDefault();
        if (suggested && !form.data.customer_id) form.setData('customer_id', String(suggested.id));
        form.post(route('packages.assign', pkg.id), { onSuccess: onClose });
    };

    return (
        <div className="modal-layer">
            <div className="modal-scrim" onClick={onClose} />
            <form className="modal" onSubmit={submit}>
                <div className="modal-head">
                    <div>
                        <span className="eyebrow">{pkg.internal_package_id}</span>
                        <h2>{pkg.customer ? tu("Change importer") : tu("Match to importer")}</h2>
                        <p>{tu("Attach this package to the importer it belongs to. They'll be notified it was received.")}</p>
                    </div>
                    <button type="button" className="icon-btn" aria-label={tu("Close dialog")} onClick={onClose}><X size={20} /></button>
                </div>
                <div className="modal-body">
                    <div className="form-grid">
                        <FormField label={tu("Shipping mark")} error={form.errors.shipping_mark}>
                            <input value={form.data.shipping_mark} onChange={event => form.setData('shipping_mark', event.target.value)} placeholder={tu("e.g. C-0042 or the name on the carton")} />
                        </FormField>
                        <FormField label={tu("Importer")} required error={form.errors.customer_id}>
                            <ImporterPicker
                                id={`assign-${pkg.id}`}
                                importers={customers}
                                value={form.data.customer_id}
                                onChange={id => form.setData('customer_id', id)}
                                autoFocus
                            />
                        </FormField>
                    </div>
                    {suggested && (
                        <div className="assign-suggestion">
                            <UserCheck size={16} />
                            <span>{tu("Mark matches")} <strong>{suggested.name}</strong>.</span>
                            <button type="button" className="btn btn-secondary btn-tiny" onClick={() => form.setData('customer_id', String(suggested.id))}>{tu("Use")} {suggested.name}</button>
                        </div>
                    )}
                </div>
                <div className="modal-footer">
                    <button type="button" className="btn btn-secondary" onClick={onClose}>{tu("Cancel")}</button>
                    <button type="submit" className="btn btn-primary" disabled={form.processing || !form.data.customer_id}><UserCheck size={17} />{tu("Assign & notify")}</button>
                </div>
            </form>
        </div>
    );
}

function DetailsModal({ pkg, onClose }) {
    const form = useForm({
        actual_weight: pkg.actual_weight || '', received_quantity: pkg.received_quantity || '',
        length_cm: pkg.length_cm || '', width_cm: pkg.width_cm || '', height_cm: pkg.height_cm || '',
        condition: pkg.condition || 'unverified', warehouse_location: pkg.warehouse_location || '',
        internal_notes: pkg.internal_notes || '',
    });
    const submit = event => { event.preventDefault(); form.put(route('packages.update', pkg.id), { onSuccess: onClose }); };

    return (
        <div className="modal-layer">
            <div className="modal-scrim" onClick={onClose} />
            <form className="modal" onSubmit={submit}>
                <div className="modal-head">
                    <div><span className="eyebrow">{pkg.internal_package_id}</span><h2>{tu("Record details & note")}</h2><p>{tu("Physical details added after receipt. Status is not changed.")}</p></div>
                    <button type="button" className="icon-btn" aria-label={tu("Close dialog")} onClick={onClose}><X size={20} /></button>
                </div>
                <div className="modal-body">
                    <div className="form-grid">
                        <FormField label={tu("Actual weight (kg)")} error={form.errors.actual_weight}><input type="number" step="0.01" value={form.data.actual_weight} onChange={e => form.setData('actual_weight', e.target.value)} /></FormField>
                        <FormField label={tu("Quantity received")} error={form.errors.received_quantity}><input type="number" min="1" value={form.data.received_quantity} onChange={e => form.setData('received_quantity', e.target.value)} /></FormField>
                        <FormField label={tu("Length (cm)")}><input type="number" step="0.1" value={form.data.length_cm} onChange={e => form.setData('length_cm', e.target.value)} /></FormField>
                        <FormField label={tu("Width (cm)")}><input type="number" step="0.1" value={form.data.width_cm} onChange={e => form.setData('width_cm', e.target.value)} /></FormField>
                        <FormField label={tu("Height (cm)")}><input type="number" step="0.1" value={form.data.height_cm} onChange={e => form.setData('height_cm', e.target.value)} /></FormField>
                        <FormField label={tu("Condition")} error={form.errors.condition}>
                            <select value={form.data.condition} onChange={e => form.setData('condition', e.target.value)}>
                                <option value="unverified">{tu("Not inspected")}</option><option value="good">{tu("Good")}</option>
                                <option value="damaged">{tu("Damaged")}</option><option value="wet">{tu("Wet")}</option><option value="incomplete">{tu("Incomplete")}</option>
                                <option value="prohibited_hold">{tu("Prohibited / hold")}</option>
                            </select>
                        </FormField>
                        <FormField label={tu("Storage location")} error={form.errors.warehouse_location} className="span-2"><input value={form.data.warehouse_location} onChange={e => form.setData('warehouse_location', e.target.value)} placeholder={tu("e.g. A-04")} /></FormField>
                        <FormField label={tu("Internal note")} className="span-2"><textarea value={form.data.internal_notes} onChange={e => form.setData('internal_notes', e.target.value)} /></FormField>
                    </div>
                </div>
                <div className="modal-footer"><button type="button" className="btn btn-secondary" onClick={onClose}>{tu("Cancel")}</button><button type="submit" className="btn btn-primary" disabled={form.processing}>{tu("Save details")}</button></div>
            </form>
        </div>
    );
}

function NewShipmentModal({ ids, onDone, onClose }) {
    const form = useForm({
        ids,
        reference: 'AIR-' + new Date().toISOString().slice(2, 10).replaceAll('-', '') + '-01',
        shipping_method: 'air', origin: 'Guangzhou, China', destination: 'Accra, Ghana',
        estimated_loading_at: '', estimated_departure_at: '', estimated_arrival_at: '',
    });
    const submit = event => {
        event.preventDefault();
        form.post(route('batches.storeFrom'), { onSuccess: onDone });
    };
    return (
        <div className="modal-layer">
            <div className="modal-scrim" onClick={onClose} />
            <form className="modal batch-modal" onSubmit={submit}>
                <div className="modal-head"><div><span className="eyebrow">{ids.length}{' '}{tu("received package(s)")}</span><h2>{tu("New shipment from selected")}</h2><p>{tu("The ticked packages are placed on this shipment as you create it.")}</p></div><button type="button" className="icon-btn" aria-label={tu("Close dialog")} onClick={onClose}><X size={20} /></button></div>
                <div className="modal-body">
                    <div className="method-options">
                        <button type="button" className={form.data.shipping_method === 'air' ? 'selected' : ''} onClick={() => form.setData('shipping_method', 'air')}><Plane size={21} /><span><strong>{tu("Air freight")}</strong><small>{tu("Fast consignments")}</small></span></button>
                        <button type="button" className={form.data.shipping_method === 'sea' ? 'selected' : ''} onClick={() => form.setData('shipping_method', 'sea')}><ShipIcon /><span><strong>{tu("Sea freight")}</strong><small>{tu("Container loads")}</small></span></button>
                    </div>
                    <div className="form-grid">
                        <FormField label={tu("Batch reference")} required error={form.errors.reference || form.errors.ids || form.errors.shipping_method}><input value={form.data.reference} onChange={e => form.setData('reference', e.target.value)} /></FormField>
                        <FormField label={tu("Origin")} required><input value={form.data.origin} onChange={e => form.setData('origin', e.target.value)} /></FormField>
                        <FormField label={tu("Destination")} required><input value={form.data.destination} onChange={e => form.setData('destination', e.target.value)} /></FormField>
                        <FormField label={tu("Est. arrival")}><input type="datetime-local" value={form.data.estimated_arrival_at} onChange={e => form.setData('estimated_arrival_at', e.target.value)} /></FormField>
                    </div>
                </div>
                <div className="modal-footer"><button type="button" className="btn btn-secondary" onClick={onClose}>{tu("Cancel")}</button><button type="submit" className="btn btn-primary" disabled={form.processing}>{tu("Create shipment")}</button></div>
            </form>
        </div>
    );
}
import { Ship as ShipIcon } from 'lucide-react';
import { t, tu } from '@/Hooks/useI18n';
