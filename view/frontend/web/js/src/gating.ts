/**
 * Script gating loader (Siteation/nebula-frontend#951, decision 6).
 *
 * Gated scripts sit in the page as inert tags, rendered by Model\GatedScripts or written by hand
 * by any module or theme:
 *
 *   <script type="text/plain" data-nebula-consent="statistics"
 *           data-src="https://cdn.example.com/a.js" data-attr-async></script>
 *
 * Once the category is granted, the tag is replaced by a real `<script src>` carrying the
 * `data-attr-*` attributes (and `type="module"` when `data-module` is set). Each tag activates
 * once: the original is marked `data-nebula-consent-state="loaded"` and kept, so a later grant
 * never runs it twice. A later grant activates without a reload; a later withdrawal cannot
 * unload a script that already ran, so it takes effect on the next page.
 *
 * Only `src` is supported. An inline body would need `unsafe-inline`, so a tag without a usable
 * `data-src` is marked `refused` and never runs.
 */
import type { Choices } from './state';

export const SELECTOR = 'script[type="text/plain"][data-nebula-consent]';
export const ALLOWED_ATTRIBUTES = ['async', 'defer', 'crossorigin', 'integrity', 'referrerpolicy', 'id'] as const;
const CATEGORIES: ReadonlyArray<keyof Choices> = ['preferences', 'statistics', 'marketing'];

function isCategory(value: string | undefined): value is keyof Choices {
    return CATEGORIES.includes(value as keyof Choices);
}

/** An absolute https URL or a same-origin URL; never `javascript:`, `data:` or plain http. */
export function usableSrc(raw: string | undefined, base: string = document.baseURI): string | null {
    if (!raw) {
        return null;
    }
    let url: URL;
    try {
        url = new URL(raw, base);
    } catch {
        return null;
    }
    const sameOrigin = url.origin === new URL(base).origin;
    return url.protocol === 'https:' || sameOrigin ? url.href : null;
}

/** Activates every pending tag whose category is granted; returns how many it started. */
export function activate(choices: Choices, root: ParentNode = document): number {
    let started = 0;
    root.querySelectorAll<HTMLScriptElement>(SELECTOR).forEach((tag) => {
        if (tag.dataset.nebulaConsentState) {
            return;
        }
        const category = tag.dataset.nebulaConsent;
        if (!isCategory(category) || !choices[category]) {
            return;
        }
        const src = usableSrc(tag.dataset.src);
        if (!src) {
            tag.dataset.nebulaConsentState = 'refused';
            return;
        }
        const script = document.createElement('script');
        if (tag.hasAttribute('data-module')) {
            script.type = 'module';
        }
        for (const name of ALLOWED_ATTRIBUTES) {
            const value = tag.getAttribute(`data-attr-${name}`);
            if (value !== null) {
                script.setAttribute(name, value);
            }
        }
        // A dynamically inserted script runs async by default; keep document order unless asked.
        if (!tag.hasAttribute('data-attr-async')) {
            script.async = false;
        }
        script.src = src;
        tag.dataset.nebulaConsentState = 'loaded';
        tag.after(script);
        started++;
    });
    return started;
}

interface ConsentSource {
    choices(): Choices;
}

/** Activates what is already granted, then again on every saved choice. */
export function startGating(api: ConsentSource): void {
    activate(api.choices());
    window.addEventListener('nebula-consent-change', () => activate(api.choices()));
}
