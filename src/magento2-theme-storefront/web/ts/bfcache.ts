/**
 * Nebula Storefront back/forward cache restore.
 *
 * A page restored from bfcache resumes with the JS state it had when the visitor left, so
 * nothing that ran on load runs again. Magento core's own fix (magento/magento2#40750) adds
 * this to its RequireJS customer-data.js, which Nebula Storefront never loads. On a restore this:
 *  1. reloads the page when the visitor logged in or out since it was rendered;
 *  2. otherwise repaints the header sections, refetching them when stale or invalidated;
 *  3. re-syncs the form key, so a post made after a login or logout is not rejected;
 *  4. closes open dialogs, popovers and header disclosures;
 *  5. dispatches `nft-bfcache-restore` so components (toasts, menus) and modules (customer
 *     prices) refresh their own state.
 *
 * Costs nothing without bfcache: `pageshow` is only `persisted` on a restore.
 */
import initFormKey from './form-key';
import { globals } from './util/globals';
import type { CustomerDataStore } from './store/customer-data';

/**
 * Close one open dialog.
 *
 * Dialogs driven by `x-htmldialog` only reset their Alpine `open` flag on `cancel`, which
 * `close()` never fires. A flag left true makes the next `open = true` a no-op, so the dialog
 * could not be reopened. A synthetic `cancel` runs the component's own close; the direct close
 * covers a dialog nothing listens on.
 *
 * @param {HTMLDialogElement} dialog
 * @returns {void}
 */
function closeDialog(dialog: HTMLDialogElement): void {
    dialog.dispatchEvent(new Event('cancel', { cancelable: true }));
    if (dialog.open) {
        dialog.close();
    }
}

/**
 * Close what the visitor had open when they left the page.
 *
 * @returns {void}
 */
function closePanels(): void {
    document.querySelectorAll<HTMLDialogElement>('dialog[open]').forEach(closeDialog);
    document.querySelectorAll<HTMLElement>('[popover]').forEach((el) => {
        try {
            el.hidePopover();
        } catch {
            // Not open, or the Popover API is missing: nothing to close.
        }
    });
    document.querySelectorAll<HTMLDetailsElement>('header details[open]').forEach((details) => {
        details.open = false;
    });
}

/**
 * Handle one `pageshow`.
 *
 * @param {PageTransitionEvent} event
 * @returns {void}
 */
function onPageShow(event: PageTransitionEvent): void {
    if (!event.persisted) {
        return;
    }
    const store = window.Alpine?.store('customerData') as CustomerDataStore | undefined;
    const result = store?.restore();
    if (result?.authChanged) {
        location.reload();
        return;
    }
    initFormKey();
    closePanels();
    window.dispatchEvent(new CustomEvent('nft-bfcache-restore', {
        detail: {
            previousVersion: result?.previousVersion ?? '',
            version: result?.version ?? '',
        },
    }));
}

/**
 * Listen for bfcache restores when the store enables it.
 *
 * @returns {void}
 */
export default function initBfcache(): void {
    if (globals().bfcacheRestore) {
        window.addEventListener('pageshow', onPageShow);
    }
}
