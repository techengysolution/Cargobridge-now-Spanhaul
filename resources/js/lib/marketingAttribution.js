const STORAGE_KEY = 'spanhaul.marketing_attribution.v1';

export const ATTRIBUTION_FIELDS = [
    'utm_source',
    'utm_medium',
    'utm_campaign',
    'utm_content',
    'landing_page',
    'referrer',
];

const LIMITS = {
    utm_source: 100,
    utm_medium: 100,
    utm_campaign: 100,
    utm_content: 100,
    landing_page: 500,
    referrer: 500,
};

function clean(value, limit) {
    return String(value || '').trim().slice(0, limit);
}

function currentPath(fallbackUrl = '') {
    if (typeof window !== 'undefined' && window.location) {
        return clean(window.location.pathname, LIMITS.landing_page);
    }

    return clean(String(fallbackUrl || '').split(/[?#]/)[0], LIMITS.landing_page);
}

function currentParams(fallbackUrl = '') {
    try {
        if (typeof window !== 'undefined' && window.location) {
            return new URLSearchParams(window.location.search);
        }

        return new URL(fallbackUrl, 'https://track.techengysolutions.com').searchParams;
    } catch {
        return new URLSearchParams();
    }
}

function externalReferrer() {
    if (typeof document === 'undefined' || !document.referrer) return '';

    try {
        const referrer = new URL(document.referrer);
        const currentOrigin = typeof window !== 'undefined' ? window.location.origin : '';
        return referrer.origin !== currentOrigin
            ? clean(referrer.href, LIMITS.referrer)
            : '';
    } catch {
        return '';
    }
}

function readStored() {
    if (typeof window === 'undefined' || !window.sessionStorage) return {};

    try {
        const value = JSON.parse(window.sessionStorage.getItem(STORAGE_KEY) || '{}');
        return value && typeof value === 'object' ? value : {};
    } catch {
        return {};
    }
}

function writeStored(value) {
    if (typeof window === 'undefined' || !window.sessionStorage) return;

    try {
        window.sessionStorage.setItem(STORAGE_KEY, JSON.stringify(value));
    } catch {
        // Attribution must never prevent a visitor from browsing or submitting.
    }
}

/**
 * Preserve first-touch campaign context for the current browser tab.
 * Existing values win, so an internal campaign link cannot overwrite the
 * LinkedIn, search or referral source that originally brought the visitor in.
 */
export function captureMarketingAttribution(fallbackUrl = '') {
    const stored = readStored();
    const params = currentParams(fallbackUrl);
    const incoming = {
        utm_source: clean(params.get('utm_source'), LIMITS.utm_source),
        utm_medium: clean(params.get('utm_medium'), LIMITS.utm_medium),
        utm_campaign: clean(params.get('utm_campaign'), LIMITS.utm_campaign),
        utm_content: clean(params.get('utm_content'), LIMITS.utm_content),
    };

    const next = {
        utm_source: clean(stored.utm_source || incoming.utm_source, LIMITS.utm_source),
        utm_medium: clean(stored.utm_medium || incoming.utm_medium, LIMITS.utm_medium),
        utm_campaign: clean(stored.utm_campaign || incoming.utm_campaign, LIMITS.utm_campaign),
        utm_content: clean(stored.utm_content || incoming.utm_content, LIMITS.utm_content),
        landing_page: clean(stored.landing_page || currentPath(fallbackUrl), LIMITS.landing_page),
        referrer: clean(stored.referrer || externalReferrer(), LIMITS.referrer),
    };

    writeStored(next);

    return next;
}

export function attributionForForm(fallbackUrl = '') {
    const attribution = captureMarketingAttribution(fallbackUrl);

    return {
        ...attribution,
        utm_source: attribution.utm_source || 'website',
    };
}
