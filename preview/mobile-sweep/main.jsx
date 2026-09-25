/* Renders one page at a time on request, so the check can measure each screen
   the way a phone lays it out. The pages are the app's own components, loaded
   through Vite's dev transform, with the fixtures render-check.mjs uses. */
import { createRoot } from 'react-dom/client';
import { act } from 'react';

/* Ziggy's route() returns a String subclass with helpers the layouts use for
   the active-nav state; a plain string is not enough. */
class HarnessRoute extends String {
    current() { return false; }
    has() { return true; }
    valueOf() { return String(this); }
}
globalThis.route = (name, params) => {
    const id = params && typeof params === 'object' && 'id' in params ? params.id : params;
    return new HarnessRoute(id === undefined ? `/stub/${name}` : `/stub/${name}/${id}`);
};

const root = createRoot(document.getElementById('root'));
let current = null;

window.__mount = async (index) => {
    const page = window.__PAGES__[index];
    current = page.componentPath;
    root.render(null);
    try {
        const module = await import(/* @vite-ignore */ page.componentPath);
        await act(async () => { root.render(<module.default {...page.props} />); });
        await new Promise(resolve => setTimeout(resolve, 30));
        return { ok: true };
    } catch (error) {
        return { ok: false, error: String(error && error.message || error) };
    }
};

window.__current = () => current;
window.__count = () => window.__PAGES__.length;
