/**
 * Back link for content that cannot carry an inline handler. The default no-route CMS page ships
 * `<a href="#" data-history-back>` because the storefront CSP drops `unsafe-inline` for scripts.
 */

/**
 * Go back one page when the click landed on a `[data-history-back]` link.
 *
 * @param {MouseEvent} event
 * @returns {void}
 */
export function goBack(event: MouseEvent): void {
    const target = event.target;
    if (!(target instanceof Element)) {
        return;
    }
    if (target.closest('[data-history-back]') === null) {
        return;
    }
    event.preventDefault();
    history.back();
}

/**
 * Listen for clicks on back links.
 *
 * @returns {void}
 */
export default function initHistoryBack(): void {
    document.addEventListener('click', goBack);
}
