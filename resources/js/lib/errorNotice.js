/* ════════════════════════════════════════════════════════════════════
   Surfaces failures that would otherwise be silent.

   Laravel answers a failed form with a 302 back to the same page, with the
   validation messages in props.errors. Inertia follows the redirect and the
   page re-renders with no visible sign that anything went wrong. A server
   error or dropped connection is no better: nothing happens on screen.

   This module listens to every Inertia navigation and posts a notice on the
   window whenever:
     - the response carries validation errors (props.errors), or
     - the request failed outright (server error, network error).

   ErrorNotice (mounted once, in app.jsx) shows the notice. Pages keep their
   own inline field errors; this is the catch-all so a message is never lost.
   ════════════════════════════════════════════════════════════════════ */

import { router } from '@inertiajs/react';

export const ERROR_NOTICE_EVENT = 'app:error-notice';

export function postErrorNotice(message) {
    if (typeof window === 'undefined' || !message) return;
    window.dispatchEvent(new CustomEvent(ERROR_NOTICE_EVENT, { detail: { message } }));
}

function firstValidationMessage(errors) {
    if (!errors || typeof errors !== 'object') return null;
    const values = Object.values(errors).filter(v => typeof v === 'string' && v.trim() !== '');
    return values.length ? values[0] : null;
}

/** Call once at startup. Returns a function that removes the listeners. */
export function installErrorNotices({ requestFailedMessage }) {
    const offSuccess = router.on('success', event => {
        const message = firstValidationMessage(event.detail.page?.props?.errors);
        if (message) postErrorNotice(message);
    });

    const offInvalid = router.on('invalid', event => {
        const status = event.detail.response?.status;
        postErrorNotice(status ? `${requestFailedMessage} (${status})` : requestFailedMessage);
        event.preventDefault();
    });

    const offException = router.on('exception', () => {
        postErrorNotice(requestFailedMessage);
    });

    return () => { offSuccess(); offInvalid(); offException(); };
}
