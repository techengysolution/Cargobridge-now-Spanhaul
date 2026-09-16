import { availableLocales, i18nState, t } from '@/Hooks/useI18n';

/* ════════════════════════════════════════════════════════════════════
   Language switcher — English ⇄ 中文 on any screen.

   Plain <a> links on purpose:
     · the choice has to survive a hard reload and land in the session, and a
       full navigation does that without any JS state to re-hydrate;
     · the href is the literal `/language/<code>` path, so no route name is
       needed. That keeps PruneZiggyFromPublicHosts' guarantee intact: the
       public host still ships no internal route table, and this control
       simply cannot leak one.
     · the server redirects back to where you were (TrackingController link
       rules untouched), so a query like ?q=YT7939… is preserved by the
       redirect, not by string surgery here.
   ════════════════════════════════════════════════════════════════════ */

/**
 * `?next=` carries the page the reader is on, so the switcher returns them to
 * that exact URL instead of trusting the session's "previous" value. A guest on
 * a cached or reopened page — or anyone whose session was never written — still
 * lands back on their shipment, with the query intact.
 */
function nextQuery() {
    if (typeof window === 'undefined') return '';
    const here = `${window.location.pathname || '/'}${window.location.search || ''}`;
    if (here.startsWith('/language/')) return '';

    return `?next=${encodeURIComponent(here)}`;
}

export default function LanguageToggle({ className = '', label = null }) {
    const { locale } = i18nState();
    let available = availableLocales();

    // Only offer a switch when there is a second language to switch to.
    if (available.length < 2) return null;

    // On the internal portals the full list is fine; everywhere else keep it
    // to the two languages the business actually works in.
    available = available.slice(0, 4);

    const title = label ?? t('language.switch_to', null, 'Switch language');

    return (
        <span className={`lang-toggle ${className}`.trim()} role="group" aria-label={title} title={title}>
            {available.map(item => {
                const active = item.code === locale;
                return (
                    <a
                        key={item.code}
                        className={`lang-option ${active ? 'is-active' : ''}`.trim()}
                        href={`/language/${item.code}${nextQuery()}`}
                        hrefLang={item.code}
                        lang={item.code}
                        aria-current={active ? 'true' : undefined}
                        rel="nofollow"
                    >
                        {item.native || item.name || item.code}
                    </a>
                );
            })}
        </span>
    );
}
