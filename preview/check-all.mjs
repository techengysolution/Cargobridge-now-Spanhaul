/* ════════════════════════════════════════════════════════════════════
   Every browser harness, in one command.

     cd preview && npm i              # once per machine (puppeteer + Chrome)
     node check-all.mjs

   Each harness under preview/ reproduces one class of defect that only shows
   in a browser: a table hidden on a phone, a panel anchored to the wrong box,
   a picker that cannot be typed into. They are separate, runnable on their
   own, and this runs them all so a change cannot quietly break one.

   Setup it assumes:
     · npm i in preview/  (puppeteer)
     · the app built once: cd .. && npm run build   (the real stylesheet)
     · for importer-picker, its component bundle: npx vite build --config …
   ════════════════════════════════════════════════════════════════════ */

import { spawnSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const here = path.dirname(fileURLToPath(import.meta.url));
const repo = path.resolve(here, '..');
const only = process.argv.slice(2).filter(a => !a.startsWith('-'));

const harnesses = fs.readdirSync(here, { withFileTypes: true })
    .filter(e => e.isDirectory() && fs.existsSync(path.join(here, e.name, 'check.mjs')))
    .map(e => e.name)
    .filter(name => only.length === 0 || only.includes(name))
    .sort();

if (harnesses.length === 0) {
    console.error('no harnesses found');
    process.exit(2);
}

const built = fs.existsSync(path.join(repo, 'public/build/assets'));
if (!built) {
    console.error('public/build/assets is missing — run `npm run build` in the repo first');
    process.exit(2);
}

let failed = [];
for (const name of harnesses) {
    const dir = path.join(here, name);
    const vite = path.join(dir, 'vite.config.mjs');
    if (fs.existsSync(vite)) {
        const build = spawnSync('npx', ['vite', 'build', '--config', `preview/${name}/vite.config.mjs`], {
            cwd: repo, encoding: 'utf8', shell: false,
        });
        if (build.status !== 0) {
            failed.push(`${name} (bundle failed)`);
            console.log(`\n── ${name} — BUNDLE FAILED\n${(build.stderr || build.stdout || '').split('\n').slice(-6).join('\n')}`);
            continue;
        }
    }

    console.log(`\n── ${name}`);
    const run = spawnSync('node', ['check.mjs'], { cwd: dir, encoding: 'utf8' });
    const out = (run.stdout || '') + (run.stderr || '');
    console.log(out.trimEnd().split('\n').slice(-3).join('\n'));
    if (run.status !== 0) failed.push(name);
}

console.log(`\n${failed.length === 0
    ? `ALL PASS — ${harnesses.length} harnesses: ${harnesses.join(', ')}`
    : `FAILED: ${failed.join(', ')}`}`);

process.exit(failed.length === 0 ? 0 : 1);
