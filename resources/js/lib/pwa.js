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

const DISPLAY_MODES = ['standalone', 'minimal-ui', 'fullscreen'];

/** The live media queries for those modes, for anything that must react to them. */
function displayModeQueries() {
    if (typeof window === 'undefined' || !window.matchMedia) return [];

    return DISPLAY_MODES
        .map(mode => {
            try {
                return window.matchMedia(`(display-mode: ${mode})`);
            } catch {
                return null;
            }
        })
        .filter(Boolean);
}

/** True when the page itself is the installed app (any platform). */
export function isRunningAsApp() {
    if (typeof window === 'undefined') return false;

    if (displayModeQueries().some(query => query.matches)) return true;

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
 * Reactive answer to "is this page being displayed AS the app?" — the standalone
 * window an installed icon opens, on iOS navigator.standalone, or full screen.
 *
 * Separate from useInstalledApp() on purpose: that one also becomes true after an
 * install has happened even in a normal tab, which is right for hiding an invite
 * and wrong for anything that should only appear inside the app window.
 */
export function useRunningAsApp() {
    const [running, setRunning] = useState(isRunningAsApp());

    useEffect(() => {
        const sync = () => setRunning(isRunningAsApp());
        sync();
        const queries = displayModeQueries();
        queries.forEach((query) => query.addEventListener?.('change', sync));
        return () => queries.forEach((query) => query.removeEventListener?.('change', sync));
    }, []);

    return running;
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

        const onDisplayChange = event => {
            if (event?.matches) remember();
        };
        const queries = displayModeQueries();
        queries.forEach(query => query.addEventListener?.('change', onDisplayChange));

        return () => {
            window.removeEventListener('appinstalled', remember);
            queries.forEach(query => query.removeEventListener?.('change', onDisplayChange));
        };
    }, []);

    return installed;
}
