import { Link, router, usePage } from '@inertiajs/react';
import { Bell, Boxes, Building2, CalendarDays, UsersRound, ChevronDown, ChevronRight, ExternalLink, Eye, LayoutDashboard, Menu, Package, Plane, Plus, ScanLine, Search, Settings, Users, X } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import { Avatar, FlashToast, Logo } from '@/Components/ProductUI';

export default function OperationsLayout({ children }) {
    const { auth, flash, support_preview } = usePage().props;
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
            { route: 'consolidations.index', label: 'Consolidations', icon: Boxes },
        ];
        const manage = isAdmin ? [{ route: 'customers.index', label: 'Customers', icon: Users }, { route: 'team.index', label: 'Team & staff', icon: UsersRound }, { route: 'notifications.index', label: 'Notifications', icon: Bell }, { route: 'company.settings.edit', label: 'Company settings', icon: Building2 }] : [];
        return [{ label: 'WORKSPACE', items: workspace }, ...(manage.length ? [{ label: 'MANAGE', items: manage }] : [])];
    }, [role]);

    const active = name => route().current(name) || route().current(name.replace('.index', '.*'));

    return <div className="app-shell">
        {sidebarOpen && <div className="sidebar-scrim" onClick={() => setSidebarOpen(false)}/>} 
        <aside className={`sidebar ${sidebarOpen ? 'sidebar-open' : ''}`}>
            <div className="sidebar-head"><Logo/><button className="icon-btn sidebar-close" onClick={() => setSidebarOpen(false)}><X size={20}/></button></div>
            <div className="company-switcher"><div className="company-icon">{(auth.company?.name || 'CB').split(' ').map(v => v[0]).slice(0,2).join('')}</div><div><strong>{auth.company?.name || 'Spanhaul'}</strong><span>{isAdmin ? 'Company administration' : isChina ? 'China warehouse' : 'Ghana operations'}</span></div><ChevronDown size={15}/></div>
            <nav className="sidebar-nav">{navGroups.map(group => <div className="nav-group" key={group.label}><div className="nav-label">{group.label}</div>{group.items.map(item => { const Icon = item.icon; return <Link key={item.route} href={route(item.route)} className={`nav-item ${active(item.route) ? 'active' : ''}`} onClick={() => setSidebarOpen(false)}><Icon size={19}/><span>{item.label}</span></Link>; })}</div>)}</nav>
            <div className="sidebar-bottom"><Link href={route('profile.edit')} className={`nav-item ${active('profile.edit') ? 'active' : ''}`}><Settings size={19}/><span>My account</span></Link><div className="user-card"><Avatar name={auth.user?.name} tone="amber"/><div><strong>{auth.user?.name}</strong><span>{role?.replaceAll('_', ' ')}</span></div><button className="icon-btn" onClick={() => router.post('/logout')}><ChevronRight size={18}/></button></div></div>
        </aside>
        <div className="main-shell">
            <header className="topbar"><button className="icon-btn menu-button" onClick={() => setSidebarOpen(true)}><Menu size={22}/></button><form className="global-search" action={route('packages.index')}><Search size={18}/><input name="search" placeholder="Search tracking no., package or customer"/><span className="search-shortcut">⌘ K</span></form><div className="topbar-actions"><Link className="tracking-preview" href={route('tracking.home')}><ExternalLink size={16}/><span>Customer tracking</span></Link>{isAdmin&&<Link className="icon-btn notification-button" href={route('notifications.index')}><Bell size={19}/></Link>}{isAdmin&&<Link className="btn btn-primary register-button" href={route('packages.create')}><Plus size={17}/>Register package</Link>}</div></header>
            {support_preview?.type === 'staff' && <div className="support-preview-banner"><Eye size={17}/><span>You are previewing the staff portal as <strong>{support_preview.staff_name}</strong>.</span><button onClick={() => router.post(route('support.return-owner'))}>Return to owner portal</button></div>}
            <main className="app-content">{children}</main>
        </div>
        <FlashToast message={toast} onClose={() => setToast('')}/>
    </div>;
}
