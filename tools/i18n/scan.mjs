/* ════════════════════════════════════════════════════════════════════
   i18n scan — find user-facing English that never reaches the dictionary.

     node tools/i18n/scan.mjs                 # every JSX page and component
     node tools/i18n/scan.mjs --quiet         # summary per file only
     node tools/i18n/scan.mjs --file <path>   # one file, every finding
     node tools/i18n/scan.mjs --php           # PHP/Blade side too

   Why: on 2026-09-25 the owner reported English still showing in Chinese
   mode. The dictionaries were complete — the problem was copy written
   straight into the JSX, which `tu()` never sees, so it can only ever
   appear in English.

   What counts as a finding:
     • literal text inside JSX  ->  <button>Save</button>
     • a literal inside a JSX expression that renders text
                                  {cond ? 'Yes' : 'No'}
     • a user-facing attribute with a literal value
                                  placeholder="Search"  title="Edit"
     • a `tu()` key missing from lang/en.json or lang/zh.json
     • a key whose Chinese value is identical to the English one

   What is deliberately ignored: className, style, id, name, type, href,
   value, key, data-*, target, rel, method, autoComplete, routes, icon
   names, single symbols, numbers, and anything already inside tu()/__().

   Exit code 1 when findings exist, so it can gate a release.
   ════════════════════════════════════════════════════════════════════ */

import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { parse } from '@babel/parser';
import { TEXT_ATTRS, isAllowed, hasLetters, looksLikeCopy, looksLikeCode, looksLikeCss, hasWord } from './copy-rules.mjs';

const here = path.dirname(fileURLToPath(import.meta.url));
const repo = path.resolve(here, '../..');

const en = JSON.parse(fs.readFileSync(path.join(repo, 'lang/en.json'), 'utf8'));
const zh = JSON.parse(fs.readFileSync(path.join(repo, 'lang/zh.json'), 'utf8'));

/* Copy that must stay exactly as written: brands, technical labels, sample IDs.
   Mirrored in deploy/i18n-ui-coverage.py, tools/i18n/zh-audit.py and the guard
   in preview/render-check.mjs. */
const KEEP_AS_IS = new Set([
    'ui.2026_spanhaul', 'ui.techengy_solutions', 'ui.dcl', 'ui.dcl_ama_accra_021', 'ui.cons',
    'ui.cgh_260831_001', 'ui.cn000', 'ui.cn000000000893472502', 'ui.sph_ak_1042',
    'ui.yt1234567890123', 'ui.yt7939342259138', 'ui.yt893472501cn', 'ui.ctrl_k', 'ui.ai',
    'ui.whatsapp', 'ui.home_user_backups_or_backup', 'ui.whatsapp_cloud_api',
    'ui.title_spanhaul', 'ui.value1_cbm_usd_value2_usd_value3_form_data_currency_valu',
]);

/* Dictionary keys whose value is deliberately Latin (product names). */
const KEEP_DICT = new Set(['tracking.share_whatsapp', 'login.copyright', 'portal.copyright']);

/* A value is Chinese only if it is actually Chinese. The 25 Sep sweep found 207
   values that were the English copy with "（已翻译）" appended — the marker is
   itself Han, so a plain character test called them translated. */
const MARKER = /已翻译|待翻译|translated|TODO|TBD|FIXME/i;
const ALLOWED_LATIN = /^(spanhaul|techengy|paystack|whatsapp|sms|icums|cbm|usd|ghs|pin|otp|api|eta|csv|pdf|https?|meta|waba|graph|dcl|cgh|excel|accra|ghana|china|tema|guangzhou|yiwu|shenzhen|cons|sph|id|ids|status|mode|test|live|draft|air|sea|no|op|sms)$/i;
const isChinese = value => {
    if (typeof value !== 'string') return false;
    if (MARKER.test(value)) return false;
    const han = (value.match(/[\u3400-\u4dbf\u4e00-\u9fff]/g) || []).length;
    if (han === 0) return false;
    const words = (value.replace(/:[A-Za-z_][A-Za-z0-9_]*/g, ' ').match(/[A-Za-z]{3,}/g) || [])
        .filter(w => !ALLOWED_LATIN.test(w));
    return !(han < 3 && words.length >= 4);
};

const findings = [];
const add = (file, line, kind, text) => {
    findings.push({ file: path.relative(repo, file), line, kind, text: text.replace(/\s+/g, ' ').trim() });
};

/* ── JSX ─────────────────────────────────────────────────────────────── */

function scanJsx(file) {
    const source = fs.readFileSync(file, 'utf8');
    let ast;
    try {
        ast = parse(source, { sourceType: 'module', plugins: ['jsx'], errorRecovery: true });
    } catch (error) {
        add(file, 0, 'parse-error', String(error.message));

        return;
    }

    const lineOf = node => (node?.loc ? node.loc.start.line : 0);

    /* Every tu('key') in the file, so a literal inside one is not a finding. */
    const TRANSLATORS = new Set(['tu', 't', '__', 'trans']);
    const uiSlug = text => String(text).toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '').slice(0, 56) || 'x';

    const tuKeys = new Set();       // ui.* slugs from tu('English copy')
    const dictKeys = new Set();     // t('dotted.key') lookups
    const walkGeneric = node => {
        if (!node || typeof node !== 'object') return;
        if (node.type === 'CallExpression' && TRANSLATORS.has(node.callee?.name)) {
            const first = node.arguments?.[0];
            if (first?.type === 'StringLiteral') {
                if (node.callee.name === 'tu') tuKeys.add(`ui.${uiSlug(first.value)}`);
                else dictKeys.add(first.value);
            }
        }
        for (const key of Object.keys(node)) {
            if (key === 'loc' || key === 'leadingComments' || key === 'trailingComments') continue;
            const value = node[key];
            if (Array.isArray(value)) value.forEach(walkGeneric);
            else if (value && typeof value === 'object' && value.type) walkGeneric(value);
        }
    };
    walkGeneric(ast.program);

    /* ui.* keys are checked against Chinese only: the English copy lives inline in
       the component, so an en.json entry is optional (and usually noise). */
    for (const key of tuKeys) {
        if (KEEP_AS_IS.has(key)) continue;
        const value = zh[key];
        if (typeof value !== 'string') add(file, 0, 'ui-missing-zh', key);
        else if (!isChinese(value)) add(file, 0, 'ui-not-han', key);
    }
    for (const key of dictKeys) {
        /* A named key may carry its English inline as the third argument
           (t('a.key', null, 'English')), so a missing en.json entry is only a
           finding when Chinese is missing too. */
        if (!(key in en) && !(key in zh)) add(file, 0, 'key-missing-en', key);
        if (!(key in zh)) add(file, 0, 'key-missing-zh', key);
        else if (zh[key] === en[key] && /[A-Za-z]{3}/.test(en[key] || '') && !KEEP_DICT.has(key)) add(file, 0, 'untranslated', key);
    }

    /* Walk JSX, skipping anything that is already a tu() call. */
    const insideTu = new Set();
    const markTu = node => {
        if (!node || typeof node !== 'object') return;
        if (node.type === 'CallExpression' && ['tu', 't', '__', 'trans'].includes(node.callee?.name)) {
            const first = node.arguments?.[0];
            if (first) insideTu.add(first);
        }
        for (const key of Object.keys(node)) {
            if (key === 'loc') continue;
            const value = node[key];
            if (Array.isArray(value)) value.forEach(markTu);
            else if (value && typeof value === 'object' && value.type) markTu(value);
        }
    };
    markTu(ast.program);

    const visit = node => {
        if (!node || typeof node !== 'object') return;

        if (node.type === 'JSXText') {
            const text = node.value.trim();
            if (looksLikeCopy(text)) add(file, lineOf(node), 'jsx-text', text);
        }

        /* Only text attributes are read by people; className and friends are mechanics. */
        if (node.type === 'JSXAttribute' && node.value?.type === 'StringLiteral' && TEXT_ATTRS.has(node.name?.name)) {
            const text = node.value.value.trim();
            if (looksLikeCopy(text)) add(file, lineOf(node), `attr:${node.name.name}`, text);
        }

        /* Copy rendered through an expression — {cond ? 'Yes' : 'No'} — but only when
           the expression is a CHILD of an element. An attribute value would be a class
           list or a config key, so those are left alone. */
        if (node.type === 'JSXElement' || node.type === 'JSXFragment') {
            for (const child of node.children || []) {
                if (child.type !== 'JSXExpressionContainer' || !child.expression) continue;
                if (['JSXElement', 'JSXFragment', 'CallExpression'].includes(child.expression.type)) continue;
                /* Only strings that ARE the rendered text: the branches of a
                   ternary or short-circuit, or a template literal. Anything deeper
                   (fetch headers, style values, event handlers) is mechanics and is
                   deliberately skipped — chasing it produced hundreds of false alarms. */
                const RENDERABLE = new Set(['ConditionalExpression', 'LogicalExpression', 'ParenthesizedExpression', 'SequenceExpression']);
                const collect = expr => {
                    if (!expr || typeof expr !== 'object') return;
                    if (expr.type === 'StringLiteral' && looksLikeCopy(expr.value) && !insideTu.has(expr)) {
                        add(file, lineOf(expr), 'jsx-expr', expr.value);

                        return;
                    }
                    if (expr.type === 'TemplateLiteral') {
                        const text = expr.quasis.map(q => q.value.cooked || '').join(' ').trim();
                        if (looksLikeCopy(text) && !looksLikeCss(text) && hasWord(text)) add(file, lineOf(expr), 'jsx-expr', text);

                        return;
                    }
                    if (RENDERABLE.has(expr.type)) {
                        Object.entries(expr).forEach(([key, value]) => {
                            if (key === 'loc') return;
                            if (Array.isArray(value)) value.forEach(collect);
                            else if (value && typeof value === 'object' && value.type) collect(value);
                        });
                    }
                };
                collect(child.expression);
            }
        }

        for (const key of Object.keys(node)) {
            if (['loc', 'leadingComments', 'trailingComments'].includes(key)) continue;
            const value = node[key];
            if (Array.isArray(value)) value.forEach(visit);
            else if (value && typeof value === 'object' && value.type) visit(value);
        }
    };
    visit(ast.program);
}

/* ── PHP and Blade ───────────────────────────────────────────────────── */

function scanPhp(file) {
    const source = fs.readFileSync(file, 'utf8');
    const isBlade = file.endsWith('.blade.php');
    source.split('\n').forEach((line, index) => {
        if (/^\s*(\/\/|\*|#)/.test(line)) return;              // comments
        if (/\b(use |namespace |class |function |public |protected |private )/.test(line) && !isBlade) return;

        /* Flash and redirect copy the user reads. Either it goes through __()
           and the Chinese lives in lang/zh.json, or it is a finding. */
        const flash = line.match(/with\(\s*'(?:success|error|status|message|warning|info)'\s*,\s*'([^']{6,})'/g) || [];
        flash.forEach(match => {
            const text = match.match(/'([^']{6,})'\s*$/)?.[1] || '';
            if (hasLetters(text) && !isAllowed(text)) add(file, index + 1, 'php-flash', text);
        });

        /* Every __() key must have a Chinese value beside every other string. */
        for (const match of line.matchAll(/__\(\s*'((?:[^'\\]|\\.){4,})'/g)) {
            const key = match[1].replace(/\\'/g, "'");
            if (key.startsWith('ui.') || key.includes('::')) continue;
            const value = zh[key];
            if (!isChinese(value)) add(file, index + 1, 'php-untranslated', key);
        }

        /* Bare English inside a Blade view (blade files are mostly markup). */
        if (isBlade && !/^\s*(\{\{|@|<\/?\w|\s*$)/.test(line)) {
            const text = line.replace(/<[^>]*>/g, '').trim();
            if (text.length > 3 && hasLetters(text) && !isAllowed(text) && !/[{}@$]/.test(text)) {
                add(file, index + 1, 'blade-text', text);
            }
        }
    });
}

/* ── run ─────────────────────────────────────────────────────────────── */

const args = process.argv.slice(2);
const quiet = args.includes('--quiet');
const oneFile = args.indexOf('--file');
const withPhp = args.includes('--php');

const collect = dir => {
    const out = [];
    for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
        const full = path.join(dir, entry.name);
        if (entry.isDirectory()) out.push(...collect(full));
        else if (/\.jsx$/.test(entry.name)) out.push(full);
    }
    return out;
};

let files = collect(path.join(repo, 'resources/js'));
if (oneFile !== -1) files = [path.resolve(repo, args[oneFile + 1])];

for (const file of files) scanJsx(file);

if (withPhp) {
    const phpFiles = [];
    const collectPhp = dir => {
        for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
            const full = path.join(dir, entry.name);
            if (entry.isDirectory()) collectPhp(full);
            else if (/\.php$/.test(entry.name)) phpFiles.push(full);
        }
    };
    collectPhp(path.join(repo, 'app'));
    collectPhp(path.join(repo, 'resources/views'));
    phpFiles.forEach(scanPhp);
}

/* Report, grouped by file, biggest first. */
const byFile = new Map();
for (const finding of findings) {
    if (!byFile.has(finding.file)) byFile.set(finding.file, []);
    byFile.get(finding.file).push(finding);
}

const ordered = [...byFile.entries()].sort((a, b) => b[1].length - a[1].length);
for (const [file, list] of ordered) {
    console.log(`\n${file}  (${list.length})`);
    if (quiet && list.length > 12) {
        list.slice(0, 12).forEach(f => console.log(`   ${String(f.line).padStart(4)}  ${f.kind. padEnd(16)} ${f.text.slice(0, 90)}`));
        console.log(`   … ${list.length - 12} more`);
    } else {
        list.forEach(f => console.log(`   ${String(f.line).padStart(4)}  ${f.kind.padEnd(16)} ${f.text.slice(0, 90)}`));
    }
}

console.log(`\n${findings.length} findings across ${byFile.size} files`);
process.exit(findings.length ? 1 : 0);
