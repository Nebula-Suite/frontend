/**
 * Review photo viewer on the product page. A thumbnail is a link to the large photo, so without
 * JavaScript it still opens. With it, the photo opens in the page's one native <dialog>: Escape and
 * a click on the backdrop close it, the arrow keys and the two buttons step through that review's
 * photos, and focus goes back to the thumbnail that opened it.
 */
(() => {
    /** @type {HTMLDialogElement|null} */
    const dialog = document.querySelector('dialog[data-nebula-review-viewer]');
    if (!dialog || typeof dialog.showModal !== 'function') {
        return;
    }

    /** @type {HTMLImageElement} */
    const image = dialog.querySelector('[data-image]');
    /** @type {HTMLElement} */
    const title = dialog.querySelector('[data-title]');
    /** @type {HTMLElement} */
    const nav = dialog.querySelector('[data-nav]');
    /** @type {HTMLButtonElement} */
    const prev = dialog.querySelector('[data-prev]');
    /** @type {HTMLButtonElement} */
    const next = dialog.querySelector('[data-next]');

    /** @type {HTMLAnchorElement[]} */
    let photos = [];
    let index = 0;
    /** @type {HTMLAnchorElement|null} */
    let opener = null;

    /**
     * Shows one photo of the current review.
     *
     * @param {number} at
     * @returns {void}
     */
    const show = (at) => {
        index = (at + photos.length) % photos.length;
        const link = photos[index];
        image.src = link.href;
        image.setAttribute('width', link.dataset.width || '');
        image.setAttribute('height', link.dataset.height || '');
        image.alt = link.dataset.label || '';
        title.textContent = link.dataset.label || '';
    };

    /**
     * @param {HTMLAnchorElement} link
     * @returns {void}
     */
    const open = (link) => {
        const list = link.closest('[data-nebula-review-photos]');
        photos = list ? Array.from(list.querySelectorAll('a[data-nebula-review-photo]')) : [link];
        opener = link;
        nav.hidden = photos.length < 2;
        show(photos.indexOf(link));
        dialog.showModal();
    };

    document.addEventListener('click', (event) => {
        const link = event.target instanceof Element ? event.target.closest('a[data-nebula-review-photo]') : null;
        if (!(link instanceof HTMLAnchorElement) || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey) {
            return;
        }
        event.preventDefault();
        open(link);
    });

    dialog.querySelector('[data-close]').addEventListener('click', () => dialog.close());
    prev.addEventListener('click', () => show(index - 1));
    next.addEventListener('click', () => show(index + 1));

    // closedby="any" is not in every browser yet: a click on the backdrop lands on the dialog itself.
    dialog.addEventListener('click', (event) => {
        if (event.target === dialog) {
            dialog.close();
        }
    });

    dialog.addEventListener('keydown', (event) => {
        if (photos.length < 2 || (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight')) {
            return;
        }
        event.preventDefault();
        show(index + (event.key === 'ArrowRight' ? 1 : -1));
    });

    dialog.addEventListener('close', () => {
        image.removeAttribute('src');
        opener?.focus();
        opener = null;
    });
})();
