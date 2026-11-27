import { useEffect, useRef, useState } from 'react';

/* ════════════════════════════════════════════════════════════════════
   Minimal stand-in for @inertiajs/react, used ONLY by
   preview/render-check.mjs so the real page components can be executed
   in Node without a Laravel server.

   It records navigation and form submissions in `spy` so the check can
   assert that a page wires the right route with the right payload.
   It is aliased in at test time and is never part of any build.
   ════════════════════════════════════════════════════════════════════ */

export const spy = { submitted: [], navigated: [] };

export function resetSpy() {
    spy.submitted = [];
    spy.navigated = [];
}

export function Head({ children }) {
    return null;
}

export function Link({ href, children, ...rest }) {
    return (
        <a href={href} onClick={event => event.preventDefault()} {...rest}>
            {children}
        </a>
    );
}

export const router = {
    get(url, params, options) {
        spy.navigated.push({ method: 'get', url, params, options });
    },
    visit(url, options) {
        spy.navigated.push({ method: 'visit', url, options });
    },
    post(url, data, options) {
        spy.submitted.push({ url, data, options });
    },
};

export function useForm(initial = {}) {
    const [data, setDataState] = useState(initial);
    const [errors] = useState({});
    const [processing] = useState(false);
    const transform = useRef(value => value);

    return {
        data,
        errors,
        processing,
        recentlySuccessful: false,
        isDirty: true,
        setData(key, value) {
            setDataState(prev => (typeof key === 'string' ? { ...prev, [key]: value } : typeof key === 'function' ? key(prev) : key));
        },
        clearErrors() { /* no-op */ },
        reset(...keys) {
            setDataState(prev => {
                const next = { ...prev };
                (keys.length ? keys : Object.keys(prev)).forEach(k => { next[k] = initial[k]; });
                return next;
            });
        },
        transform(callback) { transform.current = callback; },
        submit(method, url, options) {
            spy.submitted.push({ method, url, data: transform.current(data), options });
        },
        get(url, options) {
            spy.submitted.push({ method: 'get', url, data: transform.current(data), options });
        },
        post(url, options) {
            spy.submitted.push({ method: 'post', url, data: (options && options.data) || transform.current(data), options });
        },
        put(url, options) {
            spy.submitted.push({ method: 'put', url, data: (options && options.data) || transform.current(data), options });
        },
        delete(url, options) {
            spy.submitted.push({ method: 'delete', url, data: (options && options.data) || transform.current(data), options });
        },
    };
}

/* The checker sets this before rendering a page that expects a signed-in
   user. It stays null for the public pages, exactly as in production. */
export const pageAuth = { current: null };

/* The company the signed-in user belongs to. It is null in every existing
   check (the pages that need one pass it as a prop); the menu harness sets it,
   because two staff menu items depend on the company's own settings — a
   company that does not weigh cargo on arrival must not be shown the desk that
   does. */
export const pageCompany = { current: null };

/**
 * Mirrors the `i18n` prop HandleInertiaRequests shares in the real app, so the
 * language checks below exercise the same lookup path components use
 * (page props first, window fallback second) instead of a stub-only shortcut.
 */
export const pageI18n = { locale: 'en', available: [], translations: {} };

export function usePage() {
    return {
        props: {
            auth: { user: pageAuth.current, company: pageCompany.current },
            customer_portal: null,
            support_preview: null,
            flash: { success: null, error: null },
            errors: {},
            i18n: pageI18n,
        },
        url: '/',
        component: 'Stub',
        version: 'test',
    };
}

export const useRemember = useState;

/** Mirrors the useEffect-only parts of Inertia's Head. */
export function useDocumentTitle() {
    useEffect(() => { /* no-op */ }, []);
}

export { useRef, useState };
