import { useEffect, useState } from 'react';

/**
 * Is the reader already inside the installed app?
 *
 * The owner, 26 September 2026, looking at the importer portal inside the
 * installed app: *"After the app has been installed, no need to have get the app
 * below the footer, is it?"* He is right — a button asking you to install the
 * thing you are already using is a dead end dressed as an invitation, and it is
 * the first thing you see when you scroll to the bottom of a screen you opened
 * from the home screen.
 *
 * Two ways the portal can know, and it uses both:
 *
 *  1. **It is running as the app.** A standalone window reports its display mode
 *     (`display-mode: standalone|minimal-ui|fullscreen`); iOS Safari, which
 *     predates that query, has set `navigator.standalone` since 2008.
 *  2. **It was installed on this browser.** Chrome fires `appinstalled` in the
 *     page that installed it, and a flag is kept from that moment — so the
 *     button does not reappear on the next visit to the same address in the
 *     same browser. (The flag is per origin, which is exactly right: installing
 *     the staff app must not hide the invite on the tracking address.)
 *
 * Deliberately NOT used: `navigator.getInstalledRelatedApps()`. It would catch
 * the "installed, but reading the site in a browser tab" case on Android, and it
 * costs a `related_applications` entry in the manifest — a change to the
 * document that installs the app, to remove a button. Not worth the risk; if the
 * owner ever wants it, that is a decision to take on purpose.
 */

const FLAG = 'spanhaul_app_installed';

/** True when the page itself is the installed app (any platform). */
export function isRunningAsApp() {
    if (typeof window === 'undefined') return false;

    try {
        const modes = ['standalone', 'minimal-ui', 'fullscreen'];
        if (modes.some(mode => window.matchMedia?.(`(display-mode: ${mode})`)?.matches)) return true;
    } catch {
        /* a browser without matchMedia is simply not running as an app */
    }

    // iOS: Safari has no display-mode query; the app window says so here.
    return window.navigator?.standalone === true;
}

/** True when this browser has the app installed (running it now, or installed it earlier). */
export function isInstalledApp() {
    if (typeof window === 'undefined') return false;

    if (isRunningAsApp()) return true;

    try {
        return window.localStorage?.getItem(FLAG) === '1';
    } catch {
        return false;
    }
}

/**
 * React binding for the two checks above: true while the reader is inside the
 * installed app or has installed it on this browser. Subscribes to
 * `appinstalled` and to display-mode changes, so the button disappears the
 * moment the install finishes rather than at the next page load.
 */
export function useInstalledApp() {
    const [installed, setInstalled] = useState(isInstalledApp);

    useEffect(() => {
        const remember = () => {
            try {
                window.localStorage?.setItem(FLAG, '1');
            } catch {
                /* private mode: the display-mode check still covers the app itself */
            }
            setInstalled(true);
        };

        if (isRunningAsApp()) remember();

        window.addEventListener('appinstalled', remember);

        let query = null;
        const onDisplayChange = event => {
            if (event?.matches) remember();
        };

        try {
            query = window.matchMedia?.('(display-mode: standalone)');
            query?.addEventListener?.('change', onDisplayChange);
        } catch {
            /* nothing to listen to */
        }

        return () => {
            window.removeEventListener('appinstalled', remember);
            try {
                query?.removeEventListener?.('change', onDisplayChange);
            } catch {
                /* already gone */
            }
        };
    }, []);

    return installed;
}
