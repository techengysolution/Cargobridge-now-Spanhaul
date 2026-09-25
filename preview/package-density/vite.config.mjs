import { fileURLToPath } from 'node:url';
import path from 'node:path';

const here = path.dirname(fileURLToPath(import.meta.url));

/* Mounts the REAL CustomerPackageRow with the app's own aliases, so what is
   measured is the component that ships. */
export default {
    root: here,
    resolve: {
        alias: {
            '@': path.resolve(here, '../../resources/js'),
            '@lang-en': path.resolve(here, '../../lang/en.json'),
            '@lang-zh': path.resolve(here, '../../lang/zh.json'),
        },
    },
    esbuild: {
        jsx: 'automatic',
        jsxImportSource: 'react',
    },
    define: {
        'process.env.NODE_ENV': JSON.stringify('production'),
    },
    build: {
        outDir: 'dist',
        emptyOutDir: true,
        minify: true,
        lib: {
            entry: path.join(here, 'main.jsx'),
            formats: ['iife'],
            name: 'DensityHarness',
            fileName: () => 'harness.js',
        },
    },
};
