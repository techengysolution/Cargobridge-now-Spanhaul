import { fileURLToPath } from 'node:url';
import path from 'node:path';

const here = path.dirname(fileURLToPath(import.meta.url));

/* Only the pages that carry a copy control, the real stylesheet, and the
   Inertia stand-in. Everything else is the app's own source. */
export default {
    root: here,
    resolve: {
        alias: {
            '@': path.resolve(here, '../../resources/js'),
            '@lang-en': path.resolve(here, '../../lang/en.json'),
            '@lang-zh': path.resolve(here, '../../lang/zh.json'),
            '@inertiajs/react': path.resolve(here, 'inertia-stub.jsx'),
            '@inertiajs/react-stub': path.resolve(here, 'inertia-stub.jsx'),
        },
    },
    esbuild: { jsx: 'automatic', jsxImportSource: 'react' },
    define: { 'process.env.NODE_ENV': JSON.stringify('production') },
    build: {
        outDir: 'dist', emptyOutDir: true, minify: true, chunkSizeWarningLimit: 4000,
        lib: { entry: path.join(here, 'main.jsx'), formats: ['iife'], name: 'CopyCheck', fileName: () => 'harness.js' },
    },
};
