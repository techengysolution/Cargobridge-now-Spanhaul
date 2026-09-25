/* Minimal @inertiajs/react for this harness only. The consolidation screen and
   the staff layout import from it; outside Laravel they need a stand-in that
   answers the same questions (who is signed in, what the flash says, what a
   form submit would send). It is aliased in at build time and never ships. */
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
    reload: () => {},
};

export function useForm(initial = {}) {
    const [data, setData] = useState(initial);
    const [processing] = useState(false);
    return {
        data,
        errors: {},
        processing,
        recentlySuccessful: false,
        isDirty: false,
        setData: (key, value) => setData(prev => (typeof key === 'string' ? { ...prev, [key]: value } : key)),
        clearErrors() {},
        reset() { setData(initial); },
        transform() {},
        submit(method, url) { visits.push({ method, url, data }); },
        get: (url) => visits.push({ method: 'get', url, data }),
        post: (url) => visits.push({ method: 'post', url, data }),
        put: (url) => visits.push({ method: 'put', url, data }),
        delete: (url) => visits.push({ method: 'delete', url, data }),
    };
}

export function useRemember(value) { return useState(value); }

/* The audit switches role per screen, because the same page shows different
   furniture to a warehouse clerk and to the owner. */
export const pageState = { auth: null };

export function usePage() {
    return {
        props: {
            auth: pageState.auth || {
                user: { id: 9, name: 'Ama Boateng', email: 'ama@goldfileds.test', role: 'company_admin' },
                company: { id: 4, name: 'Goldfileds Translog', cargo_detail_stage: 'china', brand_color: '#16324F' },
            },
            customer_portal: null,
            support_preview: null,
            flash: { success: null, error: null },
            errors: {},
            i18n: { locale: 'en', available: ['en', 'zh'], translations: {} },
            staff_alerts: { unread: 2 },
        },
        url: '/consolidations/2',
        component: 'Consolidations/Show',
        version: 'harness',
    };
}
