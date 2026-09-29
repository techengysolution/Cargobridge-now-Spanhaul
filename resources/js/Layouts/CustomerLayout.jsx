import { Link, router, usePage } from '@inertiajs/react';
import { Calculator, CircleHelp, Download, LayoutDashboard, LogOut, Menu, Package, PackagePlus, Receipt, X } from 'lucide-react';
import { useEffect, useState } from 'react';
import LanguageToggle from '@/Components/LanguageToggle';
import { FlashToast, Logo } from '@/Components/ProductUI';
import { hasInstallableApp } from '@/Components/PublicSite';
import { useInstalledApp } from '@/lib/pwa';
import { t, tu } from '@/Hooks/useI18n';
import useModalAccessibility from '@/Hooks/useModalAccessibility';

export default function CustomerLayout({ children, onRegister, onProblem }) {
    useModalAccessibility();
    // True inside the installed app, or on a browser that has installed it.
    const installedApp = useInstalledApp();
    const { customer_portal, flash, support_preview } = usePage().props;
    const [open, setOpen] = useState(false);
    const [toast, setToast] = useState(flash?.success || '');

    // The shipping company this importer is signed in under. When it has
    // branding, the portal header carries the company logo + name + colour so
    // the importer recognises their company; otherwise Spanhaul branding stays.
    const company = customer_portal?.company || null;
    const brandColor = company?.brand_color || '#16324F';
    const companyInitials = company?.name
        ?.split(' ').map((value) => value[0]).slice(0, 2).join('').toUpperCase() || '';

    useEffect(() => {
        if (flash?.success) {
            setToast(flash.success);
            const timer = setTimeout(() => setToast(''), 4200);
            return () => clearTimeout(timer);
        }
    }, [flash?.success]);

    return (
        <div className="customer-portal" style={{ '--portal-accent': brandColor }}>
            <header className="customer-header">
                {company ? (
                    <div className="customer-header-brand" title={company.name}>
                        {company.logo_data
                            ? <img className="customer-header-logo" src={company.logo_data} alt={`${company.name} logo`} />
                            : <span className="customer-header-logo-fallback" style={{ background: brandColor }}>{companyInitials}</span>}
                        <span className="customer-header-brand-name">{company.name}</span>
                    </div>
                ) : <Logo dark={false} />}
                <button
                    type="button"
                    className="customer-menu-button"
                    aria-label={open ? t('portal.close_nav', null, 'Close navigation') : t('portal.open_nav', null, 'Open navigation')}
                    aria-expanded={open}
                    onClick={() => setOpen(!open)}
                >
                    {open ? <X size={20} /> : <Menu size={20} />}
                </button>
                {/* Five groups in every portal, named after the job (owner, 28 Sep
                    2026). The customer's three are shorter words for the same
                    three ideas. Nothing here is a new page: these are the same
                    doors, grouped — and "Report a problem" is finally the same
                    door as "Help & replies" instead of a second one that only
                    worked while the dashboard was on screen. */}
                <nav className={open ? 'open' : ''} aria-label={t('portal.nav', null, 'Customer portal')}>
                    <div className="nav-group">
                        <div className="nav-label">{t('portal.nav_group_my_cargo', null, 'MY CARGO')}</div>
                        <Link className={route().current('customer.dashboard') ? 'active' : ''} href={route('customer.dashboard')}>
                            <LayoutDashboard size={16} />{t('portal.shipments', null, 'My shipments')}
                        </Link>
                        <Link className={route().current('customer.packages.index') ? 'active' : ''} href={route('customer.packages.index')}>
                            <Package size={16} />{t('portal.all_packages', null, 'All packages')}
                        </Link>
                        {/* Registration is a form that lives on the dashboard, so on
                            any other page this has to send them there rather than do
                            nothing — the old button was wired only on the dashboard
                            and was quietly dead everywhere else. */}
                        <button type="button" onClick={() => (onRegister ? onRegister() : router.visit(route('customer.dashboard')))}>
                            <PackagePlus size={16} />{t('portal.register', null, 'Register package')}
                        </button>
                    </div>
                    <div className="nav-group">
                        <div className="nav-label">{t('portal.nav_group_paperwork', null, 'PAPERWORK')}</div>
                        <Link className={route().current('customer.documents.index') ? 'active' : ''} href={route('customer.documents.index')}>
                            <Receipt size={16} />{t('portal.documents', null, 'Documents & receipts')}
                        </Link>
                    </div>
                    <div className="nav-group">
                        <div className="nav-label">{t('portal.nav_group_help', null, 'HELP')}</div>
                        <Link className={route().current('customer.problems.index') ? 'active' : ''} href={route('customer.problems.index')}>
                            <CircleHelp size={16} />{t('portal.ask_office', null, 'Ask the office')}
                        </Link>
                        <Link className={route().current('customer.estimates.index') ? 'active' : ''} href={route('customer.estimates.index')}>
                            <Calculator size={16} />{t('portal.estimates', null, 'What it will cost')}
                        </Link>
                    </div>
                </nav>
                {/* The importer's language is remembered on their own record, so
                    switching here follows them to any other device. */}
                <LanguageToggle className="app-lang-toggle" />
                <div className="customer-user">
                    <span>{customer_portal?.name?.split(' ').map(value => value[0]).slice(0, 2).join('')}</span>
                    <div>
                        <strong>{customer_portal?.name}</strong>
                        <small>{customer_portal?.phone}</small>
                    </div>
                    <button
                        type="button"
                        aria-label={t('portal.signout', null, 'Sign out')}
                        title={t('portal.signout', null, 'Sign out')}
                        onClick={() => router.post(route('customer.logout'))}
                    >
                        <LogOut size={17} />
                    </button>
                </div>
            </header>
            {support_preview?.type === 'customer' && (
                <div className="support-preview-banner customer-preview-banner">
                    <span>
                        {support_preview.initiated_by === 'staff'
                            ? (support_preview.chained_owner
                                ? tu("You are previewing this customer’s portal as staff :value1 (owner → staff → customer chain for training).", { value1: support_preview.staff_name || '' })
                                : tu("You are previewing this customer’s portal as staff :value1.", { value1: support_preview.staff_name || '' }))
                            : t('portal.previewing', null, 'You are previewing this customer’s portal.')}
                    </span>
                    {support_preview.initiated_by === 'staff' ? (
                        <button type="button" onClick={() => router.post(route('support.exit-customer-to-staff'))}>{t('portal.return_staff', null, 'Return to staff portal')}</button>
                    ) : (
                        <button type="button" onClick={() => router.post(route('support.exit-customer'))}>{t('portal.return_owner', null, 'Return to owner portal')}</button>
                    )}
                </div>
            )}
            <main className="customer-main">{children}</main>
            <footer className="customer-footer">
                <span>{tu("© 2026 Spanhaul")}</span>
                <span>{t('portal.foot_line', null, 'Secure shipment visibility')}</span>
                {/* Only where there is an app to get — the server decides, by
                    rendering the manifest link or not (see app.blade.php) — and
                    not once it has been got. Owner, 26 September 2026, reading
                    this footer inside the installed app: "After the app has been
                    installed, no need to have get the app below the footer, is
                    it?" It is not. */}
                {hasInstallableApp() && !installedApp && (
                    <button type="button" className="customer-get-app" onClick={() => window.spanhaulInstall && window.spanhaulInstall()}>
                        <Download size={13} /> {t('portal.get_app', null, 'Get the app')}
                    </button>
                )}
            </footer>
            <FlashToast message={toast} onClose={() => setToast('')} />
        </div>
    );
}
