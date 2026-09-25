import { router } from '@inertiajs/react';
import { tu } from '@/Hooks/useI18n';

/**
 * Shared pagination footer for any Inertia paginator payload.
 *
 * Pass the whole paginator object (it needs `links`, `from`, `to`, `total`).
 * Renders nothing at all when there is only a single page, so pages can use
 * it unconditionally without showing an empty strip.
 */
export default function Pagination({ paginator, preserveScroll = true }) {
    if (!paginator || !Array.isArray(paginator.links)) {
        return null;
    }

    const pageCount = paginator.last_page ?? paginator.links.filter((l) => l.url).length;
    if (pageCount <= 1) {
        return null;
    }

    return (
        <div className="pagination">
            <span> {tu("Showing")} {paginator.from ?? 0}–{paginator.to ?? 0} of {paginator.total}
            </span>
            <div>
                {paginator.links.map((link, index) => (
                    <button
                        key={index}
                        type="button"
                        disabled={!link.url}
                        className={link.active ? 'active' : ''}
                        onClick={() => link.url && router.get(link.url, {}, { preserveScroll })}
                        dangerouslySetInnerHTML={{ __html: link.label }}
                    />
                ))}
            </div>
        </div>
    );
}
