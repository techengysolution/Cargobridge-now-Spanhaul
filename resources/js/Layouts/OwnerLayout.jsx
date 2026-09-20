import { Link, router, usePage } from '@inertiajs/react';
import { Activity, BarChart3, Bell, Building2, ChevronRight, Globe2, History, Inbox, LayoutDashboard, Menu, MessageCircle, PackageSearch, Search, Settings, ShieldCheck, Users, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { Avatar, FlashToast, Logo } from '@/Components/ProductUI';
import useModalAccessibility from '@/Hooks/useModalAccessibility';
import LanguageToggle from '@/Components/LanguageToggle';

const items = [
    { route: 'owner.dashboard', label: 'Platform overview', icon: LayoutDashboard },
    { route: 'owner.companies.index', label: 'Shipping companies', icon: Building2 },
    { route: 'owner.sales-enquiries.index', label: 'Sales enquiries', icon: Inbox },
    { route: 'owner.staff.index', label: 'All staff', icon: Users },
    { route: 'owner.shipments.index', label: 'All shipments', icon: PackageSearch },
    { route: 'owner.notifications.index', label: 'All notifications', icon: Bell },
    { route: 'owner.reports.index', label: 'Reports', icon: BarChart3 },
    { route: 'owner.activity.index', label: 'Activity log', icon: History },
    { route: 'owner.monitoring.index', label: 'Monitoring', icon: Activity },
    { route: 'owner.integrations.whatsapp', label: 'WhatsApp connection', icon: MessageCircle },
];

export default function OwnerLayout({ children }) {
    useModalAccessibility();
    const { auth, flash } = usePage().props;
    const [open, setOpen] = useState(false);
    const [toastTone, setToastTone] = useState(flash?.error ? 'error' : 'success');
    const [toast, setToast] = useState(flash?.success || flash?.error || '');
    const [term, setTerm] = useState('');
    const searchInput = useRef(null);

    useEffect(() => {
        const message = flash?.success || flash?.error;
        if (message) {
            setToast(message);
            setToastTone(flash?.error ? 'error' : 'success');
            const timer = setTimeout(() => setToast(''), 4600);
            return () => clearTimeout(timer);
        }
    }, [flash?.success, flash?.error]);

    // Cmd/Ctrl+K focuses the search box, matching the hint shown next to it.
    useEffect(() => {
        const onKeyDown = (event) => {
            if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 'k') {
                event.preventDefault();
                searchInput.current?.focus();
            }
        };
        window.addEventListener('keydown', onKeyDown);
        return () => window.removeEventListener('keydown', onKeyDown);
    }, []);

    const submitSearch = (event) => {
        event.preventDefault();
        const query = term.trim();
        if (!query) {
            return;
        }
        router.get(route('owner.search'), { q: query });
    };

    const isActive = (name) => route().current(name) || route().current(name.replace('.index', '.*'));

    return (
        <div className="app-shell owner-shell">
            {open && <div className="sidebar-scrim" onClick={() => setOpen(false)} />}
            <aside className={`sidebar owner-sidebar ${open ? 'sidebar-open' : ''}`}>
                <div className="sidebar-head">
                    <Logo />
                    <button type="button" className="icon-btn sidebar-close" aria-label="Close navigation" title="Close navigation" onClick={() => setOpen(false)}><X size={20} /></button>
                </div>
                <div className="owner-mode">
                    <span><ShieldCheck size={19} /></span>
                    <div><strong>Platform owner</strong><small>All-company control</small></div>
                </div>
                <nav className="sidebar-nav">
                    <div className="nav-group">
                        <div className="nav-label">SPANHAUL CONTROL</div>
                        {items.map((item) => {
                            const Icon = item.icon;
                            return (
                                <Link key={item.route} href={route(item.route)} className={`nav-item ${isActive(item.route) ? 'active' : ''}`}>
                                    <Icon size={19} /><span>{item.label}</span>
                                </Link>
                            );
                        })}
                    </div>
                </nav>
                <div className="sidebar-bottom">
                    <Link className="nav-item" href={route('profile.edit')}><Settings size={19} /><span>Owner settings</span></Link>
                    <div className="user-card">
                        <Avatar name={auth.user?.name} tone="amber" />
                        <div><strong>{auth.user?.name}</strong><span>Platform owner</span></div>
                        <button type="button" className="icon-btn" aria-label="Sign out" title="Sign out" onClick={() => router.post('/logout')}><ChevronRight size={18} /></button>
                    </div>
                </div>
            </aside>
            <div className="main-shell">
                <header className="topbar">
                    <button type="button" className="icon-btn menu-button" aria-label="Open navigation" title="Open navigation" onClick={() => setOpen(true)}><Menu size={22} /></button>
                    <form className="global-search" onSubmit={submitSearch}>
                        <Search size={18} />
                        <input
                            ref={searchInput}
                            value={term}
                            onChange={(event) => setTerm(event.target.value)}
                            placeholder="Search companies, staff, customers or packages"
                            aria-label="Search the platform"
                        />
                        {/Mac|iPhone|iPad|iPod/.test(navigator.userAgent) ? '⌘ K' : 'Ctrl K'}
                    </form>
                    <LanguageToggle className="app-lang-toggle topbar-lang" />
                    <div className="topbar-actions">
                        <span className="owner-global-badge"><Globe2 size={15} />All companies</span>
                    </div>
                </header>
                <main className="app-content">{children}</main>
            </div>
            <FlashToast message={toast} tone={toastTone} onClose={() => setToast('')} />
        </div>
    );
}
