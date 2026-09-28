import { Download } from 'lucide-react';
import { hasInstallableApp } from '@/Components/PublicSite';
import { useInstalledApp } from '@/lib/pwa';
import { t } from '@/Hooks/useI18n';

/**
 * "Get the app" as a real action, not a hint.
 *
 * On Android one path installs the app: Chrome's own install dialog, the one
 * `beforeinstallprompt` hands us. The browser menu's "Add to Home screen" makes
 * a plain shortcut carrying a small Chrome badge instead — which is what the
 * owner found on his phone. Owner, 27 September 2026: "when I add the freight
 * app to home, it doesn't install, instead it only adds a shortcut to home
 * screen carrying a tiny chrome attachment to the carton logo."
 *
 * So every portal shell offers this row, and `window.spanhaulInstall()`
 * (app.blade.php) does the right thing on each platform: it opens Chrome's
 * install dialog when the browser has offered one, and otherwise names the
 * exact menu entry that installs the app — saying in the same breath which entry
 * only makes a shortcut.
 *
 * It renders nothing where there is no app to install (the marketing site serves
 * no manifest) and nothing once this page is already the installed app, on any
 * platform. Nothing here asks the browser to install: only a tap does.
 */
export default function InstallAppButton({ className = '', label = null, iconSize = 19 }) {
    const installed = useInstalledApp();

    if (!hasInstallableApp() || installed) return null;

    const text = label || t('portal.get_app', null, 'Get the app');

    return (
        <button
            type="button"
            className={`install-app-button ${className}`.trim()}
            onClick={() => {
                if (typeof window !== 'undefined' && window.spanhaulInstall) window.spanhaulInstall();
            }}
            aria-label={text}
            title={text}
        >
            <Download size={iconSize} />
            <span>{text}</span>
        </button>
    );
}
