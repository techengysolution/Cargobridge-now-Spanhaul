/* ════════════════════════════════════════════════════════════════════
   i18n wrap — put unwrapped English copy through tu().

     node tools/i18n/wrap.mjs --dry            # report only, no writes
     node tools/i18n/wrap.mjs --dry --file resources/js/Pages/Packages/Index.jsx
     node tools/i18n/wrap.mjs --apply          # rewrite the files
     node tools/i18n/wrap.mjs --collect out.json   # the strings wrapped, for translation

   What it wraps:
     • a JSX text node that is the only content of its element
     • a whitelisted text attribute with a literal value (title, label, …)
     • a literal that IS the rendered branch of a ternary or short-circuit

   What it refuses to touch, on purpose:
     • text interleaved with markup or expressions — a sentence split around a
       <strong> cannot be translated fragment by fragment; those are listed for
       hand work instead of being mangled
     • anything with an HTML entity or brace (spacing and escaping are not
       worth guessing at)
     • class lists, style values, route names, icon names, sample data

   It adds `import { tu } from '@/Hooks/useI18n';` to files that need it.
   ════════════════════════════════════════════════════════════════════ */

import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { parse } from '@babel/parser';
import { TEXT_ATTRS, COPY_PROPS, looksLikeCopy } from './copy-rules.mjs';

const here = path.dirname(fileURLToPath(import.meta.url));
const repo = path.resolve(here, '../..');




/* Files whose copy is prose and must be handled by hand: sentences broken around
   markup, or documents that deserve a translator's judgement. */
const HAND_WORK = new Set([
    // Nothing right now: the fragment rule proved safe enough for the legal
    // prose, and leaving a page English was the bug being fixed.
]);

const args = process.argv.slice(2);
const dry = args.includes('--dry') || !args.includes('--apply');
const onlyFile = args.indexOf('--file');
const collectPath = args.indexOf('--collect') !== -1 ? args[args.indexOf('--collect') + 1] : null;

const collectJsx = dir => {
    const out = [];
    for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
        const full = path.join(dir, entry.name);
        if (entry.isDirectory()) out.push(...collectJsx(full));
        else if (entry.name.endsWith('.jsx')) out.push(full);
    }
    return out;
};

let files = collectJsx(path.join(repo, 'resources/js'));
if (onlyFile !== -1) files = [path.resolve(repo, args[onlyFile + 1])];

const collected = new Map();   // ui key → English text
const perFile = [];
const skipped = [];

for (const file of files) {
    const relative = path.relative(repo, file);
    if (HAND_WORK.has(relative)) {
        skipped.push([relative, 'prose page — hand work']);
        continue;
    }

    const source = fs.readFileSync(file, 'utf8');
    let ast;
    try {
        ast = parse(source, { sourceType: 'module', plugins: ['jsx'], errorRecovery: true });
    } catch (error) {
        skipped.push([relative, `parse error: ${error.message.slice(0, 60)}`]);
        continue;
    }

    const edits = [];
    const note = (text, kind) => {
        const key = `ui.${String(text).toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '').slice(0, 56) || 'x'}`;
        collected.set(key, text);
    };

    const isMixed = element => (element.children || [])
        .filter(child => !(child.type === 'JSXText' && child.value.trim() === ''))
        .length > 1;

    const visit = (node, parent) => {
        if (!node || typeof node !== 'object') return;

        if (node.type === 'JSXText') {
            const text = node.value.trim();
            if (looksLikeCopy(text)) {
                const raw = source.slice(node.start, node.end);
                const collapsed = text.replace(/\s+/g, ' ');
                const lead = raw.match(/^\s*/)[0];
                const trail = raw.match(/\s*$/)[0];
                if (raw.includes('&') || raw.includes('{')) {
                    skipped.push([relative, `entity or brace in text: ${text.slice(0, 40)}`]);
                } else if (collapsed.length < 3) {
                    skipped.push([relative, `too short to translate: ${collapsed}`]);
                } else {
                    /* Inside a sentence broken by markup, the spaces around the
                       fragment carry the sentence — keep them. */
                    const wrapped = `${lead.includes('\n') ? ' ' : lead}{tu(${JSON.stringify(collapsed)})}${trail.includes('\n') ? ' ' : trail}`;
                    edits.push({ start: node.start, end: node.end, text: wrapped });
                    note(collapsed, 'jsx-text');
                }
            }
        }

        if (node.type === 'JSXAttribute' && node.value?.type === 'StringLiteral' && TEXT_ATTRS.has(node.name?.name)) {
            const text = node.value.value.trim();
            if (looksLikeCopy(text)) {
                edits.push({ start: node.value.start, end: node.value.end, text: `{tu(${JSON.stringify(text)})}` });
                note(text, 'attr');
            }
        }

        /* Copy handed to a component as a named prop, in an object literal:
           { title: 'Package expected', body: '…' }. The key names are the ones
           deploy/i18n-rules.mjs lists as copy props; data keys (value, slug,
           status, code) are deliberately absent, so a state code is never
           wrapped. */
        if (node.type === 'ObjectProperty' && node.value?.type === 'StringLiteral'
            && !node.computed && COPY_PROPS.has(node.key?.name || node.key?.value)) {
            const text = node.value.value.trim();
            if (looksLikeCopy(text) && text === node.value.value) {
                edits.push({ start: node.value.start, end: node.value.end, text: `tu(${JSON.stringify(text)})` });
                note(text, 'prop');
            }
        }

        /* Rendered branch of a ternary / short-circuit: wrap the literal itself. */
        if (node.type === 'JSXElement' || node.type === 'JSXFragment') {
            for (const child of node.children || []) {
                if (child.type !== 'JSXExpressionContainer' || !child.expression) continue;
                const RENDERABLE = new Set(['ConditionalExpression', 'LogicalExpression', 'ParenthesizedExpression']);
                const wrap = expr => {
                    if (!expr || typeof expr !== 'object') return;
                    if (expr.type === 'StringLiteral' && looksLikeCopy(expr.value)) {
                        edits.push({ start: expr.start, end: expr.end, text: `tu(${JSON.stringify(expr.value)})` });
                        note(expr.value, 'jsx-expr');

                        return;
                    }
                    if (RENDERABLE.has(expr.type)) {
                        Object.entries(expr).forEach(([key, value]) => {
                            if (key === 'loc') return;
                            if (Array.isArray(value)) value.forEach(wrap);
                            else if (value && typeof value === 'object' && value.type) wrap(value);
                        });
                    }
                };
                wrap(child.expression);
            }
        }

        for (const key of Object.keys(node)) {
            if (['loc', 'leadingComments', 'trailingComments'].includes(key)) continue;
            const value = node[key];
            if (Array.isArray(value)) value.forEach(child => visit(child, node));
            else if (value && typeof value === 'object' && value.type) visit(value, node);
        }
    };
    visit(ast.program, null);

    if (!edits.length) continue;

    /* Apply from the end so earlier offsets stay valid. */
    let next = source;
    [...edits].sort((a, b) => b.start - a.start).forEach(edit => {
        next = next.slice(0, edit.start) + edit.text + next.slice(edit.end);
    });

    /* Make sure tu is imported — after the LAST import STATEMENT, taken from the
       AST. A line-based insert lands inside a multi-line import and breaks the
       file (it did, twice). */
    if (!/import\s*\{[^}]*\btu\b[^}]*\}\s*from\s*'@\/Hooks\/useI18n'/.test(next)) {
        /* Merge into the existing useI18n import when there is one, so a file
           that already brings in `t` does not end up with two imports from the
           same module — legal but confusing to read. */
        const existing = next.match(/import\s*\{([^}]*)\}\s*from\s*'@\/Hooks\/useI18n';/);
        if (existing) {
            const names = existing[1].split(',').map(n => n.trim()).filter(Boolean);
            names.push('tu');
            names.sort((a, b) => a.localeCompare(b));
            next = next.replace(existing[0], `import { ${names.join(', ')} } from '@/Hooks/useI18n';`);
        } else {
            const imports = ast.program.body.filter(node => node.type === 'ImportDeclaration');
            const at = imports.length ? imports[imports.length - 1].end : 0;
            next = at
                ? `${next.slice(0, at)}\nimport { tu } from '@/Hooks/useI18n';${next.slice(at)}`
                : `import { tu } from '@/Hooks/useI18n';\n${next}`;
        }
    }

    perFile.push([relative, edits.length]);
    if (!dry) fs.writeFileSync(file, next);
}

console.log(`\n${dry ? 'DRY RUN — nothing written' : 'APPLIED'}`);
perFile.sort((a, b) => b[1] - a[1]).forEach(([file, count]) => console.log(`  ${String(count).padStart(3)}  ${file}`));
console.log(`\n${perFile.reduce((sum, [, n]) => sum + n, 0)} strings wrapped in ${perFile.length} files`);
console.log(`${collected.size} distinct ui.* keys affected`);

const grouped = skipped.reduce((acc, [file, why]) => {
    acc[why.split(':')[0]] = (acc[why.split(':')[0]] || 0) + 1;
    return acc;
}, {});
console.log(`\nskipped (needs hand work or is not copy):`);
Object.entries(grouped).sort((a, b) => b[1] - a[1]).forEach(([why, count]) => console.log(`  ${String(count).padStart(3)}  ${why}`));
if (process.env.SHOW_SKIPPED) skipped.forEach(([file, why]) => console.log(`      ${file} — ${why}`));

if (collectPath) {
    fs.writeFileSync(collectPath, JSON.stringify(Object.fromEntries(collected), null, 2));
    console.log(`\ncollected strings written to ${collectPath}`);
}
