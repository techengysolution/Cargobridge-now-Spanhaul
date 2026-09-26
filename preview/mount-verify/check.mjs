/* ════════════════════════════════════════════════════════════════════
   The contract between a page and the screen it is supposed to draw.

     node check.mjs                 # verify; exits non-zero on a break
     node check.mjs --quiet         # only the failures

   Why this exists. On 26 September 2026 the importer's new estimates page was
   sent `estimate` by its controller while the page read `estimates`; the page
   drew a blank calculator and the whole browser battery — nine harnesses, three
   hundred checks — still passed, because every one of them hands the component
   props *it* chose. A page can be perfectly healthy in a test and empty in
   production, and no amount of rendering finds that. What finds it is reading
   the two sides and comparing them.

   So this harness reads the two sides:

     · every `Inertia::render('X', [...])` in app/ — the component name and the
       prop names the controller actually sends, including props a controller
       builds in a variable first (`$common['x'] = …`);
     · every page component in resources/js/Pages — the props it destructures;
     · the always-shared props in HandleInertiaRequests::share();
     · every literal route('name') in the front end against the names the route
       files define.

   It fails when a page asks for something nobody sends, when a page does not
   exist, or when the front end calls a route that is not defined — the three
   ways a screen goes blank for a customer while the build stays green.

   It renders nothing, so it is fast and needs no browser: mount-verify is the
   cheap check that runs before the expensive ones.
   ════════════════════════════════════════════════════════════════════ */

import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const here = path.dirname(fileURLToPath(import.meta.url));
/* `--root` exists for the self-test below, which points the whole harness at a
   throwaway tree to prove it fails when it should. */
const rootArgument = process.argv.find((argument) => argument.startsWith('--root='));
const repo = rootArgument ? path.resolve(rootArgument.split('=')[1]) : path.resolve(here, '../..');
const quiet = process.argv.includes('--quiet');
const promisesChecked = !process.argv.includes('--skip-promises');

/* ════════════════════════════════════════════════════════════════════
   The self-test: a checker that cannot fail is decoration.

     node check.mjs --self-test

   It builds two throwaway trees — one broken the way the estimates page was
   broken (a page reading a prop nobody sends), one perfectly healthy — runs
   this same script against each, and asserts that the broken one fails on
   exactly that and the healthy one passes. Run it after editing anything
   below this line.
   ════════════════════════════════════════════════════════════════════ */
if (process.argv.includes('--self-test')) {
    const write = (root, relative, contents) => {
        const file = path.join(root, relative);
        fs.mkdirSync(path.dirname(file), { recursive: true });
        fs.writeFileSync(file, contents);
    };
    const tree = (broken) => {
        const root = fs.mkdtempSync(path.join(os.tmpdir(), 'mount-verify-'));
        write(root, 'app/Http/Middleware/HandleInertiaRequests.php', "<?php\nclass X { public function share() { return [\n'shared_bit' => 1,\n]; } }\n");
        write(root, 'routes/web.php', "<?php\nRoute::get('/here', [ToyController::class, 'index'])->name('toy.index');\n");
        write(root, 'app/Http/Controllers/ToyController.php', broken
            ? "<?php\nclass ToyController { public function index() {\n  // the page reads `wanted`, the controller sends `given`\n  return Inertia::render('Toy/Page', ['given' => ['a'], 'shared_bit' => false]);\n} }\n"
            : "<?php\nclass ToyController { public function index() {\n  $props = ['wanted' => ['a']];\n  $props['added_later'] = 1;\n  return Inertia::render('Toy/Page', $props);\n} }\n");
        write(root, 'resources/js/Pages/Toy/Page.jsx', "import { route } from '@inertiajs/react';\nexport default function Page({ wanted = [], added_later = null }) {\n  return route('toy.index');\n}\n");
        if (broken) write(root, 'resources/js/Pages/Toy/Orphan.jsx', "export default function Orphan({ nothing = null }) {\n  return route('toy.nonexistent');\n}\n");
        return root;
    };

    const run = (root) => {
        try {
            return { code: 0, output: execFileSync(process.execPath, [path.join(here, 'check.mjs'), `--root=${root}`, '--skip-promises'], { encoding: 'utf8' }) };
        } catch (error) {
            return { code: error.status ?? 1, output: `${error.stdout ?? ''}${error.stderr ?? ''}` };
        }
    };

    const broken = run(tree(true));
    const healthy = run(tree(false));
    const problems = [];
    if (broken.code === 0) problems.push('the broken tree passed — a page reading a prop nobody sends is not caught');
    if (!broken.output.includes('MISSING wanted')) problems.push('the broken tree did not name the missing prop');
    if (!broken.output.includes("route('toy.nonexistent')")) problems.push('the broken tree did not catch an undefined route name');
    if (!/no controller renders: Toy\/Orphan/.test(broken.output)) problems.push('the broken tree did not report the unreachable page');
    if (healthy.code !== 0) problems.push(`the healthy tree failed:\n${healthy.output}`);

    if (problems.length) {
        console.log('SELF-TEST FAILED');
        for (const problem of problems) console.log(`  ✗ ${problem}`);
        process.exit(1);
    }
    console.log('PASS — the self-test breaks a page on purpose and this harness catches it (missing prop, undefined route, unreachable page), and leaves a healthy tree alone.');
    process.exit(0);
}

const read = (file) => fs.readFileSync(file, 'utf8');

/* ── PHP, read as code rather than as text ────────────────────────────────
   One pass, quote-aware: `//` inside a string is not a comment, and an
   apostrophe inside a comment does not open a string. Both of those exist in
   these controllers ("// the importer's records", URLs, "don't"), and reading
   them the naive way invented prop lists that were simply wrong. */
const phpClean = (source) => {
    let out = '';
    for (let i = 0; i < source.length; i += 1) {
        const char = source[i];
        const next = source[i + 1];
        if (char === '/' && next === '/') { while (i < source.length && source[i] !== '\n') i += 1; out += '\n'; continue; }
        if (char === '#') { while (i < source.length && source[i] !== '\n') i += 1; out += '\n'; continue; }
        if (char === '/' && next === '*') {
            i += 2;
            while (i < source.length && !(source[i] === '*' && source[i + 1] === '/')) i += 1;
            i += 1;
            continue;
        }
        if (char === "'" || char === '"') {
            const quote = char;
            out += char;
            for (i += 1; i < source.length; i += 1) {
                out += source[i];
                if (source[i] === '\\') { i += 1; out += source[i]; continue; }
                if (source[i] === quote) break;
            }
            continue;
        }
        out += char;
    }
    return out;
};

/** The index of the bracket that closes the one at `start`, string-aware. */
const closeOf = (source, start) => {
    let depth = 0;
    for (let i = start; i < source.length; i += 1) {
        const char = source[i];
        if (char === "'" || char === '"') {
            const quote = char;
            for (i += 1; i < source.length; i += 1) {
                if (source[i] === '\\') { i += 1; continue; }
                if (source[i] === quote) break;
            }
            continue;
        }
        if (char === '[' || char === '(' || char === '{') depth += 1;
        else if (char === ']' || char === ')' || char === '}') {
            depth -= 1;
            if (depth === 0) return i;
        }
    }
    return -1;
};

/** Array literal (brackets included) → the keys at its own level. */
const arrayKeys = (literal) => {
    const keys = new Set();
    let depth = 0;
    for (let i = 0; i < literal.length; i += 1) {
        const char = literal[i];
        if (char === "'" || char === '"') {
            const quote = char;
            const from = i + 1;
            for (i += 1; i < literal.length; i += 1) {
                if (literal[i] === '\\') { i += 1; continue; }
                if (literal[i] === quote) break;
            }
            const text = literal.slice(from, i);
            if (depth === 1 && /^\s*=>/.test(literal.slice(i + 1))) keys.add(text);
            continue;
        }
        if (char === '[' || char === '(' || char === '{') depth += 1;
        else if (char === ']' || char === ')' || char === '}') depth -= 1;
    }
    return keys;
};

const phpFiles = (dir) => {
    const found = [];
    for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
        const full = path.join(dir, entry.name);
        if (entry.isDirectory()) found.push(...phpFiles(full));
        else if (entry.name.endsWith('.php')) found.push(full);
    }
    return found;
};

/* ── the controller side ──────────────────────────────────────────────── */
/** Props a controller sends: inline array, or a variable it filled earlier. */
const propsOf = (code, argStart, argEnd) => {
    const argument = code.slice(argStart, argEnd).trim();
    if (argument.startsWith('[')) {
        const end = closeOf(argument, 0);
        return { keys: [...arrayKeys(argument.slice(0, end + 1))], how: 'inline array' };
    }
    const name = argument.match(/^\$(\w+)/);
    if (!name) return { keys: [], how: `unreadable argument: ${argument.slice(0, 40)}` };
    const variable = name[1];
    const keys = new Set();
    let how = `variable $${variable}`;
    const assignment = new RegExp(`\\$${variable}\\s*=\\s*\\[`);
    const match = assignment.exec(code);
    if (match) {
        const open = code.indexOf('[', match.index);
        [...arrayKeys(code.slice(open, closeOf(code, open) + 1))].forEach((key) => keys.add(key));
    } else {
        how = `variable $${variable} (not found in this file)`;
    }
    /* `$common['expectedArrivals'] = …` — props added after the variable was
       built. Missing these reported five healthy screens as blank. */
    const appended = new RegExp(`\\$${variable}\\s*\\[\\s*'([^']+)'\\s*\\]\\s*=`, 'g');
    let added;
    while ((added = appended.exec(code))) keys.add(added[1]);
    return { keys: [...keys], how };
};

const renders = [];
/* Controllers, and the closures in routes/ that render a page directly
   (`Route::get('/guide', fn () => Inertia::render('Tracking/Guide'))`). Reading
   only app/ reported eight healthy public pages as unreachable. */
const renderSources = [
    ...phpFiles(path.join(repo, 'app')),
    ...fs.readdirSync(path.join(repo, 'routes')).filter((f) => f.endsWith('.php')).map((f) => path.join(repo, 'routes', f)),
];
for (const file of renderSources) {
    const raw = read(file);
    if (!raw.includes('Inertia::render')) continue;
    const code = phpClean(raw);
    const call = /Inertia::render\s*\(/g;
    let found;
    while ((found = call.exec(code))) {
        const open = code.indexOf('(', found.index);
        const close = closeOf(code, open);
        const inside = code.slice(open + 1, close);
        const component = inside.match(/^\s*'([^']+)'/);
        if (!component) continue;
        const comma = inside.indexOf(',');
        const props = comma === -1
            ? { keys: [], how: 'no props' }
            : propsOf(code, open + 1 + comma + 1, close);
        renders.push({
            file: path.relative(repo, file),
            component: component[1],
            method: (code.slice(0, found.index).match(/function\s+(\w+)\s*\([^)]*\)\s*(?::[^{]*)?\{[^}]*$/s) || [, '?'])[1],
            keys: props.keys,
            how: props.how,
        });
    }
}

/* ── what every request is given, whatever the page ───────────────────── */
const sharedKeys = new Set();
{
    const file = path.join(repo, 'app/Http/Middleware/HandleInertiaRequests.php');
    const code = phpClean(read(file));
    const share = code.indexOf('function share');
    const from = code.indexOf('return [', share);
    if (from !== -1) {
        const open = code.indexOf('[', from);
        [...arrayKeys(code.slice(open, closeOf(code, open) + 1))].forEach((key) => sharedKeys.add(key));
    }
}

/* ── the page side ────────────────────────────────────────────────────── */
const pageProps = (file) => {
    const source = read(file);
    const exported = source.match(/export default function\s+\w+\s*\(/);
    if (!exported) return null;
    const open = source.indexOf('(', exported.index);
    const params = source.slice(open + 1, closeOf(source, open)).trim();
    if (!params.startsWith('{')) return [];
    const inner = params.slice(1, params.lastIndexOf('}'));
    const parts = [];
    let depth = 0;
    let current = '';
    for (const char of inner) {
        if ('{[('.includes(char)) depth += 1;
        if ('}])'.includes(char)) depth -= 1;
        if (char === ',' && depth === 0) { parts.push(current); current = ''; continue; }
        current += char;
    }
    parts.push(current);
    return parts
        .map((part) => part.trim())
        .filter(Boolean)
        /* `{ package: pkg, eta: etaPred }` renames on the way in — the prop's
           real name is the one the controller sends, before the colon. */
        .map((part) => part.split('=')[0].split(':')[0].trim())
        .filter(Boolean);
};

const pagesRoot = path.join(repo, 'resources/js/Pages');
const pageFiles = fs.readdirSync(pagesRoot, { recursive: true })
    .map((entry) => String(entry))
    .filter((entry) => entry.endsWith('.jsx'))
    .map((entry) => path.join(pagesRoot, entry));

/* ── the checks ───────────────────────────────────────────────────────── */
/* A component can be rendered from more than one place — the invite page is
   drawn twice, once for a live link and once for an expired one — so a prop
   counts as sent if ANY of its renders sends it. A prop that only some of the
   renders send is reported, not failed: that is what a flag-shaped prop is for. */
const providers = new Map();
for (const render of renders) {
    if (!providers.has(render.component)) providers.set(render.component, []);
    providers.get(render.component).push(render);
}

const failures = [];
const partials = [];
const rows = [];
const rendered = new Set(providers.keys());

for (const [component, sites] of [...providers].sort((a, b) => a[0].localeCompare(b[0]))) {
    const page = path.join(pagesRoot, `${component}.jsx`);
    const site = sites[0];
    if (!fs.existsSync(page)) {
        failures.push(`${component}: rendered by ${site.file}, but resources/js/Pages/${component}.jsx does not exist`);
        rows.push([component, 'PAGE MISSING']);
        continue;
    }
    const wanted = pageProps(page);
    if (wanted === null) {
        failures.push(`${component}: the page has no \`export default function\` — there is nothing for Inertia to mount`);
        rows.push([component, 'NO DEFAULT EXPORT']);
        continue;
    }
    const readable = sites.filter((entry) => entry.how === 'no props' || !entry.how.includes('not found'));
    if (readable.length === 0) {
        rows.push([component, `props unresolved (${site.how}) — skipped`]);
        continue;
    }
    const union = new Set([...readable.flatMap((entry) => entry.keys), ...sharedKeys]);
    const missing = wanted.filter((prop) => !union.has(prop));
    if (missing.length) {
        failures.push(`${component}: the page reads ${missing.map((p) => `\`${p}\``).join(', ')} but no controller sends it (${site.file} sends: ${site.keys.join(', ') || 'nothing'})`);
        rows.push([component, `MISSING ${missing.join(', ')}`]);
        continue;
    }
    const uneven = wanted.filter((prop) => readable.some((entry) => !entry.keys.includes(prop) && !sharedKeys.has(prop)));
    if (uneven.length && sites.length > 1) {
        partials.push(`${component}: ${uneven.join(', ')} ${uneven.length === 1 ? 'is' : 'are'} sent by only some of its ${sites.length} renders`);
    }
    const unused = [...new Set(readable.flatMap((entry) => entry.keys))].filter((key) => !wanted.includes(key));
    rows.push([component, unused.length ? `ok (${unused.length} sent, not read: ${unused.join(', ')})` : 'ok']);
}

/* A page nobody can reach is dead weight a successor has to read — worth
   knowing, but not a failure: the Profile partials are mounted by the page
   above them rather than by a render call of their own. */
const toolProvided = new Set([
    'Profile/Partials/UpdateProfileInformationForm',
    'Profile/Partials/UpdatePasswordForm',
    'Profile/Partials/DeleteUserForm',
    'Profile/Partials/LanguageForm',
]);
const orphans = pageFiles
    .map((file) => path.relative(pagesRoot, file).replace(/\.jsx$/, ''))
    .filter((name) => !rendered.has(name) && !toolProvided.has(name));

/* ── routes the front end asks for ────────────────────────────────────── */
const definedRoutes = new Set();
for (const file of fs.readdirSync(path.join(repo, 'routes')).filter((f) => f.endsWith('.php'))) {
    const code = phpClean(read(path.join(repo, 'routes', file)));
    const name = /->name\(\s*'([^']+)'/g;
    let found;
    while ((found = name.exec(code))) definedRoutes.add(found[1]);
}
for (const file of phpFiles(path.join(repo, 'app'))) {
    const code = phpClean(read(file));
    const name = /->name\(\s*'([^']+)'/g;
    let found;
    while ((found = name.exec(code))) definedRoutes.add(found[1]);
}
/* Names a framework package defines for itself; the vendor tree is not in the
   checkout, so they cannot be read here. Keep this list short and say why. */
const packageRoutes = new Set(['register', 'login', 'logout', 'password.email', 'password.update']);

const usedRoutes = new Map();
const jsRoot = path.join(repo, 'resources/js');
for (const entry of fs.readdirSync(jsRoot, { recursive: true }).map(String)) {
    if (!/\.(jsx?|tsx?)$/.test(entry)) continue;
    if (entry.includes('node_modules')) continue;
    const file = path.join(jsRoot, entry);
    const code = read(file);
    const call = /\broute\(\s*'([^']+)'/g;
    let found;
    while ((found = call.exec(code))) {
        if (!usedRoutes.has(found[1])) usedRoutes.set(found[1], path.relative(repo, file));
    }
}
const unknownRoutes = [...usedRoutes].filter(([name]) => !definedRoutes.has(name) && !packageRoutes.has(name));

/* ── the owner's surfaces stay wired ──────────────────────────────────── */
/* Owner's items D–I, 26 September 2026. If a successor renames a route or
   drops a page, this says so by name instead of letting a customer find it. */
const promised = [
    ['customer.documents.index', 'Customer/Documents', 'D · records and downloads'],
    ['customer.documents.statement', null, 'D · ranged statement'],
    ['customer.documents.statement.csv', null, 'D · statement download'],
    ['customer.documents.receipts', null, 'D · receipts in a period'],
    ['customer.documents.receipts.csv', null, 'D · receipts download'],
    ['customer.documents.supplier-card', null, 'H · supplier card'],
    ['customer.documents.estimate', null, 'G · printable estimate'],
    ['customer.problems.index', 'Customer/Problems', 'E · reports and answers'],
    ['customer.problems.reply', null, 'E · the importer can answer back'],
    ['customer.problems.close', null, 'E · and close it'],
    ['customer.preferences.notifications', null, 'F · channel choice'],
    ['customer.estimates.index', 'Customer/Estimates', 'G · estimate before shipping'],
    ['staff.problems.index', 'Problems/Index', 'E · the office queue'],
    ['staff.problems.reply', null, 'E · answering'],
    ['staff.problems.close', null, 'E · closing'],
    ['staff.problems.reopen', null, 'E · reopening'],
];
const missingPromises = promisesChecked ? promised.filter(([name, page]) => {
    if (!definedRoutes.has(name)) return true;
    if (page && !rendered.has(page)) return true;
    return false;
}) : [];
const unwiredPages = promisesChecked
    ? promised.filter(([name, page]) => page && !rendered.has(page) && definedRoutes.has(name))
    : [];

/* ── report ───────────────────────────────────────────────────────────── */
if (!quiet) {
    console.log(`read ${renders.length} Inertia render(s) across app/, ${pageFiles.length} page component(s), ${definedRoutes.size} route name(s) (${usedRoutes.size} used by the front end)\n`);
    const width = Math.max(...rows.map(([name]) => name.length));
    for (const [name, verdict] of rows.sort((a, b) => a[0].localeCompare(b[0]))) {
        const bad = verdict.startsWith('MISSING') || verdict.includes('MISSING') || verdict.includes('NO DEFAULT');
        if (bad || !verdict.startsWith('ok')) console.log(`  ${bad ? '✗' : '·'} ${name.padEnd(width)} ${verdict}`);
    }
    console.log('');
}
console.log(`  ✓ ${rows.filter(([, v]) => v === 'ok' || v.startsWith('ok')).length} page(s) are given everything they read`);
console.log(`  ✓ ${sharedKeys.size} shared prop(s) available to every page (${[...sharedKeys].join(', ')})`);
if (orphans.length) console.log(`  · ${orphans.length} page(s) no controller renders: ${orphans.join(', ')}`);
if (partials.length) {
    console.log('');
    for (const partial of partials) console.log(`  · uneven: ${partial}`);
}
if (unwiredPages.length) {
    for (const [name, page, what] of unwiredPages) failures.push(`${what}: ${name} exists but nothing renders ${page}`);
}
for (const missing of missingPromises) {
    const [name, page, what] = missing;
    if (!definedRoutes.has(name)) failures.push(`${what}: the route \`${name}\` is gone from routes/`);
    else if (page && !rendered.has(page)) failures.push(`${what}: \`${name}\` is defined but no controller renders ${page}`);
}

for (const unknown of unknownRoutes) {
    failures.push(`route('${unknown[0]}') is used in ${unknown[1]} but no route file defines it — the click would throw`);
}

if (failures.length === 0) {
    if (promisesChecked) console.log(`  ✓ the owner's D–I surfaces are still wired (${promised.length} route(s) and page(s) checked)`);
    console.log(`  ✓ every route name the front end calls is defined (${usedRoutes.size} checked)`);
    console.log('\nPASS — every page is given what it reads, and every screen it draws can be reached.\n');
    process.exit(0);
}

console.log('');
for (const failure of failures) console.log(`FAIL — ${failure}`);
console.log(`\n${failures.length} contract break(s). A page that is given nothing renders nothing, and no rendering test can see it: fix the controller or the page.\n`);
process.exit(1);
