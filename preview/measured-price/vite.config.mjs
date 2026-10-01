import { fileURLToPath } from 'node:url';
import path from 'node:path';

const here = path.dirname(fileURLToPath(import.meta.url));

/* Two pages, the app's own stylesheet, and the shared Inertia stand-in —
   aliased to the copy under preview/mobile-audit/ so there is ONE stub in the
   project and a fix to it reaches every harness at once. */
export default {
    root: here,
    resolve: {
        alias: {
            '@': path.resolve(here, '../../resources/js'),
            '@lang-en': path.resolve(here, '../../lang/en.json'),
            '@lang-zh': path.resolve(here, '../../lang/zh.json'),
            '@inertiajs/react': path.resolve(here, '../mobile-audit/inertia-stub.jsx'),
            '@inertiajs/react-stub': path.resolve(here, '../mobile-audit/inertia-stub.jsx'),
        },
    },
    esbuild: { jsx: 'automatic', jsxImportSource: 'react' },
    define: { 'process.env.NODE_ENV': JSON.stringify('production') },
    build: {
        outDir: 'dist',
        emptyOutDir: true,
        minify: true,
        chunkSizeWarningLimit: 4000,
        lib: { entry: path.join(here, 'main.jsx'), formats: ['iife'], name: 'MeasuredPrice', fileName: () => 'harness.js' },
    },
};
