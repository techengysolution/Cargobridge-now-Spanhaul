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
    plugins: [
        laravel({
            input: 'resources/js/app.jsx',
            refresh: true,
        }),
        react(),
    ],
});
