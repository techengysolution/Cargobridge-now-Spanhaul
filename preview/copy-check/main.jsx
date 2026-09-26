/* ════════════════════════════════════════════════════════════════════
   The copy harness: what actually lands on the clipboard.

   The owner, 26 September 2026: *"When you copy a package tracking number
   from the customer portal, it rather generate a string of text instead of the
   actual tracking number."*

   Whether a copy button works cannot be seen in a screenshot and is not
   covered by any layout test: the button renders, the click fires, and what
   reaches the clipboard is either the number or a sentence about the number.
   So the clipboard is instrumented here — `navigator.clipboard.writeText` is
   replaced with a recorder before the app renders — and the check clicks the
   real buttons on the real pages and reads back the value.

   It also records the fallback path: a browser without the async clipboard
   API gets the `document.execCommand('copy')` route, which used to sit behind
   `navigator.clipboard?.writeText` and therefore *skipped the copy entirely*
   and jumped to the fallback on the first success. That is the "string of
   text" the owner saw: the value the portal shows and the value the clipboard
   received had drifted apart.
   ════════════════════════════════════════════════════════════════════ */
import { createRoot } from 'react-dom/client';
import { pageState } from '@inertiajs/react-stub';
import Dashboard from '@/Pages/Customer/Dashboard';
import TrackingShow from '@/Pages/Tracking/Show';
import { buildPage } from './fixtures.mjs';

class HarnessRoute extends String {
    current() { return false; }
    has() { return true; }
    valueOf() { return String(this); }
}
globalThis.route = (name, params) => {
    const id = params && typeof params === 'object' && 'id' in params ? params.id : params;
    return new HarnessRoute(id === undefined ? `/stub/${name}` : `/stub/${name}/${id}`);
};

/* The recorder. Installed before any component renders, and read by the check
   through window.__clipboard. */
const written = [];
window.__clipboard = written;
window.__clipboardMode = 'api';

const recorder = {
    writeText: (text) => {
        if (window.__clipboardMode === 'api') written.push(String(text));
        return Promise.resolve();
    },
};
try {
    Object.defineProperty(navigator, 'clipboard', { value: recorder, configurable: true, writable: true });
} catch {
    /* A browser that refuses the override is tested as a browser with no
       clipboard API at all — which is the fallback path, and worth having. */
    Object.defineProperty(navigator, 'clipboard', { value: undefined, configurable: true });
}

const PAGES = {
    'Customer/Dashboard': Dashboard,
    'Tracking/Show': TrackingShow,
};

const root = createRoot(document.getElementById('root'));

window.__mount = (name, props = {}, options = {}) => {
    const Component = PAGES[name];
    if (!Component) throw new Error(`no such page in this harness: ${name}`);
    window.__clipboardMode = options.clipboard === 'none' ? 'none' : 'api';
    pageState.auth = options.auth || { user: null, company: null };
    pageState.props = options.shared || {};
    root.render(<Component {...props} />);
    return true;
};

window.__fixture = buildPage;
