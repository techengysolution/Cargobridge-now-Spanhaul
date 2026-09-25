/* ════════════════════════════════════════════════════════════════════
   Copy rules — one definition, shared by scan.mjs and wrap.mjs.

   These two tools must agree on what counts as translatable copy. They did
   not, and on 2026-09-25 that cost a whole release: both treated ANY run of
   lowercase words as a class list, so sentences like "message credits left on
   the sending account" were invisible to the scanner AND skipped by the
   codemod. English stayed on the page with every dashboard green.

   Change the rules here, never in one tool only.
   ════════════════════════════════════════════════════════════════════ */

/* Attributes whose text a person reads. Everything else is mechanics. */
export const TEXT_ATTRS = new Set([
    'placeholder', 'title', 'aria-label', 'alt', 'label', 'tooltip', 'hint',
    'help', 'description', 'confirmLabel', 'cancelLabel', 'emptyText', 'subtitle',
    'heading', 'eyebrow',
]);

/* Words that are fine to leave as written: brand names, formats, units. */
export const ALLOWED = new Set([
    'Spanhaul', 'Techengy', 'TECHENGY', 'Ghana', 'China', 'Tema', 'Accra', 'Guangzhou',
    'ICUMS', 'GRA', 'SMS', 'Paystack', 'WhatsApp', 'PDF', 'CSV', 'USD', 'GHS', 'CNY',
    'ID', 'PIN', 'OTP', 'GPS', 'ETA', 'BOE', 'TIN', 'UCR', 'BL', 'CBM', 'KG', 'KG.',
    'IBM', 'Plex', 'kg', 'cm', 'mm', 'AM', 'PM', 'OK', 'No.', 'kg/cbm',
]);

/* Object keys whose string value is copy when a component takes it as a prop.
   Mirrors COPY_PROPS in deploy/i18n-rules.mjs; data keys (value, key, slug,
   status, code) are deliberately absent. */
export const COPY_PROPS = new Set([
    'label', 'title', 'description', 'placeholder', 'text', 'heading', 'hint', 'eyebrow',
    'empty', 'message', 'note', 'tooltip', 'subtitle', 'caption', 'sub', 'footer', 'body',
    'confirmLabel', 'cancelLabel', 'submitLabel', 'error', 'success', 'cta', 'badge', 'unit',
]);

export const hasLetters = text => /[A-Za-z]{2,}/.test(text);

export const isAllowed = text => {
    const words = text.trim().split(/[\s·•|/,:;()[\]{}–—-]+/).filter(Boolean);
    return words.length > 0 && words.every(word => ALLOWED.has(word.replace(/[.:;,!?]+$/, '')));
};

/* Class lists and CSS values, so a className sweep does not drown the report.
   A class list is recognised by its shape — hyphenated or digit-bearing tokens,
   or plain tailwind keywords — and they have to be most of the string. */
const TAILWIND = /^(flex|grid|block|inline|inline-block|hidden|absolute|relative|fixed|sticky|gap|border|rounded|shadow|overflow|uppercase|capitalize|truncate|whitespace|grow|shrink|transition|duration|ring|hover|focus|group|dark|flex-|grid-|items-|justify-|space-|leading-|tracking-|opacity-|col-|row-|top-|left-|right-|bottom-|z-|order-|basis-|break-|select-|pointer-|inset-|w-|h-|min-|max-|p[xy]?-|m[xy]?-|text-|font-|bg-|cursor-)$/;
export const looksLikeCode = text => {
    const value = text.trim();
    if (value.includes(':') && /(hover|focus|sm|md|lg|xl):/.test(value)) return true;
    const tokens = value.split(/\s+/).filter(Boolean);
    if (tokens.length === 1) return /^[a-z][a-z0-9-]*$/.test(value);
    const classy = tokens.filter(token => TAILWIND.test(token) || /-|\d/.test(token));
    return classy.length >= Math.ceil(tokens.length * 0.6);
};

/* Copy reads like words: capitalised, or contains a space, or ends in punctuation. */
export const looksLikeCopy = text => {
    const value = text.trim();
    if (!hasLetters(value)) return false;
    if (looksLikeCode(value)) return false;
    if (isAllowed(value)) return false;
    if (value.includes(' ')) return true;
    return /^[A-Z]/.test(value) || /[.!?…]$/.test(value);
};

/* Template literals carry code as well as copy: print stylesheets written inline,
   and unit fragments like "× × cm" or "1 m³ = kg" that have no word to translate. */
export const looksLikeCss = text => /@media|@import|@supports|box-shadow|font-family|display:\s|position:\s/.test(text);
export const hasWord = text => /[A-Za-z]{3,}/.test(text);
