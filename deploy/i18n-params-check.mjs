#!/usr/bin/env node
/* Every :placeholder a translated string carries must be one the call declares.

   Why this exists: the first version of the template wrapper joined the pieces
   of a template literal without their spacing, so `Suspend ${name}?` was keyed
   `Suspend:user_name? They will be unable to sign in until reactivated.` The
   Chinese rendered (the zh entry was written from the glued English) but the
   English text read "SuspendJane?" — and nobody noticed, because the dictionary
   looked complete.

   A key with a placeholder nobody fills renders the placeholder itself, or
   silently drops the value. Either way it is wrong on screen. This walks every
   tu()/t() call site in resources/js and compares the two sides.

   Usage:
     node deploy/i18n-params-check.mjs            # report, exit 1 on findings
     node deploy/i18n-params-check.mjs --json     # machine-readable           */
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { parse } from '@babel/parser';
import _traverse from '@babel/traverse';

const traverse = _traverse.default ?? _traverse;
const here = path.dirname(fileURLToPath(import.meta.url));
const root = path.resolve(here, '..');
const PLACEHOLDER = /:([A-Za-z_][A-Za-z0-9_]*)/g;
const TRANSLATION_CALLEES = new Set(['tu', 't', 'trans', 'trans_choice']);

/* The dictionary keys ('tracking.title_found') carry their placeholders in
   lang/*.json, not in the key itself — resolve those before judging. */
const dictionaries = ['en', 'zh'].map((locale) => {
    const file = path.join(root, 'lang', `${locale}.json`);
    try { return JSON.parse(fs.readFileSync(file, 'utf8')); } catch { return {}; }
});

const files = [];
(function walk(dir) {
    for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
        const full = path.join(dir, entry.name);
        if (entry.isDirectory()) walk(full);
        else if (entry.name.endsWith('.jsx') || entry.name.endsWith('.js')) files.push(full);
    }
})(path.join(root, 'resources/js'));

const findings = [];
for (const file of files) {
    const source = fs.readFileSync(file, 'utf8');
    if (!source.includes('tu(') && !source.includes('t(')) continue;
    const relative = path.relative(root, file);
    let ast;
    try {
        ast = parse(source, { sourceType: 'module', plugins: ['jsx', 'classProperties', 'optionalChaining', 'nullishCoalescingOperator'] });
    } catch (error) {
        findings.push({ file: relative, line: 0, kind: 'unparseable', text: error.message.split('\n')[0] });
        continue;
    }
    traverse(ast, {
        CallExpression(nodePath) {
            const callee = nodePath.node.callee;
            if (callee?.type !== 'Identifier' || !TRANSLATION_CALLEES.has(callee.name)) return;
            const [first, second] = nodePath.node.arguments;
            if (first?.type !== 'StringLiteral') return;
            const key = first.value;
            const line = first.loc?.start.line ?? 0;

            /* Params the call actually passes. */
            const declared = new Set();
            if (second?.type === 'ObjectExpression') {
                second.properties.forEach((property) => {
                    const name = property.key?.name ?? property.key?.value;
                    if (name) declared.add(String(name));
                });
            }

            /* Where the placeholders live: in the key itself, or in the
               dictionary entry it points at. */
            const sources = [key];
            for (const dictionary of dictionaries) {
                if (typeof dictionary[key] === 'string') sources.push(dictionary[key]);
            }
            const used = [...new Set(sources.flatMap((text) => [...text.matchAll(PLACEHOLDER)].map((m) => m[1])))];
            for (const name of used) {
                if (declared.has(name)) continue;
                /* ':name' as a whole token in a paragraph ("Note: read this")
                   is text, not a placeholder — only flag identifiers the call
                   looks like it meant to fill. */
                findings.push({
                    file: relative, line, kind: 'undeclared-placeholder',
                    text: `${JSON.stringify(key.slice(0, 90))} carries :${name}, the call passes ${declared.size ? [...declared].join(', ') : 'nothing'}`,
                });
            }
            /* A call with an English fallback (third argument) may put the
               values in that fallback instead of in the key, so it is not
               judged here — inline keys without a fallback are. */
            const isDictionaryKey = nodePath.node.arguments.length > 2
                || dictionaries.some((dictionary) => typeof dictionary[key] === 'string');
            for (const name of declared) {
                /* A dictionary entry may legitimately drop a value the call
                   still passes (the sentence is rewritten per language), so
                   only inline strings are judged on this. */
                if (isDictionaryKey || used.includes(name)) continue;
                findings.push({
                    file: relative, line, kind: 'unused-parameter',
                    text: `${JSON.stringify(key.slice(0, 90))} is given ${name}, which it never uses`,
                });
            }
            if (/\{[^}]*\{/.test(key) || key.includes('\\"')) {
                findings.push({
                    file: relative, line, kind: 'literal-inside-key',
                    text: JSON.stringify(key.slice(0, 90)),
                });
            }
            if (/  +/.test(key)) {
                findings.push({ file: relative, line, kind: 'double-space', text: JSON.stringify(key.slice(0, 90)) });
            }
            /* A word running straight into a placeholder means a space was
               lost when the string was built: "Suspend:user_name?" reads
               "SuspendJane?". Two placeholders side by side ('…:name:extra')
               are fine — the character before the second colon belongs to the
               first placeholder, not to a word. */
            const spans = [...key.matchAll(PLACEHOLDER)].map((m) => [m.index, m.index + m[0].length]);
            const insidePlaceholder = (index) => spans.some(([start, end]) => index >= start && index <= end);
            for (let index = 1; index < key.length; index += 1) {
                if (key[index] !== ':' || !/[A-Za-z0-9]/.test(key[index - 1])) continue;
                if (insidePlaceholder(index - 1)) continue;
                /* Only a colon that introduces a value the call passes is a
                   placeholder: "Duty assessed:" and "8:00" are punctuation. */
                const name = [...declared].find((candidate) => key.startsWith(candidate, index + 1));
                if (!name) continue;
                findings.push({
                    file: relative, line, kind: 'word-touching-placeholder',
                    text: `${JSON.stringify(key.slice(Math.max(0, index - 30), index + 30))} — "${key.slice(index - 12, index)}" runs into :${name}`,
                });
            }
        },
    });
}

if (process.argv.includes('--json')) {
    console.log(JSON.stringify(findings, null, 2));
} else if (findings.length === 0) {
    console.log('every translated string declares exactly the values it uses');
} else {
    const byKind = findings.reduce((acc, f) => { acc[f.kind] = (acc[f.kind] || 0) + 1; return acc; }, {});
    console.log(`${findings.length} problems with translated strings`);
    console.log(Object.entries(byKind).map(([k, v]) => `${k}=${v}`).join(' · '));
    console.log('');
    for (const f of findings) console.log(`  ${f.file}:${f.line}\n     [${f.kind}] ${f.text}`);
}
process.exit(findings.length ? 1 : 0);
