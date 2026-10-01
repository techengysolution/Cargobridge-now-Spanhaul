/* Minimal @inertiajs/react for this harness only. The consolidation screen and
   the staff layout import from it; outside Laravel they need a stand-in that
   answers the same questions (who is signed in, what the flash says, what a
   form submit would send). It is aliased in at build time and never ships. */
import { useRef, useState } from 'react';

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
    /* The real hook keeps the transform in a ref, RETURNS THE FORM from
       transform() so calls chain, and applies the transform when the visit is
       sent. The stub does the same, because a stub that is easier than the real
       thing hides defects instead of finding them: a chained
       `form.transform(...).post(...)` threw here while working in production. */
    const transformRef = useRef((payload) => payload);

    const form = {
        data,
        errors: {},
        processing,
        recentlySuccessful: false,
        isDirty: false,
        setData: (key, value) => setData(prev => (typeof key === 'string' ? { ...prev, [key]: value } : key)),
        clearErrors() {},
        reset() { setData(initial); },
        transform(callback) { transformRef.current = callback; return form; },
        submit(method, url) { visits.push({ method, url, data: transformRef.current(data) }); },
        get: (url) => visits.push({ method: 'get', url, data: transformRef.current(data) }),
        post: (url) => visits.push({ method: 'post', url, data: transformRef.current(data) }),
        put: (url) => visits.push({ method: 'put', url, data: transformRef.current(data) }),
        delete: (url) => visits.push({ method: 'delete', url, data: transformRef.current(data) }),
    };

    return form;
}

export function useRemember(value) { return useState(value); }

/* The audit switches role per screen, because the same page shows different
   furniture to a warehouse clerk and to the owner.
   `props` is the second thing a harness may need to set: a page that renders a
   panel from a FLASH (the receiving desk's "just verified" block, Ghana's
   "details saved") reads it from usePage().props, and a check that cannot set a
   flash can only ever test the panel's absence. Additive: with nothing set,
   the defaults below are exactly what they were before. */
export const pageState = { auth: null, props: null };

export function usePage() {
    return {
        props: {
            ...(pageState.props || {}),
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
