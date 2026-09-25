import { fileURLToPath } from 'node:url';
import path from 'node:path';

const here = path.dirname(fileURLToPath(import.meta.url));

/* The harness renders the REAL component, from the repo's own source, so a
   change to ImporterPicker.jsx is what gets measured — not a copy of its
   markup that can drift. `@` resolves exactly as the app's vite config does. */
export default {
    root: here,
    resolve: {
        alias: {
            '@': path.resolve(here, '../../resources/js'),
            // the app aliases the dictionary into the bundle; the harness needs
            // the same two aliases or the component cannot load its strings
            '@lang-en': path.resolve(here, '../../lang/en.json'),
            '@lang-zh': path.resolve(here, '../../lang/zh.json'),
        },
    },
    /* React's production build asks Node for NODE_ENV; in a browser bundle that
       symbol does not exist, so it is defined here rather than shimmed at
       runtime. */
    /* JSX compiles to `jsx(...)` calls; without this the IIFE bundle looks for a
       global React that a library build does not create. */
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
            name: 'PickerHarness',
            fileName: () => 'harness.js',
        },
    },
};
