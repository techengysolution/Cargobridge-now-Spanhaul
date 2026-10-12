import { useState } from 'react';
import { Download, Share, SquarePlus, X } from 'lucide-react';
import { hasInstallableApp } from '@/Components/PublicSite';
import { useInstalledApp } from '@/lib/pwa';
import { t, tu } from '@/Hooks/useI18n';

/**
 * "Get the app" as a real action, not a hint.
 *
 * On Android and desktop one path installs the app: Chrome's own install dialog,
 * the one `beforeinstallprompt` hands us. `window.spanhaulInstall()` (app.blade.php)
 * opens that dialog where the browser has offered it, and otherwise names the
 * exact menu entry that installs the app.
 *
 * iPhone and iPad have no install prompt at all, so there the button opens a short
 * guide instead: tap Share, then Add to Home Screen.
 *
 * Login pages (companyOnly): the button appears only on a company's own sign-in
 * page, where `company` is passed. Generic sign-in pages show no install offer.
 * Owner decision, 11 Oct 2026 (docs/login-redesign-brief-20261011.md, sections 16-19).
 *
 * It renders nothing where there is no app to install, and nothing once this page
 * is already the installed app. Nothing here asks the browser to install: only a
 * tap does.
 */
export function isIosDevice() {
    if (typeof navigator === 'undefined') return false;
    const ua = navigator.userAgent || '';
    return /iPhone|iPad|iPod/.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
}

function IosInstallGuide({ company, onClose }) {
    const steps = [
        { icon: Share, text: tu('Tap the Share button at the bottom of Safari.') },
        { icon: SquarePlus, text: tu('Scroll down and tap Add to Home Screen.') },
        { icon: Download, text: tu('Tap Add in the top-right corner. Open the new icon from your home screen to sign in.') },
    ];

    return (
        <div
            role="dialog"
            aria-modal="true"
            aria-label={tu('Add to Home Screen')}
            style={{
                position: 'fixed', inset: 0, zIndex: 10000, background: 'rgba(0,0,0,0.45)',
                display: 'flex', alignItems: 'flex-end', justifyContent: 'center', padding: 16,
            }}
            onClick={onClose}
        >
            <div
                onClick={(event) => event.stopPropagation()}
                style={{
                    width: 'min(420px, 100%)', background: '#fff', color: '#1d1d1f', borderRadius: 16,
                    padding: '18px 20px 22px', boxShadow: '0 12px 40px rgba(0,0,0,0.3)',
                }}
            >
                <div style={{ display: 'flex', alignItems: 'center', gap: 12, marginBottom: 12 }}>
                    {company?.logo_data
                        ? <img src={company.logo_data} alt="" width="40" height="40" style={{ borderRadius: 8, objectFit: 'contain' }} />
                        : null}
                    <strong style={{ flex: 1, fontSize: 17 }}>
                        {tu('Add')} {company?.name || tu('this app')} {tu('to your home screen')}
                    </strong>
                    <button type="button" onClick={onClose} aria-label={tu('Close')} style={{ background: 'transparent', border: 0, padding: 4, cursor: 'pointer' }}>
                        <X size={20} />
                    </button>
                </div>
                <ol style={{ listStyle: 'none', padding: 0, margin: 0, display: 'grid', gap: 12 }}>
                    {steps.map((step, index) => {
                        const Icon = step.icon;
                        return (
                            <li key={index} style={{ display: 'flex', gap: 12, alignItems: 'flex-start', fontSize: 15, lineHeight: 1.4 }}>
                                <span style={{ width: 28, height: 28, borderRadius: 14, background: company?.brand_color || '#C08A22', color: '#fff', display: 'inline-flex', alignItems: 'center', justifyContent: 'center', flex: '0 0 28px', fontWeight: 700 }}>{index + 1}</span>
                                <span style={{ flex: 1 }}>{step.text}</span>
                                <Icon size={20} aria-hidden="true" />
                            </li>
                        );
                    })}
                </ol>
                <p style={{ margin: '14px 0 0', fontSize: 13, color: '#555' }}>
                    {tu('Safari is the only browser on iPhone that can add this app to your home screen.')}
                </p>
            </div>
        </div>
    );
}

export default function InstallAppButton({ className = '', label = null, iconSize = 19, companyOnly = false, company = null }) {
    const installed = useInstalledApp();
    const [guideOpen, setGuideOpen] = useState(false);

    // Generic sign-in pages: no company, no offer.
    if (companyOnly && !company) return null;
    if (installed) return null;

    const onCompanyPage = Boolean(company);
    const iosGuide = onCompanyPage && isIosDevice();

    // Android and desktop need the app's manifest on the page; iPhone does not
    // fire an install event, so the guide is offered whenever the company page is open.
    if (!iosGuide && !hasInstallableApp()) return null;

    const text = label || t('portal.get_app', null, 'Get the app');

    return (
        <>
            <button
                type="button"
                className={`install-app-button ${className}`.trim()}
                onClick={() => {
                    if (iosGuide) {
                        setGuideOpen(true);
                    } else if (typeof window !== 'undefined' && window.spanhaulInstall) {
                        window.spanhaulInstall();
                    }
                }}
                aria-label={text}
                title={text}
            >
                <Download size={iconSize} />
                <span>{text}</span>
            </button>
            {guideOpen && <IosInstallGuide company={company} onClose={() => setGuideOpen(false)} />}
        </>
    );
}
