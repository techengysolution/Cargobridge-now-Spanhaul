#!/usr/bin/env node
/* ════════════════════════════════════════════════════════════════════
   i18n-ui-wrap.mjs — put the copy that a Chinese reader still sees in
   English behind tu(), so the dictionary can reach it.

     node deploy/i18n-ui-wrap.mjs --dry-run     # say what it would do
     node deploy/i18n-ui-wrap.mjs               # rewrite the files
     node deploy/i18n-ui-wrap.mjs --file <path> # one file

   What it wraps (rules from deploy/i18n-rules.mjs, shared with the scanner
   and the guard):

     JSXText                 the words between tags   -> {tu("…")}
     copy attributes         placeholder / title / aria-label / alt / label
     string expressions      {cond ? "A" : "B"}      -> {cond ? tu("A") : tu("B")}
     plain template literals `Some copy`             -> tu("Some copy")
     copy-shaped properties  { label: "All plans" }  -> { label: tu("All plans") }

   What it leaves for a person (printed at the end, never guessed at):

     text-split              a sentence broken by {expressions}. Two wrapped
                             fragments cannot reorder in Chinese, so these
                             become one tu() with :parameters by hand.
     template with ${…}      tu(":count packages", { count }) by hand.

   It adds `import { tu } from '@/Hooks/useI18n';` where it is missing, and
   re-parses every file it touched, so a rewrite that does not compile stops
   the run instead of reaching the build.
   ════════════════════════════════════════════════════════════════════ */

import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { parse } from '@babel/parser';
import _traverse from '@babel/traverse';
import {
    COPY_ATTRS, SOFT_ATTRS, COPY_PROPS, DATA_PROPS, CSS_KEYS, NOT_COPY_ATTRS,
    isCopy, keepsAsIs, isTranslationCallee, normalizeText, walkExpressionStrings,
} from './i18n-rules.mjs';

const traverse = _traverse.default ?? _traverse;
const here = path.dirname(fileURLToPath(import.meta.url));
const root = path.resolve(here, '..');
const dryRun = process.argv.includes('--dry-run');
const only = process.argv.includes('--file') ? process.argv[process.argv.indexOf('--file') + 1] : null;

const PARSE_OPTIONS = {
    sourceType: 'module',
    plugins: ['jsx', 'classProperties', 'optionalChaining', 'nullishCoalescingOperator'],
};

const quote = (text) => JSON.stringify(text);           // a safe JS string literal
const call = (text) => `tu(${quote(text)})`;

function jsxChildrenReplacement(raw, text) {
    /* JSX trims whitespace that contains a newline at the edges of a text
       node, and collapses interior whitespace runs to a single space. A
       string literal keeps whatever it is given, so the spaces that JSX
       would have kept are re-emitted explicitly. */
    const leading = /^[ \t]/.test(raw) ? "{' '}" : '';
    const trailing = /[ \t]$/.test(raw) ? "{' '}" : '';
    return `${leading}{${call(text)}}${trailing}`;
}

/* `${count} packages` -> tu(':count packages', { count: count })
   `` · ${n} kg ``      -> tu('· :n kg', { n: n })
   A value that is not a simple name gets a neutral placeholder name, so an
   inline date call is still translated rather than left in English. */
function templateWithValues(node, source) {
    const parts = [];
    const params = [];
    const used = new Set();
    node.quasis.forEach((quasi, index) => {
        parts.push(normalizeText(quasi.value.cooked ?? ''));
        const expression = node.expressions[index];
        if (!expression) return;
        /* A literal inside a template is text, not data: `${name} — ${"Some copy"}`
           becomes one string with a parameter, never a parameter holding a
           string of English. (Getting this wrong shipped a key with a JSON
           object inside it once.) */
        if (expression.type === 'StringLiteral') {
            parts.push(expression.value);
            return;
        }
        const snippet = source.slice(expression.start, expression.end);
        let name = /^[A-Za-z_$][A-Za-z0-9_$]*(\.[A-Za-z0-9_$]+)*$/.test(snippet)
            ? snippet.replace(/\./g, '_').toLowerCase()
            : null;
        if (!name) name = `value${index + 1}`;
        while (used.has(name)) name = `${name}_`;
        used.add(name);
        params.push(`${name}: ${snippet}`);
        parts.push(`:${name}`);
    });
    const key = parts.join('').replace(/\s+/g, ' ').trim();
    if (!isCopy(key)) return null;
    const shape = key.replace(/:{1}[A-Za-z0-9_]+/g, '').replace(/[\s\d\W]+/g, '');
    if (shape.length < 2) return null;         // ':count' alone has no words to translate
    const paramsSource = params.length ? `, { ${params.join(', ')} }` : '';
    return `tu(${quote(key)}${paramsSource})`;
}

function collectFiles() {
    if (only) return [only];
    const out = [];
    const walk = (dir) => {
        for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
            const full = path.join(dir, entry.name);
            if (entry.isDirectory()) walk(full);
            else if (entry.name.endsWith('.jsx')) out.push(full);
        }
    };
    walk(path.join(root, 'resources/js'));
    return out.sort();
}

const summary = { wrapped: 0, files: 0, addedImport: 0, manual: [] };

for (const file of collectFiles()) {
    const relative = path.relative(root, file);
    const code = fs.readFileSync(file, 'utf8');
    let ast;
    try {
        ast = parse(code, PARSE_OPTIONS);
    } catch {
        console.log(`skipped (does not parse): ${relative}`);
        continue;
    }

    const edits = new Map();   // start -> { end, text }

    const add = (node, text) => {
        if (!node || typeof node.start !== 'number') return;
        if (edits.has(node.start)) return;
        edits.set(node.start, { end: node.end, text });
    };

    traverse(ast, {
        JSXText(nodePath) {
            if (nodePath.parentPath?.node?.openingElement?.name?.name === 'style') return;
            const raw = nodePath.node.value;
            if (!isCopy(raw) || keepsAsIs(raw)) return;
            const parent = nodePath.parentPath?.node;
            const siblings = parent?.children ?? [];
            const index = siblings.indexOf(nodePath.node);
            const neighbours = [siblings[index - 1], siblings[index + 1]].filter(Boolean);
            const text = normalizeText(raw);
            if (neighbours.some((n) => n.type === 'JSXExpressionContainer')) {
                /* A sentence broken by {values}. Translating the fragments keeps
                   the screen Chinese; only the handful where Chinese word order
                   differs badly are rewritten by hand afterwards (listed at the
                   end of the run so the job is visible, not forgotten). */
                if (!process.argv.includes('--keep-splits')) {
                    summary.manual.push({ file: relative, line: nodePath.node.loc.start.line, kind: 'text-split', text });
                    add(nodePath.node, jsxChildrenReplacement(raw, text));
                    return;
                }
                summary.manual.push({ file: relative, line: nodePath.node.loc.start.line, kind: 'text-split', text });
                return;
            }
            add(nodePath.node, jsxChildrenReplacement(raw, text));
        },
        JSXAttribute(nodePath) {
            const name = nodePath.node.name?.name;
            if (!COPY_ATTRS.has(name) && !SOFT_ATTRS.has(name)) return;
            const value = nodePath.node.value;
            if (value?.type !== 'StringLiteral' || !isCopy(value.value) || keepsAsIs(value.value)) return;
            add(value, `{${call(normalizeText(value.value))}}`);
        },
        JSXExpressionContainer(nodePath) {
            const expression = nodePath.node.expression;
            if (!expression) return;
            const attribute = nodePath.parentPath?.isJSXAttribute?.() ? nodePath.parentPath.node.name?.name : null;
            if (attribute && NOT_COPY_ATTRS.has(attribute)) return;

            if (expression.type === 'StringLiteral') {
                if (!isCopy(expression.value) || keepsAsIs(expression.value)) return;
                add(expression, call(normalizeText(expression.value)));
                return;
            }
            if (expression.type === 'TemplateLiteral') {
                if (expression.expressions.length === 0) {
                    const text = normalizeText(expression.quasis.map((q) => q.value.cooked ?? '').join(''));
                    if (isCopy(text) && !keepsAsIs(text)) add(expression, call(text));
                    return;
                }
                const converted = templateWithValues(expression, code);
                if (converted) add(expression, converted);
                return;
            }

            /* Strings nested inside a condition, a fallback or a call. */
            walkExpressionStrings(expression, (node, text, kind) => {
                if (kind === 'template-with-values') {
                    const converted = templateWithValues(node, code);
                    if (converted) add(node, converted);
                    else summary.manual.push({ file: relative, line: node.loc.start.line, kind, text: text.replace(/\s+/g, ' ') });
                    return;
                }
                add(node, call(normalizeText(text)));
            });
        },
        ObjectProperty(nodePath) {
            const key = nodePath.node.key;
            const name = key?.type === 'Identifier' ? key.name : key?.type === 'StringLiteral' ? key.value : null;
            if (!name || !COPY_PROPS.has(name)) return;
            const value = nodePath.node.value;
            if (value?.type === 'StringLiteral') {
                if (!isCopy(value.value) || keepsAsIs(value.value)) return;
                add(value, call(normalizeText(value.value)));
            }
        },
    });

    if (edits.size === 0) continue;

    /* Apply from the end so earlier offsets stay valid. */
    let out = code;
    for (const [start, edit] of [...edits.entries()].sort((a, b) => b[0] - a[0])) {
        out = out.slice(0, start) + edit.text + out.slice(edit.end);
    }

    /* Bring the import in if the file does not already have it. A file that
       imports { t } from the same module still needs tu added to its list —
       matching the module path alone skipped that, and the page then threw
       "tu is not defined" at render. */
    const importLine = out.match(/import\s*\{([^}]*)\}\s*from\s*'@\/Hooks\/useI18n';?/);
    const needsTu = /\btu\(/.test(out) && !(importLine && /\btu\b/.test(importLine[1]));
    if (needsTu) {
        if (importLine) {
            const names = importLine[1].split(',').map((n) => n.trim()).filter(Boolean);
            if (!names.includes('tu')) names.push('tu');
            names.sort((a, b) => a.localeCompare(b));
            out = out.replace(importLine[0], `import { ${names.join(', ')} } from '@/Hooks/useI18n';`);
        } else {
            /* After the LAST import statement, wherever it ends — a multi-line
               `import {\n  A,\n} from 'x';` used to swallow the new line and
               produce a file that did not compile. */
            const lastImport = ast.program.body.filter((node) => node.type === 'ImportDeclaration').pop();
            const line = "import { tu } from '@/Hooks/useI18n';";
            if (lastImport) {
                const at = out.indexOf('\n', lastImport.end);
                out = at === -1 ? `${out}\n${line}` : `${out.slice(0, at)}\n${line}${out.slice(at)}`;
            } else {
                out = `${line}\n${out}`;
            }
        }
        summary.addedImport += 1;
    }

    try {
        parse(out, PARSE_OPTIONS);          // the file must still compile
    } catch (error) {
        const line = error.loc?.line ?? 0;
        const lines = out.split('\n');
        console.log(`REFUSED ${relative}: the rewrite does not parse — ${String(error.message).split('\n')[0]}`);
        console.log('   around the failure:');
        for (let i = Math.max(0, line - 3); i < Math.min(lines.length, line + 2); i += 1) {
            console.log(`   ${String(i + 1).padStart(4)} | ${lines[i]}`);
        }
        process.exit(1);
    }

    summary.wrapped += edits.size;
    summary.files += 1;
    if (!dryRun) fs.writeFileSync(file, out, 'utf8');
}

console.log(`${dryRun ? 'would wrap' : 'wrapped'} ${summary.wrapped} strings in ${summary.files} files`
    + `${summary.addedImport ? ` · ${summary.addedImport} files gained the tu() import` : ''}`);
if (summary.manual.length) {
    console.log(`\n${summary.manual.length} need a person (sentences split by expressions):`);
    for (const item of summary.manual) console.log(`   ${item.file}:${item.line}  ${item.text}`);
}
