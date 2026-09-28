import { Link, router, usePage } from '@inertiajs/react';
import { BarChart3, Bell, BookOpen, Boxes, Building2, CalendarDays, ChevronDown, ChevronRight, ExternalLink, Eye, Landmark, LayoutDashboard, Menu, Package, Plane, ScanLine, Search, Settings, Users, UsersRound, WalletCards, X , Ruler, CircleHelp } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import LanguageToggle from '@/Components/LanguageToggle';
import TrackingLabelScanner from '@/Components/TrackingLabelScanner';
import InstallAppButton from '@/Components/InstallAppButton';
import { Avatar, FlashToast, Logo, humanStatus } from '@/Components/ProductUI';
import { t, tu } from '@/Hooks/useI18n';
import useModalAccessibility from '@/Hooks/useModalAccessibility';

export default function OperationsLayout({ children }) {
    useModalAccessibility();
    const { auth, flash, support_preview, rollout = {}, staff_alerts = {} } = usePage().props;
    const staffAlerts = staff_alerts?.unread || 0;
    const [sidebarOpen, setSidebarOpen] = useState(false);
    const [toastTone, setToastTone] = useState(flash?.error ? 'error' : 'success');
    const [toast, setToast] = useState(flash?.success || flash?.error || '');
    const role = auth.user?.role;
    const isAdmin = role === 'company_admin';
    const isChina = role === 'china_warehouse';
    const isGhana = role === 'ghana_operations';
    // A clearing agent is not the company's staff: this login reaches the
    // customs worklist and nothing else, so the layout offers nothing else.
    // Showing a menu that bounces them back would be worse than no menu.
    const isAgent = role === 'clearing_agent';
    // Companies that weigh and measure on arrival get the desk for it.
    const recordsDetailsInGhana = ['ghana', 'both'].includes(auth.company?.cargo_detail_stage);
    useEffect(() => {
        const message = flash?.success || flash?.error;
        if (message) { setToast(message); setToastTone(flash?.error ? 'error' : 'success'); const timer = setTimeout(() => setToast(''), 4600); return () => clearTimeout(timer); }
    }, [flash?.success, flash?.error]);

    const navGroups = useMemo(() => {
        const workspace = isAgent ? [
            { route: 'clearance.index', label: t('staff.nav.clearance', null, 'Customs clearance'), icon: Landmark },
        ] : [
            { route: 'dashboard', label: role === 'ghana_operations' ? t('staff.nav.ghana_overview', null, 'Ghana overview') : role === 'china_warehouse' ? t('staff.nav.warehouse_overview', null, 'Warehouse overview') : t('staff.nav.company_overview', null, 'Company overview'), icon: LayoutDashboard },
            ...(isAdmin || isChina ? [{ route: 'receive.index', label: t('staff.nav.fast_receive', null, 'Fast receive'), icon: ScanLine }] : []),
            ...(recordsDetailsInGhana && (isAdmin || isGhana) ? [{ route: 'packages.details', label: t('staff.nav.cargo_details', null, 'Cargo details'), icon: Ruler }] : []),
            { route: 'packages.index', label: t('staff.nav.packages', null, 'Packages'), icon: Package },
            { route: 'schedules.index', label: t('staff.nav.loading_dates', null, 'Loading dates'), icon: CalendarDays },
            { route: 'batches.index', label: t('staff.nav.shipments', null, 'Shipments'), icon: Plane },
            { route: 'consolidations.index', label: t('staff.nav.bills', null, 'Bills & consolidations'), icon: Boxes },
            // Customs clearing is the Ghana team's day, but every role can
            // look: whoever answers the phone when an importer asks where
            // their container is needs to be able to answer.
            { route: 'clearance.index', label: t('staff.nav.clearance', null, 'Customs clearance'), icon: Landmark },
            { route: 'staff.alerts.index', label: t('staff.nav.alerts', null, 'Alerts'), icon: Bell },
            { route: 'staff.problems.index', label: t('staff.nav.problems', null, 'Importer questions'), icon: CircleHelp },
        ];
        const manage = isAdmin && !isAgent ? [{ route: 'customers.index', label: t('staff.nav.customers', null, 'Customers'), icon: Users }, { route: 'team.index', label: t('staff.nav.team', null, 'Team & staff'), icon: UsersRound }, { route: 'notifications.index', label: t('staff.nav.notifications', null, 'Notifications'), icon: Bell }, { route: 'usage.index', label: t('staff.nav.usage', null, 'Usage & billing'), icon: WalletCards }, { route: 'reports.index', label: t('staff.nav.reports', null, 'Reports'), icon: BarChart3 }, { route: 'company.settings.edit', label: t('staff.nav.settings', null, 'Company settings'), icon: Building2 }] : [];
        const help = isAgent ? [] : [{ route: 'staff.guide', label: t('staff.nav.guide', null, 'Guide'), icon: BookOpen }];
        return [{ label: t('staff.workspace', null, 'WORKSPACE'), items: workspace }, ...(manage.length ? [{ label: t('staff.manage', null, 'MANAGE'), items: manage }] : []), { label: t('staff.help', null, 'HELP'), items: help }];
    }, [role, isAgent]);

    const active = name => route().current(name) || route().current(name.replace('.index', '.*'));

    // What a person reaches for most often, left to right: their day, the
    // packages, the scanner, the one desk they work at, and everything else.
    // The scanner sits in the raised middle button so the camera is one tap
    // away from any screen — no detour through a page first.
    const deskItem = isAgent
        ? { route: 'clearance.index', label: t('staff.nav.clearance', null, 'Customs'), icon: Landmark }
        : isAdmin || isChina
        ? { route: 'receive.index', label: t('staff.nav.fast_receive', null, 'Receive'), icon: ScanLine }
        : (recordsDetailsInGhana && isGhana
            ? { route: 'packages.details', label: t('staff.nav.cargo_details', null, 'Cargo details'), icon: Ruler }
            : { route: 'batches.index', label: t('staff.nav.shipments', null, 'Shipments'), icon: Plane });

    const bottomNav = isAgent ? [
        { route: 'clearance.index', label: t('staff.nav.clearance', null, 'Customs'), icon: Landmark },
    ] : [
        { route: 'dashboard', label: t('staff.nav.home', null, 'Home'), icon: LayoutDashboard },
        { route: 'packages.index', label: t('staff.nav.packages', null, 'Packages'), icon: Package },
        { scan: true, label: t('staff.nav.scan', null, 'Scan'), icon: ScanLine, primary: true },
        deskItem,
    ];

    // A number read off a label is only useful if it takes them somewhere:
    // the receiving desk for the people who receive, the package list for
    // everyone else.
    const handleScannedLabel = ({ tracking }) => {
        if (!tracking) return;
        if (isAdmin || isChina) {
            router.visit(route('receive.index', { tracking }));
            return;
        }
        router.visit(route('packages.index', { search: tracking }));
    };

    return <div className="app-shell">
        {sidebarOpen && <div className="sidebar-scrim" onClick={() => setSidebarOpen(false)}/>} 
        <aside className={`sidebar ${sidebarOpen ? 'sidebar-open' : ''}`}>
            <div className="sidebar-head"><Logo/><button type="button" className="icon-btn sidebar-close" aria-label={t('staff.close_nav', null, 'Close navigation')} title={t('staff.close_nav', null, 'Close navigation')} onClick={() => setSidebarOpen(false)}><X size={20}/></button></div>
            <div className="company-switcher"><div className="company-icon">{(auth.company?.name || 'CB').split(' ').map(v => v[0]).slice(0,2).join('')}</div><div><strong>{auth.company?.name || 'Spanhaul'}</strong><span>{isAdmin ? t('staff.company_admin', null, 'Company administration') : isChina ? t('staff.china_warehouse', null, 'China warehouse') : t('staff.ghana_operations', null, 'Ghana operations')}</span></div><ChevronDown size={15}/></div>
            <nav className="sidebar-nav">{navGroups.map(group => <div className="nav-group" key={group.label}><div className="nav-label">{group.label}</div>{group.items.map(item => { const Icon = item.icon; return <Link key={item.route} href={route(item.route)} className={`nav-item ${active(item.route) ? 'active' : ''}`} onClick={() => setSidebarOpen(false)}><Icon size={19}/><span>{item.label}</span></Link>; })}</div>)}</nav>
            <div className="sidebar-bottom"><InstallAppButton/><Link href={route('profile.edit')} className={`nav-item ${active('profile.edit') ? 'active' : ''}`}><Settings size={19}/><span>{t('staff.account', null, 'My account')}</span></Link><div className="user-card"><Avatar name={auth.user?.name} tone="amber"/><div><strong>{auth.user?.name}</strong><span>{humanStatus(role)}</span></div><button type="button" className="icon-btn" aria-label={t('staff.signout', null, 'Sign out')} title={t('staff.signout', null, 'Sign out')} onClick={() => router.post('/logout')}><ChevronRight size={18}/></button></div></div>
        </aside>
        <div className="main-shell">
            <header className="topbar"><button type="button" className="icon-btn menu-button" aria-label={t('staff.open_nav', null, 'Open navigation')} title={t('staff.open_nav', null, 'Open navigation')} onClick={() => setSidebarOpen(true)}><Menu size={22}/></button>{!isAgent && <form className="global-search" action={route('packages.index')} role="search"><Search size={18}/><input name="search" aria-label={t('staff.search_label', null, 'Search packages, tracking numbers or customers')} placeholder={t('staff.search_placeholder', null, 'Search tracking no., package or customer')}/>{/Mac|iPhone|iPad|iPod/.test(navigator.userAgent) ? '⌘ K' : tu("Ctrl K")}</form>}<LanguageToggle className="app-lang-toggle topbar-lang" /><div className="topbar-actions">{!isAgent && <Link className="tracking-preview" aria-label={tu("Open customer tracking")} title={tu("Open customer tracking")} href={route('tracking.home')}><ExternalLink size={16}/><span>{t('staff.customer_tracking', null, 'Customer tracking')}</span></Link>}{!isAgent && <Link className="icon-btn notification-button" aria-label={t('staff.open_notifications', null, 'Open notifications')} title={t('staff.open_notifications', null, 'Open notifications')} href={route('staff.alerts.index')}><Bell size={19}/>{staffAlerts > 0 && <span className="notification-badge">{staffAlerts > 99 ? '99+' : staffAlerts}</span>}</Link>}</div></header>
            {support_preview?.type === 'staff' && <div className="support-preview-banner"><Eye size={17}/><span>{t('staff.previewing', null, 'You are previewing the staff portal as')} <strong>{support_preview.staff_name}</strong>.</span><button onClick={() => router.post(route('support.return-owner'))}>{t('staff.return_owner', null, 'Return to owner portal')}</button></div>}
            <main className="app-content">{children}</main>
            <nav className="mobile-bottom-nav" aria-label={t('staff.nav.mobile_nav', null, 'Mobile navigation')} style={{ display: sidebarOpen ? 'none' : undefined }}>
                {bottomNav.map(item => {
                    const Icon = item.icon;
                    if (item.scan) {
                        // A real button, not a link: the tap itself opens the camera, so the
                        // scanner is up in one move from any screen.
                        return <TrackingLabelScanner
                            key="scan"
                            onDetected={handleScannedLabel}
                            renderTrigger={({ open }) => (
                                <button type="button" className="mobile-bottom-primary mobile-bottom-scan" onClick={open} aria-label={t('staff.nav.scan_hint', null, 'Scan a courier label with the camera')}>
                                    <span className="mobile-bottom-primary-icon"><Icon size={22}/></span>
                                    <span>{item.label}</span>
                                </button>
                            )}
                        />;
                    }
                    const isActive = active(item.route);
                    if (item.primary) {
                        return <Link key={item.route} href={route(item.route)} className={`mobile-bottom-primary ${isActive ? 'active' : ''}`}><span className="mobile-bottom-primary-icon"><Icon size={22}/></span><span>{item.label}</span></Link>;
                    }
                    return <Link key={item.route} href={route(item.route)} className={`mobile-bottom-item ${isActive ? 'active' : ''}`}><Icon size={20}/><span>{item.label}</span></Link>;
                })}
                <button type="button" className="mobile-bottom-item" onClick={() => setSidebarOpen(true)}><Menu size={20}/><span>{t('staff.nav.more', null, 'More')}</span></button>
            </nav>
        </div>
        <FlashToast message={toast} onClose={() => setToast('')}/>
    </div>;
}
