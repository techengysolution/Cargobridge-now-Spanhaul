import { AlertTriangle, TriangleAlert } from 'lucide-react';
import { tu } from '@/Hooks/useI18n';

/**
 * Money-safety warnings, in the words of the person who has to act on them.
 *
 * Rendered as a strip above the page rather than a toast: a toast disappears
 * before it is read, and this is something to deal with today, not a notice
 * that something finished.
 *
 * The warnings come from the server already written out — the browser is not
 * the place to decide whether a balance is low.
 */
export default function WarningStrip({ warnings = [], title = 'Needs your attention' }) {
    if (!warnings.length) return null;

    return (
        <section className="warning-strip" aria-label={title}>
            <div className="warning-strip-head">
                <AlertTriangle size={17} />
                <strong>{title}</strong>
            </div>
            <ul>
                {warnings.map(warning => (
                    <li key={warning.key} className={warning.level === 'critical' ? 'critical' : 'warning'}>
                        <TriangleAlert size={16} />
                        <div>
                            <strong>{warning.title}</strong>
                            <p>{warning.detail}</p>
                            {warning.href && <a href={warning.href}>{tu("Open")}</a>}
                        </div>
                    </li>
                ))}
            </ul>
        </section>
    );
}
