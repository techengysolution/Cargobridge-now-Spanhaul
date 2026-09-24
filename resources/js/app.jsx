import '../css/app.css';
import '../css/public-site.css';
import './bootstrap';

import { createInertiaApp } from '@inertiajs/react';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createRoot } from 'react-dom/client';

const configuredName = import.meta.env.VITE_APP_NAME?.trim();
const legacyNames = ['laravel', 'cargobridge', 'cargo bridge'];
const appName = !configuredName || legacyNames.includes(configuredName.toLowerCase())
    ? 'Spanhaul'
    : configuredName;

createInertiaApp({
    title: title => {
        const pageTitle = String(title || '').trim();
        if (!pageTitle) return appName;
        return pageTitle.toLowerCase().includes(appName.toLowerCase())
            ? pageTitle
            : `${pageTitle} · ${appName}`;
    },
    resolve: (name) =>
        resolvePageComponent(
            `./Pages/${name}.jsx`,
            import.meta.glob('./Pages/**/*.jsx'),
        ),
    setup({ el, App, props }) {
        // Mirror the server's language onto window before the first render: the
        // Blade root already wrote the dictionary there for the noscript path,
        // and components resolve t() through page props first, window second.
        if (typeof window !== 'undefined' && props.initialPage?.props?.i18n) {
            window.i18n = { ...window.i18n, ...props.initialPage.props.i18n };
        }

        const root = createRoot(el);

        root.render(<App {...props} />);
    },
    progress: {
        color: '#C08A22',
    },
});
