import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import { initBanner } from '../src/banner';
import type { NebulaConsentApi } from '../src/index';
import { DENIED, GRANTED, type Choices } from '../src/state';

const MARKUP = `
<div class="nebula-cookie-consent" data-nebula-cookie-consent>
  <section data-nebula-consent-banner hidden>
    <button id="accept" data-nebula-consent-action="accept">Accept</button>
    <button id="reject" data-nebula-consent-action="reject">Reject</button>
    <button id="customize" data-nebula-consent-open>Customize</button>
  </section>
  <dialog data-nebula-consent-dialog>
    <button id="close" data-nebula-consent-close>x</button>
    <input type="checkbox" role="switch" data-nebula-consent-category="preferences">
    <input type="checkbox" role="switch" data-nebula-consent-category="statistics">
    <input type="checkbox" role="switch" data-nebula-consent-category="marketing">
    <button id="save" data-nebula-consent-action="save">Save</button>
  </dialog>
  <button id="reopen" data-nebula-consent-open data-nebula-consent-reopen hidden>Reopen</button>
</div>
<a id="footer" href="#" data-nebula-consent-open>Footer</a>`;

function fakeApi(prompt: boolean, initial: Choices = { ...DENIED }): NebulaConsentApi & { saved: Choices[] } {
    let needs = prompt;
    let choices = { ...initial };
    const saved: Choices[] = [];
    const store = (next: Choices): void => {
        choices = { ...next };
        needs = false;
        saved.push({ ...next });
        window.dispatchEvent(new CustomEvent('nebula-consent-change'));
    };
    return {
        saved,
        config: {} as NebulaConsentApi['config'],
        choices: () => ({ ...choices }),
        signals: () => ({}) as ReturnType<NebulaConsentApi['signals']>,
        needsPrompt: () => needs,
        save: store,
        acceptAll: () => store({ ...GRANTED }),
        rejectAll: () => store({ ...DENIED }),
    };
}

const el = <T extends HTMLElement>(id: string): T => document.getElementById(id) as T;
const dialog = (): HTMLDialogElement => document.querySelector('dialog') as HTMLDialogElement;
const box = (name: string): HTMLInputElement =>
    document.querySelector(`[data-nebula-consent-category="${name}"]`) as HTMLInputElement;

let teardown: () => void = () => {};
beforeEach(() => {
    document.body.innerHTML = MARKUP;
    // jsdom has no modal dialog; model just what the script relies on.
    const proto = HTMLDialogElement.prototype as unknown as Record<string, unknown>;
    proto.showModal = function (this: HTMLDialogElement) {
        this.setAttribute('open', '');
    };
    proto.close = function (this: HTMLDialogElement) {
        if (this.hasAttribute('open')) {
            this.removeAttribute('open');
            this.dispatchEvent(new Event('close'));
        }
    };
});

afterEach(() => {
    teardown();
    document.body.innerHTML = '';
});

describe('banner visibility', () => {
    it('shows the banner and hides the re-open button when an answer is needed', () => {
        teardown = initBanner(fakeApi(true));
        expect(el('customize').closest('section')!.hidden).toBe(false);
        expect(el('reopen').hidden).toBe(true);
    });

    it('keeps the banner hidden and offers the re-open button once answered', () => {
        teardown = initBanner(fakeApi(false));
        expect(document.querySelector('section')!.hidden).toBe(true);
        expect(el('reopen').hidden).toBe(false);
    });

    it('reveals the banner when the required event arrives', () => {
        const api = fakeApi(false);
        teardown = initBanner(api);
        Object.assign(api, { needsPrompt: () => true });
        window.dispatchEvent(new CustomEvent('nebula-consent-required'));
        expect(document.querySelector('section')!.hidden).toBe(false);
    });

    it('does nothing when the markup is absent', () => {
        document.body.innerHTML = '';
        expect(() => initBanner(fakeApi(true))()).not.toThrow();
    });
});

describe('choices', () => {
    it('accept all and reject all go through the API and hide the banner', () => {
        const api = fakeApi(true);
        teardown = initBanner(api);
        el('accept').click();
        expect(api.saved).toEqual([GRANTED]);
        expect(document.querySelector('section')!.hidden).toBe(true);
        expect(el('reopen').hidden).toBe(false);
        el('reject').click();
        expect(api.saved[1]).toEqual(DENIED);
    });

    it('save stores the switches', () => {
        const api = fakeApi(true);
        teardown = initBanner(api);
        el('customize').click();
        box('statistics').checked = true;
        el('save').click();
        expect(api.saved).toEqual([{ preferences: false, statistics: true, marketing: false }]);
        expect(dialog().open).toBe(false);
    });
});

describe('dialog', () => {
    it('opens from the banner, the re-open button and any page element, prefilled', () => {
        teardown = initBanner(fakeApi(false, { preferences: true, statistics: false, marketing: true }));
        for (const id of ['reopen', 'footer']) {
            el(id).click();
            expect(dialog().open).toBe(true);
            expect(box('preferences').checked).toBe(true);
            expect(box('statistics').checked).toBe(false);
            expect(box('marketing').checked).toBe(true);
            dialog().close();
        }
    });

    it('returns focus to the opener when it closes', () => {
        teardown = initBanner(fakeApi(false));
        el('footer').click();
        dialog().close();
        expect(document.activeElement).toBe(el('footer'));
    });

    it('opens as a modal through the native showModal', () => {
        teardown = initBanner(fakeApi(false));
        const calls: number[] = [];
        const original = dialog().showModal;
        dialog().showModal = function (this: HTMLDialogElement) {
            calls.push(1);
            original.call(this);
        };
        el('reopen').click();
        expect(calls).toHaveLength(1);
        expect(dialog().open).toBe(true);
    });

    it('closes from the close button and returns focus', () => {
        teardown = initBanner(fakeApi(false));
        el('reopen').click();
        el('close').click();
        expect(dialog().open).toBe(false);
        expect(document.activeElement).toBe(el('reopen'));
    });

    it('closes on a backdrop click but not on a click inside the dialog', () => {
        teardown = initBanner(fakeApi(false));
        el('reopen').click();
        box('statistics').click();
        expect(dialog().open).toBe(true);
        dialog().click();
        expect(dialog().open).toBe(false);
    });

    it('closes the dialog when a choice is saved elsewhere', () => {
        teardown = initBanner(fakeApi(false));
        el('reopen').click();
        window.dispatchEvent(new CustomEvent('nebula-consent-change'));
        expect(dialog().open).toBe(false);
    });

    it('moves focus to the re-open button when the pressed banner button disappears', () => {
        teardown = initBanner(fakeApi(true));
        el('accept').focus();
        el('accept').click();
        expect(document.activeElement).toBe(el('reopen'));
    });
});
