import react from '@vitejs/plugin-react';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { defineConfig } from 'vite';

import { buildPage } from './preview/mock.js';

const root = path.dirname(fileURLToPath(import.meta.url));

/* ════════════════════════════════════════════════════════════════════
   Preview-only Vite config.

   The production build (vite.config.js) is untouched — this exists so
   the public pages can be opened in a browser without PHP, MySQL or a
   Laravel server running.

   Run with:  npm run preview
   ════════════════════════════════════════════════════════════════════ */

/**
 * Answers Inertia XHR requests with mock page payloads, and answers
 * form submissions with the 303 redirect Laravel would send. Without
 * this, clicking a Link or submitting a form in the preview would hit
 * the static dev server and break out of the SPA.
 */
function inertiaPreviewServer() {
    return {
        name: 'spanhaul-inertia-preview',
        configureServer(server) {
            server.middlewares.use((req, res, next) => {
                if (req.headers['x-inertia'] !== 'true') return next();

                const url = new URL(req.url, 'http://localhost');
                const page = buildPage(url.search);

                if (req.method !== 'GET' && req.method !== 'HEAD') {
                    res.writeHead(303, { Location: page.url });
                    res.end();
                    return;
                }

                res.writeHead(200, {
                    'Content-Type': 'application/json',
                    'X-Inertia': 'true',
                    Vary: 'X-Inertia',
                });
                res.end(JSON.stringify(page));
            });
        },
    };
}

export default defineConfig({
    root: path.join(root, 'preview'),
    resolve: {
        alias: {
            '@': path.join(root, 'resources/js'),
            // Kept in step with vite.config.js so the preview compiles the same
            // language lookup the production bundle does.
            '@lang-en': path.join(root, 'lang/en.json'),
        },
    },
    plugins: [react(), inertiaPreviewServer()],
    server: {
        host: '0.0.0.0',
        port: 5173,
        strictPort: true,
        allowedHosts: true,
        // HMR is disabled because the preview is served through a proxy
        // that does not upgrade the Vite websocket. Reload the page to
        // pick up edits.
        hmr: false,
    },
    build: { outDir: '../dist-preview', emptyOutDir: true },
});
