import { afterEach, describe, expect, it } from 'vitest';
import { DENIED, GRANTED, type Choices } from '../src/state';
import { SELECTOR, activate, startGating, usableSrc } from '../src/gating';

const STATS: Choices = { preferences: false, statistics: true, marketing: false };

function gated(category: string, src: string | null, extra = ''): HTMLScriptElement {
    const tpl = document.createElement('template');
    const dataSrc = src === null ? '' : ` data-src="${src}"`;
    tpl.innerHTML = `<script type="text/plain" data-nebula-consent="${category}"${dataSrc} ${extra}></script>`;
    const tag = tpl.content.firstElementChild as HTMLScriptElement;
    document.body.append(tag);
    return tag;
}

const live = (): HTMLScriptElement[] =>
    [...document.querySelectorAll<HTMLScriptElement>('script')].filter((s) => !s.matches(SELECTOR));

afterEach(() => {
    document.body.innerHTML = '';
});

describe('activate', () => {
    it('leaves every tag inert while nothing is granted', () => {
        gated('statistics', 'https://cdn.example.com/a.js');
        gated('marketing', 'https://cdn.example.com/b.js');

        expect(activate({ ...DENIED })).toBe(0);
        expect(live()).toHaveLength(0);
    });

    it('starts only the granted category, once', () => {
        const stats = gated('statistics', 'https://cdn.example.com/a.js');
        gated('marketing', 'https://cdn.example.com/b.js');

        expect(activate(STATS)).toBe(1);
        expect(activate(STATS)).toBe(0);
        expect(live().map((s) => s.src)).toEqual(['https://cdn.example.com/a.js']);
        expect(stats.dataset.nebulaConsentState).toBe('loaded');
        expect(stats.nextElementSibling).toBe(live()[0]);
    });

    it('copies the allowed attributes and the module type, nothing else', () => {
        gated(
            'statistics',
            'https://cdn.example.com/a.js',
            'data-module data-attr-async data-attr-crossorigin="anonymous" data-attr-integrity="sha384-x" data-attr-onload="alert(1)"',
        );
        activate(STATS);

        const [script] = live();
        expect(script.type).toBe('module');
        expect(script.hasAttribute('async')).toBe(true);
        expect(script.getAttribute('crossorigin')).toBe('anonymous');
        expect(script.getAttribute('integrity')).toBe('sha384-x');
        expect(script.hasAttribute('onload')).toBe(false);
    });

    it('keeps document order unless async is asked for', () => {
        gated('statistics', 'https://cdn.example.com/a.js');
        activate(STATS);

        expect(live()[0].async).toBe(false);
    });

    it('refuses a tag without a usable src and never runs its body', () => {
        const inline = gated('statistics', null);
        inline.textContent = 'window.ran = true';
        const js = gated('statistics', 'javascript:alert(1)');
        const http = gated('statistics', 'http://cdn.example.com/a.js');

        expect(activate({ ...GRANTED })).toBe(0);
        expect(live()).toHaveLength(0);
        for (const tag of [inline, js, http]) {
            expect(tag.dataset.nebulaConsentState).toBe('refused');
        }
    });

    it('ignores unknown categories, necessary included', () => {
        gated('necessary', 'https://cdn.example.com/a.js');
        gated('everything', 'https://cdn.example.com/b.js');

        expect(activate({ ...GRANTED })).toBe(0);
    });
});

describe('usableSrc', () => {
    it('accepts https and same-origin URLs only', () => {
        const base = 'http://shop.test/';
        expect(usableSrc('https://cdn.example.com/a.js', base)).toBe('https://cdn.example.com/a.js');
        expect(usableSrc('/static/a.js', base)).toBe('http://shop.test/static/a.js');
        expect(usableSrc('http://evil.test/a.js', base)).toBeNull();
        expect(usableSrc('data:text/javascript,1', base)).toBeNull();
        expect(usableSrc(undefined, base)).toBeNull();
    });
});

describe('startGating', () => {
    it('activates on a later grant without a reload', () => {
        let choices: Choices = { ...DENIED };
        gated('statistics', 'https://cdn.example.com/a.js');
        startGating({ choices: () => choices });
        expect(live()).toHaveLength(0);

        choices = STATS;
        window.dispatchEvent(new CustomEvent('nebula-consent-change'));
        expect(live()).toHaveLength(1);

        window.dispatchEvent(new CustomEvent('nebula-consent-change'));
        expect(live()).toHaveLength(1);
    });
});
