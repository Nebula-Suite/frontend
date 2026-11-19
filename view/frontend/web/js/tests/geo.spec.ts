import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { init } from '../src/index';

const flush = async (): Promise<void> => {
    await vi.waitFor(() => expect(document.documentElement.dataset.nebulaConsent).not.toBe('pending'));
};

function island(extra: Record<string, unknown> = {}): void {
    const cfg = JSON.stringify({
        enabled: true,
        privacyUrl: '',
        policyVersion: 1,
        lifetimeDays: 365,
        websiteId: 1,
        coreCookieLifetime: 100,
        geoUrl: '/nebula_consent/geo/scope',
        gpc: true,
        ...extra,
    });
    const tags = JSON.stringify({ regions: ['DE'], ga: { id: 'G-ABC', orders: null }, ads: null });
    document.body.innerHTML = `<div class="nebula-cookie-consent" data-config='${cfg}' data-tags='${tags}'></div>`;
}

function answer(body: unknown, ok = true): void {
    vi.stubGlobal('fetch', vi.fn(async () => ({ ok, json: async () => body })));
}

function setGpc(value: boolean | undefined): void {
    Object.defineProperty(navigator, 'globalPrivacyControl', { value, configurable: true });
}

let required: Event[];
const onRequired = (event: Event): number => required.push(event);

beforeEach(() => {
    required = [];
    window.addEventListener('nebula-consent-required', onRequired);
});

afterEach(() => {
    window.removeEventListener('nebula-consent-required', onRequired);
    vi.unstubAllGlobals();
    setGpc(undefined);
    delete window.nebulaConsent;
    delete window.dataLayer;
    delete window.gtag;
    delete window.uetq;
    delete document.documentElement.dataset.nebulaConsent;
    document.head.innerHTML = '';
    document.body.innerHTML = '';
    document.cookie = 'nebula_consent=; max-age=0; path=/';
    localStorage.clear();
});

describe('consent regions', () => {
    it('asks a visitor inside the regions', async () => {
        island();
        answer({ applies: true });
        init();
        expect(document.documentElement.dataset.nebulaConsent).toBe('pending');
        await flush();
        expect(document.documentElement.dataset.nebulaConsent).toBe('required');
        expect(required).toHaveLength(1);
    });

    it('does not ask a visitor outside them, allows everything and stores nothing', async () => {
        island();
        answer({ applies: false });
        init();
        await flush();
        expect(document.documentElement.dataset.nebulaConsent).toBe('given');
        expect(required).toHaveLength(0);
        expect(document.cookie).not.toContain('nebula_consent');
        expect(document.head.querySelector('script')?.getAttribute('src')).toContain('G-ABC');
        const update = (window.dataLayer as ArrayLike<unknown>[]).map((e) => Array.from(e)).find((c) => c[1] === 'update');
        expect(update?.[2]).toMatchObject({ ad_storage: 'granted', analytics_storage: 'granted' });
    });

    it.each([
        ['an error status', () => answer({}, false)],
        ['a malformed body', () => answer('nope')],
        ['a network failure', () => vi.stubGlobal('fetch', vi.fn(async () => { throw new Error('offline'); }))],
    ])('asks when the check fails with %s', async (_name, arrange) => {
        island();
        arrange();
        init();
        await flush();
        expect(required).toHaveLength(1);
    });

    it('never calls the endpoint without regions or for a visitor who already answered', () => {
        const fetchSpy = vi.fn();
        vi.stubGlobal('fetch', fetchSpy);
        island({ geoUrl: '' });
        init();
        expect(document.documentElement.dataset.nebulaConsent).toBe('required');
        delete window.nebulaConsent;
        island();
        const rec = { v: 1, pv: 1, ts: Date.now() - 1000, id: 'x', c: { preferences: true, statistics: true, marketing: true } };
        document.cookie = `nebula_consent=${encodeURIComponent(JSON.stringify(rec))}; path=/`;
        init();
        expect(document.documentElement.dataset.nebulaConsent).toBe('given');
        expect(fetchSpy).not.toHaveBeenCalled();
    });

    it('sends the request without cache and with the page origin only', async () => {
        island();
        answer({ applies: true });
        init();
        await flush();
        const [url, options] = vi.mocked(fetch).mock.calls[0];
        expect(url).toBe('/nebula_consent/geo/scope');
        expect(options).toMatchObject({ cache: 'no-store', credentials: 'same-origin' });
    });
});

describe('Global Privacy Control', () => {
    it('denies marketing for a visitor outside the regions', async () => {
        setGpc(true);
        island();
        answer({ applies: false });
        init();
        await flush();
        const update = (window.dataLayer as ArrayLike<unknown>[]).map((e) => Array.from(e)).find((c) => c[1] === 'update');
        expect(update?.[2]).toMatchObject({ ad_storage: 'denied', ad_user_data: 'denied', analytics_storage: 'granted' });
    });

    it('keeps marketing off in the stored record after Accept all', () => {
        setGpc(true);
        island({ geoUrl: '' });
        init()!.acceptAll();
        const record = JSON.parse(decodeURIComponent(document.cookie.split('; ').find((c) => c.startsWith('nebula_consent='))!.split('=')[1]));
        expect(record.c).toEqual({ preferences: true, statistics: true, marketing: false });
    });

    it('is ignored when the shop does not honour it', () => {
        setGpc(true);
        island({ geoUrl: '', gpc: false });
        init()!.acceptAll();
        expect(init()!.choices().marketing).toBe(true);
    });

    it('holds marketing off for a stored record that allowed it earlier', () => {
        setGpc(true);
        island({ geoUrl: '' });
        const rec = { v: 1, pv: 1, ts: Date.now() - 1000, id: 'x', c: { preferences: true, statistics: true, marketing: true } };
        document.cookie = `nebula_consent=${encodeURIComponent(JSON.stringify(rec))}; path=/`;
        init();
        const update = (window.dataLayer as ArrayLike<unknown>[]).map((e) => Array.from(e)).find((c) => c[1] === 'update');
        expect(update?.[2]).toMatchObject({ ad_storage: 'denied', analytics_storage: 'granted' });
    });
});
