/* ════════════════════════════════════════════════════════════════════
   The mobile audit harness.

   Every page in resources/js/Pages is loaded here — all of them, via a glob —
   and the check drives this file in a real browser at phone width. Pages with
   a fixture render with real data; the rest render with empty props, which is
   still worth auditing because an empty state is a screen people see.

   The owner's rule is that this application has to look and feel best on a
   phone, so the audit measures what that means rather than admiring it:
   sideways scroll, elements past the right edge, tap targets smaller than a
   thumb, unreadable type, and overlaps.
   ════════════════════════════════════════════════════════════════════ */
import { createRoot } from 'react-dom/client';
import { pageState, visits } from '@inertiajs/react-stub';
import { FIXTURES, AUTH } from './fixtures.mjs';

/* Ziggy's route() returns a String subclass carrying .current()/.has(). */
class HarnessRoute extends String {
    current() { return false; }
    has() { return true; }
    valueOf() { return String(this); }
}
globalThis.route = (name, params) => {
    const id = params && typeof params === 'object' && 'id' in params ? params.id : params;
    return new HarnessRoute(id === undefined ? `/stub/${name}` : `/stub/${name}/${id}`);
};

/* The pattern is relative to THIS file: an absolute '/resources/js/...' glob is
   resolved from the vite root, which is the harness directory, and silently
   matches nothing — the bundle builds happily with a fraction of the pages. */
const modules = import.meta.glob('../../resources/js/Pages/**/*.jsx', { eager: true });

const pages = Object.keys(modules)
    .map((full) => {
        const relative = full.replace('../../resources/js/Pages/', '');
        return { relative, Component: modules[full].default, fixture: FIXTURES[relative] || null };
    })
    .filter(entry => typeof entry.Component === 'function')
    .sort((a, b) => a.relative.localeCompare(b.relative));

const root = createRoot(document.getElementById('root'));

window.__pages = pages.map(entry => ({ relative: entry.relative, hasFixture: Boolean(entry.fixture) }));

window.__render = (relative) => {
    const entry = pages.find(page => page.relative === relative);
    if (!entry) throw new Error(`no such page: ${relative}`);

    pageState.auth = AUTH[relative] || AUTH.default || null;

    const props = entry.fixture ? entry.fixture.props : {};
    root.render(<entry.Component {...props} />);
    return true;
};

/* What the page would have submitted. The Inertia stub records every visit —
   form posts included — so a harness can check the payload a screen sends
   without a server, a network, or a mocking library. */
window.__visits = visits;

/* The fixture's own props, for a harness that has to answer a request the page
   itself makes — the receiving desk's "Receive all" POST, for instance — and
   stay on the page afterwards. Read-only: it changes nothing. */
window.__fixtureProps = (relative) => {
    const entry = pages.find(page => page.relative === relative);
    return entry?.fixture?.props || {};
};

/* Some screens only exist after a tap: the AI preview on the receiving desk is
   one of them, and a block that only appears after a button is a block the
   static audit never measured. A fixture may therefore declare an `interact`
   step — a function that drives the page the way a person would — and the check
   calls it here, after the render and before it measures. */
window.__interact = async (relative) => {
    const entry = pages.find(page => page.relative === relative);
    const step = entry?.fixture?.interact;
    if (typeof step !== 'function') return false;
    await step();
    return true;
};

/* A first render so the page is never blank while the audit decides what to
   do — and because a component that throws on mount should throw immediately,
   in a message the check can print, rather than on the first navigation. */
window.__renderFirst = () => {
    const [first] = pages;
    root.render(<first.Component {...(first.fixture?.props || {})} />);
};
