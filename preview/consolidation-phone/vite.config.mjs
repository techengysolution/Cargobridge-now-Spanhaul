import { fileURLToPath } from 'node:url';
import path from 'node:path';

const here = path.dirname(fileURLToPath(import.meta.url));

/* The real page and the real stylesheet. `@inertiajs/react` is aliased to a
   stand-in so the component can render outside Laravel; everything else is the
   app's own source, so what is measured is what ships. */
export default {
    root: here,
    resolve: {
        alias: {
            '@': path.resolve(here, '../../resources/js'),
            '@lang-en': path.resolve(here, '../../lang/en.json'),
            '@lang-zh': path.resolve(here, '../../lang/zh.json'),
            '@inertiajs/react': path.resolve(here, 'inertia-stub.jsx'),
        },
    },
    esbuild: { jsx: 'automatic', jsxImportSource: 'react' },
    define: { 'process.env.NODE_ENV': JSON.stringify('production') },
    build: {
        outDir: 'dist',
        emptyOutDir: true,
        minify: true,
        lib: { entry: path.join(here, 'main.jsx'), formats: ['iife'], name: 'ConsolidationHarness', fileName: () => 'harness.js' },
    },
};
