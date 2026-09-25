/* Minimal @inertiajs/react for the mobile sweep. The pages and their layouts
   import from it; outside Laravel they need a stand-in that answers the same
   questions. The signed-in user is set per page by the check, because the same
   suite walks staff, owner and importer screens. */
import { useState } from 'react';

export function Head() { return null; }
export function Link({ href, children, ...rest }) {
    return <a href={href} onClick={event => event.preventDefault()} {...rest}>{children}</a>;
}

export const router = { get() {}, visit() {}, post() {}, reload() {} };

export function useForm(initial = {}) {
    const [data, setData] = useState(initial);
    return {
        data,
        errors: {},
        processing: false,
        recentlySuccessful: false,
        isDirty: false,
        setData: (key, value) => setData(prev => (typeof key === 'string' ? { ...prev, [key]: value } : key)),
        clearErrors() {}, reset() {}, transform() {},
        submit() {}, get() {}, post() {}, put() {}, delete() {},
    };
}

export function useRemember(value) { return useState(value); }

export function usePage() {
    return {
        props: {
            auth: globalThis.__AUTH__ || { user: null, company: null },
            customer_portal: null,
            support_preview: null,
            flash: { success: null, error: null },
            errors: {},
            i18n: { locale: 'en', available: ['en', 'zh'], translations: {} },
            staff_alerts: { unread: 2 },
        },
        url: '/',
        component: 'Sweep',
        version: 'sweep',
    };
}
