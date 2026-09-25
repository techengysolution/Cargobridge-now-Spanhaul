import path from 'node:path';
import { fileURLToPath } from 'node:url';
import react from '@vitejs/plugin-react';

const here = path.dirname(fileURLToPath(import.meta.url));
const repo = path.resolve(here, '../..');

/* A dev server, not a build: the sweep walks 50-odd pages, and Vite's transform
   on demand is what makes that affordable. The app's own aliases are mirrored
   so a page imports exactly what it imports in the bundle. */
export default {
    root: here,
    publicDir: false,
    resolve: {
        alias: {
            '@': path.resolve(repo, 'resources/js'),
            '@lang-en': path.resolve(repo, 'lang/en.json'),
            '@lang-zh': path.resolve(repo, 'lang/zh.json'),
            '@inertiajs/react': path.resolve(here, 'inertia-stub.jsx'),
        },
    },
    /* The app builds with @vitejs/plugin-react (the automatic JSX runtime), so
       the sweep uses it too — without it every page dies on "React is not
       defined". */
    plugins: [react()],
    /* Pre-bundled, because Vite discovers dependencies as it goes and reloads
       the page when the list changes — which happens in the middle of a sweep
       of 56 pages and destroys the browser context. Listing them up front keeps
       the run still. */
    optimizeDeps: {
        include: [
            'react', 'react-dom', 'react-dom/client', 'lucide-react',
            '@inertiajs/react', 'axios', '@zxing/library', 'qrcode.react',
        ],
    },
    server: {
        host: '127.0.0.1',
        port: 5199,
        fs: { allow: [repo] },
    },
};
