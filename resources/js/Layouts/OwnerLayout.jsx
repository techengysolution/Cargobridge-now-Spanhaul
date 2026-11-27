import { Link, router, usePage } from '@inertiajs/react';
import { Activity, BarChart3, Bell, Building2, ChevronRight, Globe2, History, Inbox, LayoutDashboard, Menu, MessageCircle, PackageSearch, Search, Settings, ShieldCheck, Users, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import InstallAppButton from '@/Components/InstallAppButton';
import { Avatar, FlashToast, Logo } from '@/Components/ProductUI';
import useModalAccessibility from '@/Hooks/useModalAccessibility';
import LanguageToggle from '@/Components/LanguageToggle';
import { t, tu } from '@/Hooks/useI18n';

/*
 * The same five groups as the other two portals (owner, 28 September 2026:
 * "Let make the system more organized and simple to relate, use and navigate").
 * The control panel was nine flat items, where "Monitoring" and "Activity log"
 * read as two names for one question and the WhatsApp connection sat in the
 * middle of the reports. Named after the job, in the same order everywhere, so
 * moving between the three portals stops being a re-learning exercise.
 *
 * "All notifications" becomes "Messages sent" for the same reason it did in the
 * staff portal: the log of what we sent is not the list of things needing
 * attention, and the two names were almost identical.
 */
const groups = [
    {
        label: tu("PLATFORM"),
        items: [
            { route: 'owner.dashboard', label: tu("Platform overview"), icon: LayoutDashboard },
            { route: 'owner.monitoring.index', label: tu('Monitoring'), icon: Activity },
        ],
    },
    {
        label: tu("COMPANIES"),
        items: [
            { route: 'owner.companies.index', label: tu("Shipping companies"), icon: Building2 },
            { route: 'owner.sales-enquiries.index', label: tu("Sales enquiries"), icon: Inbox },
            { route: 'owner.staff.index', label: tu("All staff"), icon: Users },
        ],
    },
    {
        label: tu("CARGO"),
        items: [
            { route: 'owner.shipments.index', label: tu("All shipments"), icon: PackageSearch },
        ],
    },
    {
        label: tu("RECORDS"),
        items: [
            { route: 'owner.notifications.index', label: tu("Messages sent"), icon: Bell },
            { route: 'owner.activity.index', label: tu("Activity log"), icon: History },
            { route: 'owner.reports.index', label: tu('Reports'), icon: BarChart3 },
        ],
    },
    {
        label: tu("SETUP"),
        items: [
            { route: 'owner.integrations.whatsapp', label: tu("WhatsApp connection"), icon: MessageCircle },
        ],
    },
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
                    <button type="button" className="icon-btn sidebar-close" aria-label={tu("Close navigation")} title={tu("Close navigation")} onClick={() => setOpen(false)}><X size={20} /></button>
                </div>
                <div className="owner-mode">
                    <span><ShieldCheck size={19} /></span>
                    <div><strong>{tu("Platform owner")}</strong><small>{tu("All-company control")}</small></div>
                </div>
                <nav className="sidebar-nav">
                    {groups.map((group) => (
                        <div className="nav-group" key={group.label}>
                            <div className="nav-label">{group.label}</div>
                            {group.items.map((item) => {
                                const Icon = item.icon;
                                return (
                                    <Link key={item.route} href={route(item.route)} className={`nav-item ${isActive(item.route) ? 'active' : ''}`}>
                                        <Icon size={19} /><span>{item.label}</span>
                                    </Link>
                                );
                            })}
                        </div>
                    ))}
                </nav>
                <div className="sidebar-bottom">
                    <InstallAppButton />
                    <Link className="nav-item" href={route('profile.edit')}><Settings size={19} /><span>{tu("Owner settings")}</span></Link>
                    <div className="user-card">
                        <Avatar name={auth.user?.name} tone="amber" />
                        <div><strong>{auth.user?.name}</strong><span>{tu("Platform owner")}</span></div>
                        <button type="button" className="icon-btn" aria-label={tu("Sign out")} title={tu("Sign out")} onClick={() => router.post('/logout')}><ChevronRight size={18} /></button>
                    </div>
                </div>
            </aside>
            <div className="main-shell">
                <header className="topbar">
                    <button type="button" className="icon-btn menu-button" aria-label={tu("Open navigation")} title={tu("Open navigation")} onClick={() => setOpen(true)}><Menu size={22} /></button>
                    <form className="global-search" onSubmit={submitSearch}>
                        <Search size={18} />
                        <input
                            ref={searchInput}
                            value={term}
                            onChange={(event) => setTerm(event.target.value)}
                            placeholder={t('owner.search_placeholder', null, 'Search…')}
                            aria-label={tu("Search the platform")}
                        />
                        <span className="search-shortcut">{/Mac|iPhone|iPad|iPod/.test(navigator.userAgent) ? '⌘ K' : tu("Ctrl K")}</span>
                    </form>
                    <LanguageToggle className="app-lang-toggle topbar-lang" />
                    <div className="topbar-actions">
                        <span className="owner-global-badge"><Globe2 size={15} />{tu("All companies")}</span>
                    </div>
                </header>
                <main className="app-content">{children}</main>
            </div>
            <FlashToast message={toast} tone={toastTone} onClose={() => setToast('')} />
        </div>
    );
}
