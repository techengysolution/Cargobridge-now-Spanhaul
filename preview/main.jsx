import '../resources/css/app.css';
import '../resources/css/public-site.css';

import { createInertiaApp } from '@inertiajs/react';
import { createRoot } from 'react-dom/client';

import { NAV, buildPage, installRouteMock } from './mock.js';
import enDictionary from '../lang/en.json';

/* ════════════════════════════════════════════════════════════════════
   Preview entry — renders the REAL shipped page components from
   resources/js/Pages inside a genuine Inertia runtime, driven by mock
   page payloads instead of Laravel.

   Nothing here is part of the production bundle: vite.config.js only
   builds resources/js/app.jsx.
   ════════════════════════════════════════════════════════════════════ */

installRouteMock();

/* The real app gets its language from the Blade root (window.i18n) and from
   HandleInertiaRequests' shared props. The preview has neither, so seed the
   same shape: English, with both languages offered so the switcher renders. */
window.i18n = {
    locale: 'en',
    translations: enDictionary,
    available: [
        { code: 'en', name: 'English', native: 'English' },
        { code: 'zh', name: 'Chinese (simplified)', native: '中文' },
    ],
};

const PAGE_LOADERS = {
    Welcome: () => import('../resources/js/Pages/Welcome.jsx'),
    'Tracking/Show': () => import('../resources/js/Pages/Tracking/Show.jsx'),
    'Customer/Auth/Login': () => import('../resources/js/Pages/Customer/Auth/Login.jsx'),
    'Customer/Auth/Verify': () => import('../resources/js/Pages/Customer/Auth/Verify.jsx'),
    'Legal/Privacy': () => import('../resources/js/Pages/Legal/Privacy.jsx'),
    'Legal/Terms': () => import('../resources/js/Pages/Legal/Terms.jsx'),
    'Packages/Index': () => import('../resources/js/Pages/Packages/Index.jsx'),
};

const initialPage = buildPage(window.location.search);

createInertiaApp({
    id: 'app',
    page: initialPage,
    title: title => title || 'Spanhaul',
    resolve: name => (PAGE_LOADERS[name] || PAGE_LOADERS.Welcome)(),
    setup({ el, App, props }) {
        createRoot(el).render(<App {...props} />);
    },
    progress: { color: '#f2b33d' },
});

/** Floating page switcher, mounted outside the Inertia root. */
const current = new URLSearchParams(window.location.search).get('p') || 'welcome';
const mount = document.getElementById('preview-switcher');

createRoot(mount).render(
    <div className="cb-preview-banner">
        <span><strong>Preview</strong> · real components, mock data</span>
        <nav>
            {NAV.map(item => (
                <a
                    key={item.key}
                    href={`/?p=${item.key}`}
                    className={current === item.key || (current === 'tracking' && item.key === 'tracking') ? 'active' : ''}
                >
                    {item.label}
                </a>
            ))}
        </nav>
    </div>
);
