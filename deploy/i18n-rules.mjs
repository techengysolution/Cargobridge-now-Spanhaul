/* ════════════════════════════════════════════════════════════════════
   i18n-rules.mjs — what counts as untranslated UI copy, in one place.

   Imported by deploy/i18n-ui-scan.mjs (the report), by
   deploy/i18n-ui-wrap.mjs (the fixer) and mirrored by
   preview/render-check.mjs's zh sweep (the guard). The three must agree:
   a rule that lives in two places drifts, and the failure is silent —
   a screen that simply stays English.

   A string is copy when a person reads it. It is NOT copy when it is a
   class name, a CSS value, a data code, a route, a tracking number or a
   brand name. Everything here is a judgement call with the reason
   written next to it.
   ════════════════════════════════════════════════════════════════════ */

/* Attributes whose value is shown to a person. Everything else (className,
   style, key, href, id, name, data-*, type, role, size, weight…) is not copy
   and would drown the report. */
export const COPY_ATTRS = new Set(['placeholder', 'title', 'aria-label', 'alt', 'label']);

/* Props that carry copy only sometimes — report them, judge by eye. */
export const SOFT_ATTRS = new Set(['description', 'empty', 'hint', 'helper', 'tooltip', 'confirmLabel', 'cancelLabel']);

/* Object keys whose value is copy when it is a string — the shape constant
   lists use: { label: 'All plans' }, [['monthly', 'Monthly']]. Data keys such
   as value, key, slug, status and code are deliberately absent. */
export const COPY_PROPS = new Set([
    'label', 'title', 'description', 'placeholder', 'text', 'heading', 'hint', 'empty',
    'message', 'note', 'tooltip', 'subtitle', 'caption', 'sub', 'footer', 'body',
    'confirmLabel', 'cancelLabel', 'submitLabel', 'error', 'success', 'cta', 'badge', 'unit',
]);

/* A string is "English copy" when it has at least two ASCII letters in a row
   and is not one of the shapes that are the same in every language. */
export const ENGLISH = /[A-Za-z]{2,}/;
export const SKIP = [
    /^[a-z0-9_.:/#@-]+$/i,          // slugs, classes, ids, urls, hex
    /^[A-Z0-9_]{2,}$/,              // CONSTANTS, STATUS_CODES
    /^[\d\s.,:%+-]+$/,              // numbers with punctuation
    /^\s*$/,                        // whitespace
];
/* Class names travelled through expressions as strings: 'btn btn-secondary',
   'panel monitor-history-card', 'cb-btn cb-btn-gold cb-btn-lg'. They are code,
   not copy — the giveaway is that every token is lowercase and hyphenated, or
   the string starts with a known style prefix. */
export const STYLE_PREFIX = /^(btn|cb-|panel|card|mobile-|customer-|receive-|staff-|owner-|chip|badge|tag|row|list-|flow-|table|pill|nav-|hero-|stat|bulk-|alert-|banner-|form-|grid-|flex-|text-|bg-|border-|shadow-|pkg-|pack-|batch-|clear-|intake-|verify-|session-|modal-|tool-|side-|head-|main-|sub-|foot-)/;
/* Words that keep a lowercase token from being read as a class: 'sign-in code'
   is copy, 'bulk-result-block success' is not. */
export const ENGLISH_WORDS = new Set(['and', 'or', 'the', 'a', 'an', 'to', 'of', 'in', 'on', 'at', 'for', 'from', 'with', 'without', 'your', 'you', 'we', 'is', 'are', 'was', 'be', 'no', 'not', 'all', 'any', 'new', 'view', 'close', 'save', 'edit', 'add', 'code', 'name', 'date', 'time', 'size', 'weight', 'unit', 'fee', 'tax', 'sign', 'log', 'up', 'down', 'in', 'out', 'per', 'by', 'as', 'kg', 'cbm', 'sms', 'pin', 'step', 'next', 'back', 'yes', 'done', 'here', 'now', 'only', 'more', 'less', 'one', 'two', 'both', 'each', 'open', 'closed', 'ready', 'sent', 'paid', 'due', 'left', 'right', 'top', 'bottom', 'id', 'no.']);
export const looksLikeClasses = (text) => {
    const value = String(text).trim();
    const tokens = value.split(/\s+/);
    if (tokens.length === 0) return false;
    if (/[A-Z]/.test(value) && !/^[A-Z][a-z]*-/.test(value)) return false;   // a capital letter mid-sentence is copy
    const kebab = tokens.filter((t) => /^[a-z0-9]+(-[a-z0-9]+)+$/.test(t)).length;
    const plainWords = tokens.filter((t) => ENGLISH_WORDS.has(t)).length;
    if (plainWords > 0) return false;
    return STYLE_PREFIX.test(value) || kebab >= 1 || tokens.length === 1 && /^[a-z][a-z0-9-]*$/.test(value) && value.length > 3;
};

/* Things that look like English but are not copy: file paths, print CSS,
   sample dates, formulas made of symbols. Translating them would corrupt
   behaviour (the print stylesheet is real CSS) or produce nonsense. */
export const NOT_COPY_SHAPES = [
    /^[@.#\/]/,                       // @media …, .class{}, /home/user/backups
    /^\d{1,2} [A-Z][a-z]{2}$/,          // '08 Sep' — a sample date, not a label
    /^[\s\d\W]+$/,                   // punctuation, symbols, digits only
    /^https?:\/\//,
    /^[a-z-]+\.[a-z]{2,}$/,
];

export const isCopy = (text) => {
    if (NOT_COPY_SHAPES.some((re) => re.test(String(text).trim()))) return false;
    const value = String(text).trim();
    if (!value || !ENGLISH.test(value)) return false;
    if (SKIP.some((re) => re.test(value))) return false;
    if (looksLikeClasses(value)) return false;
    // sample data (tracking numbers pasted as placeholder text) is not copy
    const digits = (value.match(/[0-9]/g) || []).length;
    if (digits / value.length > 0.35) return false;
    return true;
};

/* Words that are the same in Chinese UI, or are proper nouns/brand names we
   deliberately do not translate. Kept small on purpose: every entry here is a
   decision, and a wrong entry hides real English. */
export const KEEP_AS_IS = [
    /^Spanhaul$/, /^Techengy$/, /^Spanhaul\b/, /^IBM Plex/,
    /^(SMS|AI|ETA|CBM|USD|GHS|CNY|ID|OTP|PIN|CSV|PDF|URL|API)$/,
    /^[A-Z][a-z]+ ?(?:Cargo|Logistics|Translog|Freight)$/,   // company names in fixtures
];
export const keepsAsIs = (text) => KEEP_AS_IS.some((re) => re.test(String(text).trim()));

/* Whether a string already sits inside tu()/t()/__()/trans() — checked by
   walking the parents of the node itself, which is what makes ternaries and
   fallbacks safe to inspect. */
export function insideTranslation(startPath, node) {
    let p = startPath;
    while (p) {
        if (p.isCallExpression()) {
            const callee = p.node.callee;
            const name = callee?.type === 'Identifier' ? callee.name
                : callee?.type === 'MemberExpression' && callee.property?.type === 'Identifier' ? callee.property.name
                    : null;
            if (['tu', 't', '__', 'trans', 'trans_choice'].includes(name)) {
                let found = false;
                for (const arg of p.node.arguments) if (arg === node) found = true;
                for (const arg of p.node.arguments) {
                    if (arg && typeof arg === 'object' && arg !== node) {
                        const stack = [arg];
                        while (stack.length) {
                            const current = stack.pop();
                            if (current === node) found = true;
                            if (current && typeof current === 'object' && current.type) {
                                for (const k of Object.keys(current)) {
                                    if (['loc', 'start', 'end'].includes(k)) continue;
                                    const child = current[k];
                                    if (Array.isArray(child)) stack.push(...child.filter((c) => c && c.type));
                                    else if (child && typeof child === 'object' && child.type) stack.push(child);
                                }
                            }
                        }
                    }
                }
                if (found) return true;
            }
        }
        p = p.parentPath;
    }
    return false;
}

export const expressionStack = [];

/* Settings whose VALUES are never copy: an inline style or a class name.
   Without this the scanner reports '3px 8px' and '1px dashed #C08A22'. */
export const NOT_COPY_ATTRS = new Set(['style', 'className', 'class', 'key', 'href', 'src', 'to', 'id', 'name', 'type', 'role', 'value', 'data', 'd', 'viewBox', 'fill', 'stroke', 'xmlns', 'width', 'height']);
export const DATA_PROPS = new Set(['value', 'key', 'id', 'slug', 'code', 'status', 'route', 'href', 'url', 'method', 'type', 'name', 'field', 'column', 'sort', 'dir', 'target', 'rel', 'src', 'srcSet', 'htmlFor', 'autoComplete', 'inputMode', 'pattern', 'role', 'variant', 'size', 'icon', 'to', 'as']);

export const CSS_KEYS = new Set([
    'padding', 'paddingTop', 'paddingRight', 'paddingBottom', 'paddingLeft',
    'margin', 'marginTop', 'marginRight', 'marginBottom', 'marginLeft', 'gap',
    'color', 'background', 'backgroundColor', 'border', 'borderTop', 'borderBottom', 'borderColor',
    'borderRadius', 'boxShadow', 'font', 'fontSize', 'fontWeight', 'fontFamily', 'fontStyle',
    'lineHeight', 'letterSpacing', 'textAlign', 'textTransform', 'display', 'flex', 'flexDirection',
    'alignItems', 'alignSelf', 'justifyContent', 'gridTemplateColumns', 'position', 'top', 'left',
    'right', 'bottom', 'width', 'height', 'minWidth', 'maxWidth', 'minHeight', 'maxHeight',
    'overflow', 'overflowX', 'overflowY', 'whiteSpace', 'wordBreak', 'cursor', 'opacity', 'zIndex',
    'transition', 'transform', 'objectFit', 'aspectRatio', 'textDecoration', 'verticalAlign',
    'strokeWidth', 'strokeLinecap', 'strokeDasharray', 'userSelect', 'pointerEvents', 'boxSizing',
    'inset', 'float', 'clear', 'direction', 'visibility', 'filter', 'backdropFilter', 'mixBlendMode',
].map((k) => k.replace(/[A-Z]/g, (m) => m.toLowerCase())));


/** Entity decode for text that is about to become a JavaScript string. */
export function decodeEntities(text) {
    return String(text)
        .replace(/&nbsp;/g, ' ')
        .replace(/&amp;/g, '&')
        .replace(/&lt;/g, '<')
        .replace(/&gt;/g, '>')
        .replace(/&quot;/g, '"')
        .replace(/&#39;|&apos;/g, "'")
        .replace(/&mdash;/g, '—')
        .replace(/&ndash;/g, '–')
        .replace(/&hellip;/g, '…')
        .replace(/&times;/g, '×')
        .replace(/&middot;/g, '·');
}

/** JSX collapses a newline (and its indentation) to one space; a string
    literal does not. Normalising keeps the rendered text identical when a
    text node is replaced by tu(...). */
export function normalizeText(text) {
    return decodeEntities(String(text).replace(/\s+/g, ' ')).trim();
}

/** The name of a callee, for call()/member.call() shapes. */
export function calleeName(callee) {
    if (!callee) return null;
    if (callee.type === 'Identifier') return callee.name;
    if (callee.type === 'MemberExpression' && callee.property?.type === 'Identifier') return callee.property.name;
    return null;
}

export const TRANSLATION_CALLEES = ['tu', 't', '__', 'trans', 'trans_choice'];
export const isTranslationCallee = (callee) => TRANSLATION_CALLEES.includes(calleeName(callee));

/* ── the one walker ───────────────────────────────────────────────────
   Walks an expression inside {braces} and hands every string that a person
   could read to `visit(node, text)`. JSX subtrees are skipped: a nested
   element's attributes and text are handled by their own visitors, and
   rewriting them from here produced `alt=tu(…)` — no braces — which does not
   compile. That bug is why this function exists in one place only. */
export function walkExpressionStrings(node, visit, translated = false) {
    if (!node || typeof node !== 'object') return;

    if (typeof node.type === 'string' && node.type.startsWith('JSX')) return;

    if (node.type === 'CallExpression') {
        node.arguments.forEach((argument) => walkExpressionStrings(argument, visit, translated || isTranslationCallee(node.callee)));
        return;
    }
    if (node.type === 'StringLiteral') {
        if (!translated && isCopy(node.value) && !keepsAsIs(node.value)) visit(node, node.value.trim(), 'string');
        return;
    }
    if (node.type === 'TemplateLiteral') {
        if (node.expressions.length > 0) {
            if (!translated) visit(node, node.quasis.map((q) => q.value.cooked ?? '').join(' ').trim(), 'template-with-values');
            return;
        }
        const text = node.quasis.map((q) => q.value.cooked ?? '').join('');
        if (!translated && isCopy(text) && !keepsAsIs(text)) visit(node, text.trim(), 'template');
        return;
    }
    if (node.type === 'ObjectExpression') {
        for (const property of node.properties) {
            const key = property.key;
            const name = key?.type === 'Identifier' ? key.name : key?.type === 'StringLiteral' ? key.value : null;
            if (name && (CSS_KEYS.has(String(name)) || DATA_PROPS.has(String(name)))) continue;
            walkExpressionStrings(property.value, visit, translated);
        }
        return;
    }

    for (const key of Object.keys(node)) {
        if (['loc', 'start', 'end', 'leadingComments', 'trailingComments', 'innerComments'].includes(key)) continue;
        const child = node[key];
        if (Array.isArray(child)) child.forEach((c) => walkExpressionStrings(c, visit, translated));
        else if (child && typeof child === 'object' && child.type) walkExpressionStrings(child, visit, translated);
    }
}
