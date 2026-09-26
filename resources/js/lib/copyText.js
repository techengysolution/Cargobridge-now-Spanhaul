/* ════════════════════════════════════════════════════════════════════
   Copying a value to the clipboard, on the phones people actually hold.

   The owner, 26 September 2026: *"When you copy a package tracking number
   from the customer portal, it rather generate a string of text instead of the
   actual tracking number."*

   Three different routes exist, and only the first is the modern one:

     1. `navigator.clipboard.writeText` — works on https in a real browser tab;
     2. a hidden textarea plus `document.execCommand('copy')` — the route that
        works in older browsers and in some Android WebViews;
     3. `window.prompt` — which does not copy anything. It shows the string in
        a box and asks the customer to select it by hand. On a phone that is
        awkward, in an in-app browser it is often suppressed entirely, and it is
        where "a string of text instead of the tracking number" comes from. It
        is kept only as the very last resort, after the first two have failed.

   The other half of this file is the reason a copy button must never look
   successful when it was not: `copyText` resolves to a boolean, so the caller
   can show "Copied" only when the value really went to the clipboard.
   ════════════════════════════════════════════════════════════════════ */

/**
 * Put `text` on the clipboard.
 *
 * @returns {Promise<boolean>} true when the value reached the clipboard.
 */
export async function copyText(text) {
    const value = String(text ?? '');
    if (value === '') return false;

    /* 1 · the modern API, when it is there and the page is allowed to use it */
    try {
        if (navigator.clipboard?.writeText) {
            await navigator.clipboard.writeText(value);
            return true;
        }
    } catch {
        /* Not fatal: a browser can expose the API and still refuse the write
           (no permission, not focused, an insecure context). Route 2 below is
           the answer to every one of those. */
    }

    /* 2 · the textarea route */
    try {
        const field = document.createElement('textarea');
        field.value = value;
        field.setAttribute('readonly', '');
        field.setAttribute('aria-hidden', 'true');
        /* Off-screen rather than hidden: `display:none` fields cannot be
           selected, and a visible field would flash on the page. */
        field.style.position = 'fixed';
        field.style.top = '0';
        field.style.left = '-9999px';
        document.body.appendChild(field);
        field.select();
        field.setSelectionRange(0, value.length);
        const copied = typeof document.execCommand === 'function' && document.execCommand('copy');
        field.remove();
        if (copied) return true;
    } catch {
        /* fall through */
    }

    /* 3 · the last resort. Honest about it: the caller is told this did not
       copy, and shows the customer something they can select. */
    try {
        window.prompt('Copy:', value);
    } catch {
        /* a browser that blocks even this */
    }
    return false;
}

export default copyText;
