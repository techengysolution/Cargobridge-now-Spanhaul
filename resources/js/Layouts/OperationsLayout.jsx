import { Link, router, usePage } from '@inertiajs/react';
import { Bell, Boxes, Building2, CalendarDays, UsersRound, ChevronDown, ChevronRight, ExternalLink, Eye, LayoutDashboard, Menu, MessageCircle, Package, Plane, ScanLine, Search, Settings, Users, WalletCards, X } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import { Avatar, FlashToast, Logo } from '@/Components/ProductUI';
import useModalAccessibility from '@/Hooks/useModalAccessibility';

export default function OperationsLayout({ children }) {
    useModalAccessibility();
    const { auth, flash, support_preview, rollout = {} } = usePage().props;
    const [sidebarOpen, setSidebarOpen] = useState(false);
    const [toastTone, setToastTone] = useState(flash?.error ? 'error' : 'success');
    const [toast, setToast] = useState(flash?.success || flash?.error || '');
    const role = auth.user?.role;
    const isAdmin = role === 'company_admin';
    const isChina = role === 'china_warehouse';
    useEffect(() => {
        const message = flash?.success || flash?.error;
        if (message) { setToast(message); setToastTone(flash?.error ? 'error' : 'success'); const timer = setTimeout(() => setToast(''), 4600); return () => clearTimeout(timer); }
    }, [flash?.success, flash?.error]);

    const navGroups = useMemo(() => {
        const workspace = [
            { route: 'dashboard', label: role === 'ghana_operations' ? 'Ghana overview' : role === 'china_warehouse' ? 'Warehouse overview' : 'Company overview', icon: LayoutDashboard },
            ...(isAdmin || isChina ? [{ route: 'receive.index', label: 'Fast receive', icon: ScanLine }] : []),
            { route: 'packages.index', label: 'Packages', icon: Package },
            { route: 'schedules.index', label: 'Loading dates', icon: CalendarDays },
            { route: 'batches.index', label: 'Shipments', icon: Plane },
            { route: 'consolidations.index', label: 'Bills & consolidations', icon: Boxes },
        ];
        const manage = isAdmin ? [{ route: 'customers.index', label: 'Customers', icon: Users }, { route: 'team.index', label: 'Team & staff', icon: UsersRound }, { route: 'notifications.index', label: 'Notifications', icon: Bell }, { route: 'usage.index', label: 'Usage & billing', icon: WalletCards }, { route: 'company.settings.edit', label: 'Company settings', icon: Building2 }] : [];
        return [{ label: 'WORKSPACE', items: workspace }, ...(manage.length ? [{ label: 'MANAGE', items: manage }] : [])];
    }, [role]);

    const active = name => route().current(name) || route().current(name.replace('.index', '.*'));

    return <div className="app-shell">
        {sidebarOpen && <div className="sidebar-scrim" onClick={() => setSidebarOpen(false)}/>} 
        <aside className={`sidebar ${sidebarOpen ? 'sidebar-open' : ''}`}>
            <div className="sidebar-head"><Logo/><button type="button" className="icon-btn sidebar-close" aria-label="Close navigation" title="Close navigation" onClick={() => setSidebarOpen(false)}><X size={20}/></button></div>
            <div className="company-switcher"><div className="company-icon">{(auth.company?.name || 'CB').split(' ').map(v => v[0]).slice(0,2).join('')}</div><div><strong>{auth.company?.name || 'Spanhaul'}</strong><span>{isAdmin ? 'Company administration' : isChina ? 'China warehouse' : 'Ghana operations'}</span></div><ChevronDown size={15}/></div>
            <nav className="sidebar-nav">{navGroups.map(group => <div className="nav-group" key={group.label}><div className="nav-label">{group.label}</div>{group.items.map(item => { const Icon = item.icon; return <Link key={item.route} href={route(item.route)} className={`nav-item ${active(item.route) ? 'active' : ''}`} onClick={() => setSidebarOpen(false)}><Icon size={19}/><span>{item.label}</span></Link>; })}</div>)}</nav>
            <div className="sidebar-bottom"><Link href={route('profile.edit')} className={`nav-item ${active('profile.edit') ? 'active' : ''}`}><Settings size={19}/><span>My account</span></Link><div className="user-card"><Avatar name={auth.user?.name} tone="amber"/><div><strong>{auth.user?.name}</strong><span>{role?.replaceAll('_', ' ')}</span></div><button type="button" className="icon-btn" aria-label="Sign out" title="Sign out" onClick={() => router.post('/logout')}><ChevronRight size={18}/></button></div></div>
        </aside>
        <div className="main-shell">
            <header className="topbar"><button type="button" className="icon-btn menu-button" aria-label="Open navigation" title="Open navigation" onClick={() => setSidebarOpen(true)}><Menu size={22}/></button><form className="global-search" action={route('packages.index')} role="search"><Search size={18}/><input name="search" aria-label="Search packages, tracking numbers or customers" placeholder="Search tracking no., package or customer"/><span className="search-shortcut">⌘ K</span></form><div className="topbar-actions"><Link className="tracking-preview" aria-label="Open customer tracking" title="Open customer tracking" href={route('tracking.home')}><ExternalLink size={16}/><span>Customer tracking</span></Link>{isAdmin&&<Link className="icon-btn notification-button" aria-label="Open notifications" title="Open notifications" href={route('notifications.index')}><Bell size={19}/></Link>}</div></header>
            {support_preview?.type === 'staff' && <div className="support-preview-banner"><Eye size={17}/><span>You are previewing the staff portal as <strong>{support_preview.staff_name}</strong>.</span><button onClick={() => router.post(route('support.return-owner'))}>Return to owner portal</button></div>}
            <div className="rollout-banner"><MessageCircle size={17}/><span><strong>{rollout.whatsapp_live ? 'WhatsApp updates are live.' : 'Automatic WhatsApp updates are coming soon.'}</strong> Shipment, bill and payment reminders stay visible in the app while Meta approval is completed.</span><WalletCards size={17}/><span><strong>{rollout.paystack_live ? 'Paystack billing is available.' : 'Importer payments are coming soon.'}</strong> Shipping companies will be able to send confirmed bills and receive importer payments directly in Spanhaul. China and Ghana teams share the same payment status.</span></div>
            <main className="app-content">{children}</main>
        </div>
        <FlashToast message={toast} onClose={() => setToast('')}/>
    </div>;
}
