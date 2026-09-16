import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import react from '@vitejs/plugin-react';

export default defineConfig({
    // Build for older phones: down-level modern JS (optional chaining, etc.)
    // so cheap/older Android browsers and in-app WebViews can run it.
    build: {
        target: 'es2015',
    },
    esbuild: {
        target: 'es2015',
    },
    resolve: {
        alias: {
            // The English dictionary is bundled (it is the fallback copy every
            // screen needs anyway); every OTHER language arrives at runtime from
            // HandleInertiaRequests via window.i18n / the page props. Importing
            // lang/*.json by glob would ship 中文 to the 100% of users who never
            // ask for it — roughly 16 KB of dead weight per bundle.
            '@lang-en': path.resolve(path.dirname(fileURLToPath(import.meta.url)), 'lang/en.json'),
        },
    },
    plugins: [
        laravel({
            input: 'resources/js/app.jsx',
            refresh: true,
        }),
        react(),
    ],
});
