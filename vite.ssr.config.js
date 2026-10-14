import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';

const here = path.dirname(fileURLToPath(import.meta.url));

// Build-time only: bundles the prerender entry for node. Not used by the web app.
export default defineConfig({
    plugins: [react()],
    resolve: { alias: { '@': path.resolve(here, 'resources/js'), '@lang-en': path.resolve(here, 'lang/en.json') } },
    build: {
        ssr: 'resources/js/ssr.jsx',
        outDir: 'bootstrap/ssr-prerender',
        rollupOptions: { input: 'resources/js/ssr.jsx' },
        emptyOutDir: true,
    },
});
