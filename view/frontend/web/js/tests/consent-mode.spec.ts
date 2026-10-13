import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import {
    GTAG_SRC,
    WAIT_FOR_UPDATE,
    defaultPayload,
    readTags,
    startConsentMode,
    type TagsConfig,
} from '../src/consent-mode';
import { DENIED, GRANTED, signals, type Choices } from '../src/state';
import { init } from '../src/index';

const tags = (over: Partial<TagsConfig> = {}): TagsConfig => ({ regions: [], ga: null, ads: null, ...over });

/** Each gtag() call as its array of arguments, in order. */
function calls(): unknown[][] {
    return (window.dataLayer ?? [])
        .filter((e): e is ArrayLike<unknown> => typeof e === 'object' && e !== null && 'length' in e)
        .map((e) => Array.from(e));
}

const start = startConsentMode;

/** Window listeners added by a test (init() registers one), removed again so tests stay apart. */
const listeners: EventListener[] = [];

function reset(): void {
    while (listeners.length) {
        window.removeEventListener('nebula-consent-change', listeners.pop()!);
    }
    delete window.dataLayer;
    delete window.gtag;
    delete window.uetq;
    delete window.nebulaConsent;
    document.head.innerHTML = '';
    document.body.innerHTML = '';
    for (const c of document.cookie.split('; ')) {
        const name = c.split('=')[0];
        if (name) {
            document.cookie = `${name}=; max-age=0; path=/`;
        }
    }
    localStorage.clear();
}

beforeEach(() => {
    reset();
    const add = window.addEventListener.bind(window);
    vi.spyOn(window, 'addEventListener').mockImplementation(((type: string, fn: EventListener, opts?: unknown) => {
        if (type === 'nebula-consent-change') {
            listeners.push(fn);
        }
        add(type, fn, opts as AddEventListenerOptions);
    }) as typeof window.addEventListener);
});
afterEach(() => {
    reset();
    vi.restoreAllMocks();
});

describe('default call', () => {
    it('denies every one of the seven signals and waits for an update', () => {
        start(tags(), null);
        const first = calls()[0];
        expect(first[0]).toBe('consent');
        expect(first[1]).toBe('default');
        expect(first[2]).toEqual({ ...signals(DENIED), wait_for_update: WAIT_FOR_UPDATE });
        expect(Object.keys(first[2] as object).filter((k) => k !== 'wait_for_update')).toHaveLength(7);
        expect((first[2] as Record<string, string>).analytics_storage).toBe('denied');
        expect((first[2] as Record<string, string>).ad_user_data).toBe('denied');
    });

    it('is the first thing queued, then redaction, before any script exists', () => {
        start(tags({ ga: { id: 'G-1', orders: null } }), null);
        expect(calls().map((c) => c.slice(0, 2).join(' '))).toEqual(['consent default', 'set ads_data_redaction']);
        expect(document.head.querySelector('script')).toBeNull();
    });

    it('limits the default to the configured regions', () => {
        expect(defaultPayload(['DE', 'NL']).region).toEqual(['DE', 'NL']);
        expect('region' in defaultPayload([])).toBe(false);
    });

    it('queues the Microsoft UET default as denied', () => {
        start(tags(), null);
        expect(window.uetq).toEqual(['consent', 'default', { ad_storage: 'denied' }]);
    });

    it('keeps a gtag that the page already defined', () => {
        const seen: unknown[][] = [];
        window.gtag = (...args: unknown[]) => void seen.push(args);
        window.dataLayer = [];
        start(tags(), null);
        expect(seen[0][0]).toBe('consent');
    });
});

describe('signal map per category', () => {
    const cases: [string, Choices, Record<string, string>][] = [
        ['nothing', DENIED, {
            ad_storage: 'denied', ad_user_data: 'denied', ad_personalization: 'denied',
            analytics_storage: 'denied', functionality_storage: 'denied', personalization_storage: 'denied',
            security_storage: 'granted',
        }],
        ['preferences', { ...DENIED, preferences: true }, {
            ad_storage: 'denied', ad_user_data: 'denied', ad_personalization: 'denied',
            analytics_storage: 'denied', functionality_storage: 'granted', personalization_storage: 'granted',
            security_storage: 'granted',
        }],
        ['statistics', { ...DENIED, statistics: true }, {
            ad_storage: 'denied', ad_user_data: 'denied', ad_personalization: 'denied',
            analytics_storage: 'granted', functionality_storage: 'denied', personalization_storage: 'denied',
            security_storage: 'granted',
        }],
        ['marketing', { ...DENIED, marketing: true }, {
            ad_storage: 'granted', ad_user_data: 'granted', ad_personalization: 'granted',
            analytics_storage: 'denied', functionality_storage: 'denied', personalization_storage: 'denied',
            security_storage: 'granted',
        }],
        ['everything', GRANTED, {
            ad_storage: 'granted', ad_user_data: 'granted', ad_personalization: 'granted',
            analytics_storage: 'granted', functionality_storage: 'granted', personalization_storage: 'granted',
            security_storage: 'granted',
        }],
    ];

    it.each(cases)('update for %s', (_name, choices, expected) => {
        const api = start(tags(), null);
        api.apply(choices, signals(choices));
        const update = calls().find((c) => c[1] === 'update');
        expect(update?.[0]).toBe('consent');
        expect(update?.[2]).toEqual(expected);
        expect(window.uetq?.slice(-3)).toEqual(['consent', 'update', { ad_storage: expected.ad_storage }]);
    });

    it('pushes a consent_update event for GTM with the choices', () => {
        const api = start(tags(), null);
        api.apply(GRANTED, signals(GRANTED));
        expect(window.dataLayer).toContainEqual({ event: 'consent_update', nebula_consent: GRANTED });
    });
});

describe('stored choice', () => {
    it('is applied right after the default and before any script is requested', () => {
        start(tags({ ga: { id: 'G-1', orders: null } }), { ...DENIED, statistics: true });
        const order = calls().map((c) => String(c[0]) + ' ' + String(c[1]));
        expect(order.slice(0, 3)).toEqual(['consent default', 'set ads_data_redaction', 'consent update']);
        expect(order.findIndex((o) => o.startsWith('js '))).toBeGreaterThan(2);
    });
});

describe('gating the Google tags', () => {
    const ga = { id: 'G-ABC', orders: null };
    const ads = { id: 'AW-123', label: 'lbl', conversion: false };

    it('injects nothing without consent', () => {
        const api = start(tags({ ga, ads }), null);
        api.apply(DENIED, signals(DENIED));
        expect(document.head.querySelector('script')).toBeNull();
        expect(calls().some((c) => c[0] === 'config')).toBe(false);
    });

    it('loads gtag.js once statistics is allowed and configures only Analytics', () => {
        const api = start(tags({ ga, ads }), null);
        api.apply({ ...DENIED, statistics: true }, signals({ ...DENIED, statistics: true }));
        expect(document.head.querySelector('script')?.getAttribute('src')).toBe(GTAG_SRC + 'G-ABC');
        const configs = calls().filter((c) => c[0] === 'config').map((c) => c[1]);
        expect(configs).toEqual(['G-ABC']);
    });

    it('loads for Ads on marketing alone, and adds Analytics later without a second script', () => {
        const api = start(tags({ ga, ads }), null);
        api.apply({ ...DENIED, marketing: true }, signals({ ...DENIED, marketing: true }));
        expect(document.head.querySelector('script')?.getAttribute('src')).toBe(GTAG_SRC + 'AW-123');
        api.apply(GRANTED, signals(GRANTED));
        api.apply(GRANTED, signals(GRANTED));
        expect(document.head.querySelectorAll('script')).toHaveLength(1);
        expect(calls().filter((c) => c[0] === 'config').map((c) => c[1])).toEqual(['AW-123', 'G-ABC']);
    });

    it('sends the purchase once, after Analytics is allowed', () => {
        const orders = { orders: [{ transaction_id: '1', value: 9 }], products: [{ item_id: 'sku' }] };
        const api = start(tags({ ga: { id: 'G-ABC', orders } }), null);
        api.apply(GRANTED, signals(GRANTED));
        api.apply(GRANTED, signals(GRANTED));
        const purchases = calls().filter((c) => c[0] === 'event' && c[1] === 'purchase');
        expect(purchases).toHaveLength(1);
        expect(purchases[0][2]).toEqual({ transaction_id: '1', value: 9, items: [{ item_id: 'sku' }] });
    });

    it('fires the Ads conversion only when the page is the success page', () => {
        const api = start(tags({ ads: { ...ads, conversion: true } }), null);
        api.apply({ ...DENIED, marketing: true }, signals({ ...DENIED, marketing: true }));
        expect(calls().find((c) => c[1] === 'conversion')?.[2]).toEqual({ send_to: 'AW-123/lbl' });
    });

    it('does nothing for a page with no Google tag configured', () => {
        const api = start(tags(), null);
        api.apply(GRANTED, signals(GRANTED));
        expect(document.head.querySelector('script')).toBeNull();
    });
});

describe('readTags', () => {
    const island = (data: string) => {
        document.body.innerHTML = `<div class="nebula-cookie-consent" data-tags='${data}'></div>`;
    };

    it('reads a full set', () => {
        island(JSON.stringify({ regions: ['DE'], ga: { id: 'G-1', orders: null }, ads: { id: 'AW-1', label: 'x', conversion: true } }));
        expect(readTags()).toEqual({
            regions: ['DE'],
            ga: { id: 'G-1', orders: null },
            ads: { id: 'AW-1', label: 'x', conversion: true },
        });
    });

    it.each(['', 'nope', 'null', '[]', '{"ga":{"id":5},"ads":"x","regions":"DE"}'])('falls back to empty for %j', (data) => {
        island(data);
        expect(readTags()).toEqual(tags());
    });

    it('is empty without the island', () => {
        expect(readTags()).toEqual(tags());
    });
});

describe('through init()', () => {
    const island = (extra = '') => {
        const cfg = JSON.stringify({ enabled: true, privacyUrl: '', policyVersion: 1, lifetimeDays: 365, websiteId: 1, coreCookieLifetime: 100 });
        const t = JSON.stringify({ regions: [], ga: { id: 'G-ABC', orders: null }, ads: null });
        document.body.innerHTML = `<div class="nebula-cookie-consent" data-config='${cfg}' data-tags='${t}'${extra}></div>`;
    };

    it('queues the default on a first visit and loads no tag', () => {
        island();
        init();
        expect(calls()[0].slice(0, 2)).toEqual(['consent', 'default']);
        expect(document.head.querySelector('script')).toBeNull();
    });

    it('acceptAll updates consent and then loads the tag', () => {
        island();
        const api = init()!;
        api.acceptAll();
        expect(calls().some((c) => c[0] === 'consent' && c[1] === 'update')).toBe(true);
        expect(document.head.querySelector('script')?.getAttribute('src')).toBe(GTAG_SRC + 'G-ABC');
    });

    it('rejectAll updates to denied and loads nothing', () => {
        island();
        init()!.rejectAll();
        expect(calls().find((c) => c[1] === 'update')?.[2]).toEqual(signals(DENIED));
        expect(document.head.querySelector('script')).toBeNull();
    });

    it('applies a stored choice on load', () => {
        island();
        const rec = { v: 1, pv: 1, ts: Date.now() - 1000, id: 'x', c: { preferences: false, statistics: true, marketing: false } };
        document.cookie = `nebula_consent=${encodeURIComponent(JSON.stringify(rec))}; path=/`;
        init();
        expect(calls().map((c) => c.slice(0, 2).join(' '))).toContain('consent update');
        expect(document.head.querySelector('script')).not.toBeNull();
    });

    it('keeps the mirror exactly the seven signals', () => {
        island();
        init()!.acceptAll();
        expect(Object.keys(JSON.parse(localStorage.getItem('consent-mode')!))).toHaveLength(7);
    });
});
