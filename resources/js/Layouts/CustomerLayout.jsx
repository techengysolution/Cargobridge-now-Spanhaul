import { Link, router, usePage } from '@inertiajs/react';
import { CircleHelp, Download, LayoutDashboard, LogOut, Menu, PackagePlus, X } from 'lucide-react';
import { useEffect, useState } from 'react';
import { FlashToast, Logo } from '@/Components/ProductUI';
import useModalAccessibility from '@/Hooks/useModalAccessibility';

export default function CustomerLayout({ children, onRegister, onProblem }) {
    useModalAccessibility();
    const { customer_portal, flash, support_preview } = usePage().props;
    const [open, setOpen] = useState(false);
    const [toast, setToast] = useState(flash?.success || '');

    // The shipping company this importer is signed in under. When it has
    // branding, the portal header carries the company logo + name + colour so
    // the importer recognises their company; otherwise Spanhaul branding stays.
    const company = customer_portal?.company || null;
    const brandColor = company?.brand_color || '#2563eb';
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
                    aria-label={open ? 'Close navigation' : 'Open navigation'}
                    aria-expanded={open}
                    onClick={() => setOpen(!open)}
                >
                    {open ? <X size={20} /> : <Menu size={20} />}
                </button>
                <nav className={open ? 'open' : ''} aria-label="Customer portal">
                    <Link className="active" href={route('customer.dashboard')}>
                        <LayoutDashboard size={16} />My shipments
                    </Link>
                    <button type="button" onClick={onRegister}>
                        <PackagePlus size={16} />Register package
                    </button>
                    <button type="button" onClick={onProblem}>
                        <CircleHelp size={16} />Get help
                    </button>
                </nav>
                <div className="customer-user">
                    <span>{customer_portal?.name?.split(' ').map(value => value[0]).slice(0, 2).join('')}</span>
                    <div>
                        <strong>{customer_portal?.name}</strong>
                        <small>{customer_portal?.phone}</small>
                    </div>
                    <button
                        type="button"
                        aria-label="Sign out"
                        title="Sign out"
                        onClick={() => router.post(route('customer.logout'))}
                    >
                        <LogOut size={17} />
                    </button>
                </div>
            </header>
            {support_preview?.type === 'customer' && (
                <div className="support-preview-banner customer-preview-banner">
                    <span>You are previewing this customer’s portal.</span>
                    <button type="button" onClick={() => router.post(route('support.exit-customer'))}>Return to owner portal</button>
                </div>
            )}
            <main className="customer-main">{children}</main>
            <footer className="customer-footer">
                <span>© 2026 Spanhaul</span>
                <span>Simple, secure shipment visibility</span>
                <button type="button" className="customer-get-app" onClick={() => window.spanhaulInstall && window.spanhaulInstall()}>
                    <Download size={13} /> Get the app
                </button>
            </footer>
            <FlashToast message={toast} onClose={() => setToast('')} />
        </div>
    );
}
