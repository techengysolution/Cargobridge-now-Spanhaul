/* Minimal @inertiajs/react for the copy harness. Same stand-in the mobile
   audit uses, with one addition: the page's own props can be set per render
   (`pageState.props`), because the tracking page asks the shared props who is
   signed in — that is the difference between a tracking page that offers the
   way back to the portal and one that does not. */
import { useState } from 'react';

export function Head() { return null; }
export function Link({ href, children, ...rest }) {
    return <a href={href} onClick={event => event.preventDefault()} {...rest}>{children}</a>;
}

export const visits = [];
export const router = {
    get: (url, params, options) => visits.push({ method: 'get', url, params, options }),
    visit: (url, options) => visits.push({ method: 'visit', url, options }),
    post: (url, data, options) => visits.push({ method: 'post', url, data, options }),
    reload: () => { visits.push({ method: 'reload' }); },
    replace: (url, options) => visits.push({ method: 'replace', url, options }),
};

export function useForm(initial = {}) {
    const [data, setData] = useState(initial);
    return {
        data, errors: {}, processing: false, recentlySuccessful: false, isDirty: false,
        setData: (key, value) => setData(prev => (typeof key === 'string' ? { ...prev, [key]: value } : key)),
        clearErrors() {}, reset() { setData(initial); }, transform() {},
        submit(method, url) { visits.push({ method, url, data }); },
        get: (url) => visits.push({ method: 'get', url, data }),
        post: (url) => visits.push({ method: 'post', url, data }),
        put: (url) => visits.push({ method: 'put', url, data }),
        delete: (url) => visits.push({ method: 'delete', url, data }),
    };
}

export function useRemember(value) { return useState(value); }

export const pageState = { auth: null, props: {} };

export function usePage() {
    return {
        props: {
            auth: pageState.auth || { user: null, company: null },
            customer_portal: null,
            support_preview: null,
            flash: { success: null, error: null },
            errors: {},
            i18n: { locale: 'en', available: ['en', 'zh'], translations: {} },
            staff_alerts: null,
            ...pageState.props,
        },
        url: '/',
        component: 'harness',
        version: 'harness',
    };
}
