#!/usr/bin/env node
/* ════════════════════════════════════════════════════════════════════
   i18n-ui-scan.mjs — find English a Chinese reader would still see.

     node deploy/i18n-ui-scan.mjs              # report by file
     node deploy/i18n-ui-scan.mjs --json       # machine-readable
     node deploy/i18n-ui-scan.mjs --file <p>   # one file

   Why an AST and not a grep: the difference between copy and code is
   exactly what a regex cannot see. This walks the parsed JSX, so

     • JSXText nodes            — the words between tags
     • string attributes        — placeholder / title / aria-label / alt / label
     • plain string arguments   — toast('Saved'), alert, confirm, window.copy

   are reported with line numbers, while className, style, keys, routes,
   data-testid, CSS values and anything inside tu()/t()/__() are not.

   A Chinese reader sees English when either of two things is true:
     1. the copy is not wrapped in tu()/t() at all  ← this tool
     2. it is wrapped, but lang/zh.json has no entry for the slug
        ← deploy/i18n-ui-coverage.py
   Both must be clean. Neither fails at runtime; the screen just stays
   English, which is the defect the owner reported on 25 September.
   ════════════════════════════════════════════════════════════════════ */

import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { parse } from '@babel/parser';
import _traverse from '@babel/traverse';
import {
    COPY_ATTRS, SOFT_ATTRS, COPY_PROPS, DATA_PROPS, CSS_KEYS, NOT_COPY_ATTRS,
    isCopy, keepsAsIs, calleeName, isTranslationCallee, expressionStack, KEEP_AS_IS,
    walkExpressionStrings,
} from './i18n-rules.mjs';

const traverse = _traverse.default ?? _traverse;
const here = path.dirname(fileURLToPath(import.meta.url));
const root = path.resolve(here, '..');
const SCAN = ['resources/js'];

const files = [];
if (process.argv.includes('--file')) files.push(process.argv[process.argv.indexOf('--file') + 1]);
else for (const base of SCAN) {
    const walk = (dir) => {
        for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
            const full = path.join(dir, entry.name);
            if (entry.isDirectory()) walk(full);
            else if (entry.name.endsWith('.jsx')) files.push(full);
        }
    };
    walk(path.join(root, base));
}
files.sort();

const findings = [];
const seen = new Set();
function report(entry) {
    const key = `${entry.file}|${entry.line}|${entry.kind}|${entry.text}`;
    if (seen.has(key)) return;
    seen.add(key);
    findings.push(entry);
}

for (const file of files) {
    const code = fs.readFileSync(file, 'utf8');
    let ast;
    try {
        ast = parse(code, { sourceType: 'module', plugins: ['jsx', 'classProperties', 'optionalChaining', 'nullishCoalescingOperator'] });
    } catch (error) {
        findings.push({ file, line: 0, kind: 'parse-error', text: String(error.message).slice(0, 120) });
        continue;
    }

    const relative = path.relative(root, file);
    const lines = code.split('\n');
    const lineOf = (node) => node.loc?.start.line ?? 0;

    /** Is this string literal already inside a translation call? */
    const wrapped = (nodePath) => {
        let parent = nodePath.parentPath;
        while (parent) {
            if (parent.isCallExpression()) {
                const callee = parent.node.callee;
                const name = callee?.type === 'Identifier' ? callee.name
                    : callee?.type === 'MemberExpression' && callee.property?.type === 'Identifier' ? callee.property.name
                        : null;
                if (['tu', 't', '__', 'trans', 'trans_choice'].includes(name)) return true;
            }
            parent = parent.parentPath;
        }
        return false;
    };

    traverse(ast, {
        JSXText(nodePath) {
            const raw = nodePath.node.value;
            if (!isCopy(raw)) return;
            if (KEEP_AS_IS.some((re) => re.test(raw.trim()))) return;
            const parent = nodePath.parentPath?.node;
            const siblings = parent?.children ?? [];
            const index = siblings.indexOf(nodePath.node);
            const neighbours = [siblings[index - 1], siblings[index + 1]].filter(Boolean);
            const split = neighbours.some((n) => n.type === 'JSXExpressionContainer');
            report({
                file: relative, line: lineOf(nodePath.node),
                kind: split ? 'text-split' : 'jsx-text',
                text: raw.trim().replace(/\s+/g, ' '),
            });
        },
        JSXAttribute(nodePath) {
            const name = nodePath.node.name?.name;
            if (!COPY_ATTRS.has(name) && !SOFT_ATTRS.has(name)) return;
            const value = nodePath.node.value;
            if (!value || value.type !== 'StringLiteral' || !isCopy(value.value)) return;
            if (KEEP_AS_IS.some((re) => re.test(value.value.trim()))) return;
            report({
                file: relative, line: lineOf(value), kind: COPY_ATTRS.has(name) ? `attr:${name}` : `soft:${name}`,
                text: value.value.trim(),
            });
        },
        JSXExpressionContainer(nodePath) {
            /* Anything inside braces that ends up as text: plain literals,
               ternaries ('Active' : 'Suspended'), fallbacks (a || 'None').
               Report the STRING, wherever in the expression it sits — the
               first version of this scanner only saw {'literal'} and missed
               several hundred strings that render just as visibly. */
            const expression = nodePath.node.expression;
            if (!expression) return;
            const attribute = nodePath.parentPath?.isJSXAttribute?.() ? nodePath.parentPath.node.name?.name : null;
            if (attribute && NOT_COPY_ATTRS.has(attribute)) return;   // style={{…}}, className={…}
            expressionStack.push(nodePath);
            /* Whether a string is already translated is decided by the shared
               walker, which understands tu()/t()/__() and never descends into
               nested JSX (that shortcut produced broken output once). */
            walkExpressionStrings(expression, (node, text, kind) => {
                report({
                    file: relative, line: lineOf(node),
                    kind: kind === 'template-with-values' ? 'template-values' : kind === 'template' ? 'template' : 'jsx-expression',
                    text: text.replace(/\s+/g, ' '),
                });
            });
            expressionStack.pop();
        },
        ObjectProperty(nodePath) {
            /* Constant lists that render as labels: { label: 'All plans' },
               [['monthly', 'Monthly']]. Only copy-shaped property names, so a
               data object's values are never mistaken for UI copy. */
            const key = nodePath.node.key;
            const name = key?.type === 'Identifier' ? key.name : key?.type === 'StringLiteral' ? key.value : null;
            if (!name || !COPY_PROPS.has(name)) return;
            const value = nodePath.node.value;
            const check = (node) => {
                if (node?.type === 'StringLiteral' && isCopy(node.value) && !keepsAsIs(node.value)) {
                    report({
                        file: relative, line: lineOf(node),
                        kind: `prop:${name}`,
                        text: node.value.trim(),
                    });
                }
            };
            if (value?.type === 'ArrayExpression') value.elements.forEach(check);
            else check(value);
        },
        StringLiteral(nodePath) {
            if (wrapped(nodePath)) return;
            const parent = nodePath.parentPath;
            // Arguments to things that put text in front of a person.
            if (parent.isCallExpression()) {
                const name = calleeName(parent.node.callee);
                if (['alert', 'confirm', 'toast', 'notify', 'copy', 'writeText'].includes(name) && isCopy(nodePath.node.value)) {
                    report({ file: relative, line: lineOf(nodePath.node), kind: `call:${name}`, text: nodePath.node.value.trim() });
                }
            }
        },
    });

    void lines;
}

/* ── report ────────────────────────────────────────────────────────── */

if (process.argv.includes('--json')) {
    console.log(JSON.stringify(findings, null, 2));
} else {
    const byFile = new Map();
    for (const f of findings) {
        if (!byFile.has(f.file)) byFile.set(f.file, []);
        byFile.get(f.file).push(f);
    }
    const counts = findings.reduce((acc, f) => { acc[f.kind] = (acc[f.kind] || 0) + 1; return acc; }, {});
    console.log(`${findings.length} untranslated strings in ${byFile.size} files`);
    console.log(Object.entries(counts).map(([k, v]) => `${k}=${v}`).join(' · '));
    console.log('');
    for (const [file, list] of [...byFile].sort((a, b) => b[1].length - a[1].length)) {
        console.log(`── ${file} (${list.length})`);
        for (const f of list) console.log(`   ${String(f.line).padStart(4)}  [${f.kind}] ${f.text}`);
    }
}

process.exit(0);
