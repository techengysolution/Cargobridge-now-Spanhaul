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
        const root = createRoot(el);

        root.render(<App {...props} />);
    },
    progress: {
        color: '#F2B33D',
    },
});
