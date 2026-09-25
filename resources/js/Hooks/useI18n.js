/* ════════════════════════════════════════════════════════════════════
   Client-side translation lookups.

   One source of truth: the lang/*.json files at the project root, which the
   PHP side reads through Laravel's translator (__() / trans()). The browser
   gets English compiled in (the fallback) and every other language from the
   server, so there is no second copy of the strings to forget to update.

   Resolution order for a key: the dictionary handed to the page by
   HandleInertiaRequests::share() → the file bundle for the active locale →
   the en.json bundle → the English text written inline in the component.
   The last step is why a missing translation degrades to the original copy
   instead of a bare key on somebody's tracking page.
   ════════════════════════════════════════════════════════════════════ */

import ENGLISH from '@lang-en';

/**
 * Only English is compiled in. A non-English viewer receives their dictionary
 * from the server (window.i18n, written by the Blade root and refreshed from
 * the Inertia props), so switching language is a round trip to /language/zh —
 * never a client-side download of a second copy of the UI.
 */
function bundleFor(locale) {
    return locale === 'en' ? ENGLISH : {};
}

function lookup(source, key) {
    if (!source) return undefined;

    // lang/*.json is FLAT — the literal string "tracking.submit" is the key,
    // because that is the only shape Laravel's JSON translator resolves for
    // PHP. Try that first; walking the dots is a courtesy for nested sources.
    if (typeof source[key] === 'string') return source[key];

    return key.split('.').reduce((node, part) => (node && typeof node === 'object' ? node[part] : undefined), source);
}

/**
 * Explicitly set the language (render check and the standalone preview, which
 * render components without a PHP-rendered page).
 */
export function setI18nDictionary({ locale = 'en', translations = null, available = null } = {}) {
    if (typeof window !== 'undefined') {
        window.i18n = {
            locale,
            translations: translations ?? bundleFor(locale),
            available: available ?? window.i18n?.available ?? null,
        };
    }
}

function dictionaryFor(locale, shared) {
    // A page can legitimately carry `translations: {}` for a locale with no
    // file; the bundle is then the only source. Merging keeps the two in the
    // order the app expects: server-provided wins, bundle fills the gaps.
    const fromBundle = bundleFor(locale);
    if (!shared || typeof shared !== 'object' || Object.keys(shared).length === 0) return fromBundle;

    return { ...fromBundle, ...shared };
}

/**
 * One resolution path on purpose. window.i18n is written by the Blade root
 * before any script runs and re-written by app.jsx from the Inertia page props;
 * both are the same values the server used for @lang() calls, so DOM and mail
 * cannot disagree. Reading the page from inside the hook as well looked tidy but
 * gave the module two sources that could disagree per call site.
 *
 * `override` exists for harnesses (preview/render-check.mjs) that render the
 * real components without a PHP-rendered page. Production never sets it.
 */
let override = null;

export function setI18nOverride(next) {
    override = next;
}

export function i18nState() {
    const win = typeof window !== 'undefined' ? window.i18n : null;
    const source = override ?? win ?? {};
    const locale = source.locale || 'en';
    const dictionary = dictionaryFor(locale, source.translations);

    return { locale, dictionary: Object.keys(dictionary || {}).length ? dictionary : bundleFor(locale) };
}

/**
 * t('tracking.submit', { count: 3 }, 'Track package')
 *   key    — dotted path in lang/<locale>.json
 *   params — :name replacements, same convention as Laravel
 *   fallback — the English copy inline in the component
 */
export function t(key, params = null, fallback = undefined) {
    const { dictionary } = i18nState();
    let value = lookup(dictionary, key);
    if (typeof value !== 'string') value = lookup(bundleFor('en'), key);
    if (typeof value !== 'string') value = typeof fallback === 'string' ? fallback : '';

    // Substitution runs on the fallback too: dropping to English must not cost
    // the importer the number they asked about.
    if (params) {
        Object.entries(params).forEach(([name, replacement]) => {
            value = value.replaceAll(`:${name}`, String(replacement ?? ''));
        });
    }

    return value;
}

/**
 * tu('Welcome back') — translate a piece of English UI copy written in the
 * component itself.
 *
 * Bulk screens (the receiving desk, the package list, sign-in) carry a few
 * hundred short labels each. Keying them by the English string rather than by a
 * hand-named key means converting a page is mechanical — wrap, and the copy is
 * in the dictionary — and a string that has no Chinese entry simply renders the
 * English it already had, which is the only sane failure for a warehouse screen.
 * The slug rule is mirrored by deploy/i18n-ui-coverage.py and by a
 * render-check guard, because a mismatch fails silently — the screen just keeps
 * showing its inline English.
 */
export function uiSlug(text) {
    const slug = String(text).toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '').slice(0, 56);
    return slug || 'x';
}

export function tu(text, params = null) {
    const { dictionary } = i18nState();
    const value = dictionary?.[`ui.${uiSlug(text)}`];

    /* English has no `ui.*` entries by design — the English copy is the key,
       written inline in the component, and duplicating it into en.json would
       only bloat the bundle. So a miss is the normal path for an English
       viewer, and it used to return early, *before* substituting. Every
       `tu("· due :value1", { value1 })` therefore rendered its placeholder
       literally in English — on the live portal. 142 call sites pass params.

       Substitution happens for whichever string wins: the dictionary value when
       there is one, the inline English otherwise. */
    let resolved = typeof value === 'string' ? value : text;

    if (params) {
        resolved = Object.entries(params).reduce(
            (acc, [name, replacement]) => acc.replaceAll(`:${name}`, String(replacement ?? '')),
            resolved,
        );
    }

    return resolved;
}

/** Locales the server says it can render, for the language switcher. */
export function availableLocales() {
    const fromWindow = typeof window !== 'undefined' ? window.i18n?.available : null;
    if (Array.isArray(fromWindow) && fromWindow.length) return fromWindow;

    // Without the server's list there is nothing to switch to: the page came
    // from somewhere other than Laravel (static preview), so render no control
    // rather than offer a language nothing can resolve.
    return [{ code: 'en', name: 'English', native: 'English' }];
}
