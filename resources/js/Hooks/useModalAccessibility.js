import { useEffect } from 'react';

let modalSequence = 0;

/**
 * Adds consistent dialog semantics, keyboard dismissal and focus trapping to
 * the portal's lightweight modal panels without coupling each form to a UI
 * library. The button or link that opened the dialog receives focus again
 * after it closes.
 */
export default function useModalAccessibility() {
    useEffect(() => {
        let activeModal = null;
        let returnFocus = null;

        const focusable = modal => [...modal.querySelectorAll(
            'button:not([disabled]), a[href], input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])',
        )].filter(element => element.getClientRects().length > 0);

        const refresh = () => {
            const modal = document.querySelector('.modal-layer .modal');
            if (modal === activeModal) return;

            if (!modal) {
                activeModal = null;
                if (returnFocus?.isConnected) returnFocus.focus();
                returnFocus = null;
                return;
            }

            returnFocus = document.activeElement;
            activeModal = modal;
            modal.setAttribute('role', 'dialog');
            modal.setAttribute('aria-modal', 'true');

            if (!modal.hasAttribute('aria-label') && !modal.hasAttribute('aria-labelledby')) {
                const heading = modal.querySelector('h1, h2');
                if (heading) {
                    heading.id ||= `portal-modal-title-${++modalSequence}`;
                    modal.setAttribute('aria-labelledby', heading.id);
                }
            }

            requestAnimationFrame(() => {
                const preferred = modal.querySelector('[autofocus]')
                    || modal.querySelector('input:not([type="hidden"]):not([disabled]), select:not([disabled]), textarea:not([disabled])')
                    || modal.querySelector('button:not([disabled]), a[href]');
                preferred?.focus();
            });
        };

        const close = () => {
            if (!activeModal) return;
            const closeButton = activeModal.querySelector('[aria-label^="Close"], [aria-label*="close" i]');
            const scrim = activeModal.closest('.modal-layer')?.querySelector('.modal-scrim');
            (closeButton || scrim)?.click();
        };

        const onKeyDown = event => {
            if (!activeModal) return;
            if (event.key === 'Escape') {
                event.preventDefault();
                close();
                return;
            }
            if (event.key !== 'Tab') return;

            const items = focusable(activeModal);
            if (!items.length) {
                event.preventDefault();
                return;
            }
            const first = items[0];
            const last = items[items.length - 1];
            if (event.shiftKey && document.activeElement === first) {
                event.preventDefault();
                last.focus();
            } else if (!event.shiftKey && document.activeElement === last) {
                event.preventDefault();
                first.focus();
            }
        };

        const observer = new window.MutationObserver(refresh);
        observer.observe(document.body, { childList: true, subtree: true });
        document.addEventListener('keydown', onKeyDown, true);
        refresh();

        return () => {
            observer.disconnect();
            document.removeEventListener('keydown', onKeyDown, true);
        };
    }, []);
}
