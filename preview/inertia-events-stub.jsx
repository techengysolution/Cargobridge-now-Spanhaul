/* Test-only stub: records router.on listeners so verify-error-notice.mjs can fire them. */
const listeners = {};
export const router = {
    on(name, handler) {
        (listeners[name] ||= []).push(handler);
        return () => { listeners[name] = (listeners[name] || []).filter(h => h !== handler); };
    },
    post() {}, get() {}, visit() {},
};
export function fire(name, event) {
    (listeners[name] || []).forEach(h => h(event));
}
export function listenerCount(name) {
    return (listeners[name] || []).length;
}
export function Head() { return null; }
export function Link({ href, children, ...rest }) { return <a href={href} {...rest}>{children}</a>; }
export function usePage() { return { props: {} }; }
export function useForm(initial) { return { data: initial, setData() {}, post() {}, processing: false, errors: {} }; }
