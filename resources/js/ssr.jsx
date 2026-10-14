// Build-time prerender entry. Renders the public marketing pages to HTML so
// crawlers and no-JavaScript visitors get the real content. Runs only during
// the prerender step (node), never inside a request.
import { createInertiaApp } from '@inertiajs/react';
import ReactDOMServer from 'react-dom/server';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';

export function renderPage(page) {
    return createInertiaApp({
        page,
        render: ReactDOMServer.renderToString,
        resolve: (name) =>
            resolvePageComponent(
                `./Pages/${name}.jsx`,
                import.meta.glob('./Pages/**/*.jsx'),
            ),
        setup: ({ App, props }) => <App {...props} />,
    });
}
