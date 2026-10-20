/**
 * The banner, the preferences dialog and the re-open button. All markup is rendered by
 * consent.phtml (hidden, so cached pages are identical for everyone); this file only reveals it
 * from the consent state and wires the buttons by data attribute, with one delegated listener.
 */
import type { NebulaConsentApi } from './index';
import type { Choices } from './state';

const CATEGORIES = ['preferences', 'statistics', 'marketing'] as const;

function closest<T extends Element>(target: EventTarget | null, selector: string): T | null {
    return target instanceof Element ? target.closest<T>(selector) : null;
}

/** Wires the markup; the returned function removes the page-level listeners again (tests). */
export function initBanner(api: NebulaConsentApi, root: ParentNode = document): () => void {
    const off = new AbortController();
    const wrapper = root.querySelector<HTMLElement>('[data-nebula-cookie-consent]');
    const banner = wrapper?.querySelector<HTMLElement>('[data-nebula-consent-banner]');
    const dialog = wrapper?.querySelector<HTMLDialogElement>('[data-nebula-consent-dialog]');
    const reopen = wrapper?.querySelector<HTMLElement>('[data-nebula-consent-reopen]');
    if (!wrapper || !banner || !dialog || !reopen) {
        return () => {};
    }
    const switches = (): Record<(typeof CATEGORIES)[number], HTMLInputElement | null> => ({
        preferences: dialog.querySelector('[data-nebula-consent-category="preferences"]'),
        statistics: dialog.querySelector('[data-nebula-consent-category="statistics"]'),
        marketing: dialog.querySelector('[data-nebula-consent-category="marketing"]'),
    });

    // The element that had focus when the dialog opened; a click on a button does not focus it
    // in every browser, so the opener is remembered explicitly.
    let opener: HTMLElement | null = null;

    const sync = (): void => {
        const required = api.needsPrompt();
        banner.hidden = !required;
        reopen.hidden = required;
    };

    const fill = (): void => {
        const choices = api.choices();
        const fields = switches();
        for (const key of CATEGORIES) {
            const field = fields[key];
            if (field) {
                field.checked = choices[key];
            }
        }
    };

    const readSwitches = (): Choices => {
        const fields = switches();
        return {
            preferences: !!fields.preferences?.checked,
            statistics: !!fields.statistics?.checked,
            marketing: !!fields.marketing?.checked,
        };
    };

    const openDialog = (from: HTMLElement | null): void => {
        opener = from;
        fill();
        window.dispatchEvent(new CustomEvent('nebula-consent-open'));
    };

    // Opening and closing belong to x-htmldialog on the dialog (consent.phtml); every way of closing
    // ends in the dialog's close event, where focus goes back.
    dialog.addEventListener('close', () => {
        const target = opener && opener.isConnected && !opener.hidden ? opener : reopen.hidden ? null : reopen;
        opener = null;
        target?.focus();
    });

    wrapper.addEventListener('click', (event) => {
        const action = closest<HTMLElement>(event.target, '[data-nebula-consent-action]')?.dataset.nebulaConsentAction;
        if (action === 'accept') {
            api.acceptAll();
        } else if (action === 'reject') {
            api.rejectAll();
        } else if (action === 'save') {
            api.save(readSwitches());
        }
    });

    // Any element anywhere on the page can re-open the dialog (a footer link, for one).
    document.addEventListener('click', (event) => {
        const trigger = closest<HTMLElement>(event.target, '[data-nebula-consent-open]');
        if (trigger) {
            event.preventDefault();
            openDialog(trigger);
        }
    }, { signal: off.signal });

    window.addEventListener('nebula-consent-required', sync, { signal: off.signal });
    window.addEventListener('nebula-consent-change', () => {
        // Focus must not fall to <body> when the button that was pressed disappears.
        const focusLost = banner.contains(document.activeElement) || dialog.open;
        const wasDialog = dialog.open;
        opener = null;
        sync();
        if (focusLost && !wasDialog) {
            reopen.focus();
        }
    }, { signal: off.signal });

    sync();
    return () => off.abort();
}
