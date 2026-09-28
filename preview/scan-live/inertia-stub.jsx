/* Just enough of @inertiajs/react for a component that only uses usePage. */
export function usePage() {
    return { props: { auth: { user: { role: 'china_warehouse' } } } };
}
export default { visit() {}, post() {}, get() {} };
