import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import {
    COOKIE_NAME,
    CORE_COOKIE,
    DENIED,
    GRANTED,
    MIRROR_KEY,
    SCHEMA_VERSION,
    currentChoices,
    isCurrent,
    needsPrompt,
    readRecord,
    save,
    signals,
    type ConsentConfig,
} from '../src/state';
import { init, readConfig } from '../src/index';

const DAY = 86_400_000;
const NOW = Date.UTC(2026, 9, 12);

const config = (overrides: Partial<ConsentConfig> = {}): ConsentConfig => ({
    enabled: true,
    privacyUrl: '/privacy',
    policyVersion: 1,
    lifetimeDays: 365,
    websiteId: 1,
    coreCookieLifetime: 31_536_000,
    geoUrl: '',
    gpc: false,
    ...overrides,
});

function setCookie(name: string, value: string, encode = true): void {
    document.cookie = `${name}=${encode ? encodeURIComponent(value) : value}; path=/`;
}

function cookie(name: string): string | null {
    const raw = document.cookie.split('; ').find((c) => c.startsWith(name + '='));
    return raw ? decodeURIComponent(raw.slice(name.length + 1)) : null;
}

function clearCookies(): void {
    for (const c of document.cookie.split('; ')) {
        const name = c.split('=')[0];
        if (name) {
            document.cookie = `${name}=; max-age=0; path=/`;
        }
    }
}

function record(overrides: Record<string, unknown> = {}): string {
    return JSON.stringify({
        v: SCHEMA_VERSION,
        pv: 1,
        ts: NOW - DAY,
        id: 'abc',
        c: { preferences: true, statistics: true, marketing: false },
        ...overrides,
    });
}

beforeEach(() => {
    clearCookies();
    localStorage.clear();
    delete window.nebulaConsent;
    delete document.documentElement.dataset.nebulaConsent;
    document.body.innerHTML = '';
});

afterEach(() => {
    vi.restoreAllMocks();
});

describe('signals', () => {
    it('maps the four categories to the seven Google signals', () => {
        expect(signals({ preferences: true, statistics: false, marketing: false })).toEqual({
            ad_storage: 'denied',
            ad_user_data: 'denied',
            ad_personalization: 'denied',
            analytics_storage: 'denied',
            functionality_storage: 'granted',
            personalization_storage: 'granted',
            security_storage: 'granted',
        });
        const marketing = signals({ preferences: false, statistics: true, marketing: true });
        expect(marketing.ad_storage).toBe('granted');
        expect(marketing.ad_user_data).toBe('granted');
        expect(marketing.ad_personalization).toBe('granted');
        expect(marketing.analytics_storage).toBe('granted');
        expect(marketing.functionality_storage).toBe('denied');
    });

    it('keeps security_storage granted when everything is refused', () => {
        expect(signals(DENIED).security_storage).toBe('granted');
    });
});

describe('reading storage never throws and falls back to denied', () => {
    const corrupt: Array<[string, string, boolean]> = [
        ['bad JSON', '{"v":1,', true],
        ['a JSON array', '[1,2]', true],
        ['a JSON scalar', '42', true],
        ['JSON null', 'null', true],
        ['a broken percent escape', '%E0%A4%A', false],
        ['a record without versions', JSON.stringify({ c: GRANTED }), true],
        ['a non-integer schema version', record({ v: '1' }), true],
        ['a non-numeric timestamp', record({ ts: 'yesterday' }), true],
    ];

    it.each(corrupt)('%s', (_label, value, encode) => {
        setCookie(COOKIE_NAME, value, encode);
        expect(() => readRecord()).not.toThrow();
        expect(readRecord()).toBeNull();
        expect(currentChoices(config(), NOW)).toEqual(DENIED);
        expect(needsPrompt(config(), NOW)).toBe(true);
    });

    it('denies when no cookie is stored', () => {
        expect(readRecord()).toBeNull();
        expect(currentChoices(config(), NOW)).toEqual(DENIED);
    });

    it('treats an old schema as unanswered', () => {
        setCookie(COOKIE_NAME, record({ v: SCHEMA_VERSION - 1 }));
        expect(readRecord()).not.toBeNull();
        expect(needsPrompt(config(), NOW)).toBe(true);
        expect(currentChoices(config(), NOW)).toEqual(DENIED);
    });

    it('merges stored categories over denied defaults: only a literal true grants', () => {
        setCookie(COOKIE_NAME, record({ c: { preferences: 'yes', statistics: 1, marketing: true, extra: true } }));
        expect(readRecord()?.c).toEqual({ preferences: false, statistics: false, marketing: true });
        setCookie(COOKIE_NAME, record({ c: 'all' }));
        expect(readRecord()?.c).toEqual(DENIED);
    });

    it('ignores the old Siteation format (localStorage and core cookie only)', () => {
        localStorage.setItem(MIRROR_KEY, JSON.stringify(signals(GRANTED)));
        setCookie(CORE_COOKIE, '{"1":1}');
        expect(needsPrompt(config(), NOW)).toBe(true);
        expect(currentChoices(config(), NOW)).toEqual(DENIED);
    });
});

describe('re-prompt', () => {
    it('does not prompt for a current record', () => {
        setCookie(COOKIE_NAME, record());
        expect(needsPrompt(config(), NOW)).toBe(false);
        expect(currentChoices(config(), NOW)).toEqual({ preferences: true, statistics: true, marketing: false });
    });

    it('prompts when the configured policy version is raised', () => {
        setCookie(COOKIE_NAME, record({ pv: 1 }));
        expect(needsPrompt(config({ policyVersion: 2 }), NOW)).toBe(true);
        expect(currentChoices(config({ policyVersion: 2 }), NOW)).toEqual(DENIED);
    });

    it('prompts when the configured policy version differs downwards too', () => {
        setCookie(COOKIE_NAME, record({ pv: 3 }));
        expect(needsPrompt(config({ policyVersion: 2 }), NOW)).toBe(true);
    });

    it('prompts once the lifetime has passed', () => {
        setCookie(COOKIE_NAME, record({ ts: NOW - 30 * DAY }));
        expect(needsPrompt(config({ lifetimeDays: 31 }), NOW)).toBe(false);
        expect(needsPrompt(config({ lifetimeDays: 30 }), NOW)).toBe(true);
    });

    it('prompts for a timestamp in the future', () => {
        expect(isCurrent(JSON.parse(record({ ts: NOW + DAY })), config(), NOW)).toBe(false);
    });
});

describe('save', () => {
    it('writes the record cookie, the seven-signal mirror and the core cookie', () => {
        const stored = save({ preferences: false, statistics: true, marketing: false }, config({ policyVersion: 4 }), NOW);

        expect(JSON.parse(cookie(COOKIE_NAME) ?? '')).toEqual(stored);
        expect(stored).toMatchObject({ v: SCHEMA_VERSION, pv: 4, ts: NOW, c: { preferences: false, statistics: true, marketing: false } });
        expect(stored.id).toMatch(/^[0-9a-f-]{32,36}$/);
        expect(JSON.parse(localStorage.getItem(MIRROR_KEY) ?? '')).toEqual(
            signals({ preferences: false, statistics: true, marketing: false }),
        );
        expect(Object.keys(JSON.parse(localStorage.getItem(MIRROR_KEY) ?? '{}'))).toHaveLength(7);
        expect(JSON.parse(cookie(CORE_COOKIE) ?? '')).toEqual({ 1: 1 });
        expect(needsPrompt(config({ policyVersion: 4 }), NOW)).toBe(false);
    });

    it('writes the core cookie on a refusal too', () => {
        save(DENIED, config(), NOW);
        expect(JSON.parse(cookie(CORE_COOKIE) ?? '')).toEqual({ 1: 1 });
    });

    it('merges the core cookie per website id and survives a corrupt one', () => {
        setCookie(CORE_COOKIE, '{"2":1}');
        save(GRANTED, config({ websiteId: 3 }), NOW);
        expect(JSON.parse(cookie(CORE_COOKIE) ?? '')).toEqual({ 2: 1, 3: 1 });

        setCookie(CORE_COOKIE, 'not json');
        save(GRANTED, config({ websiteId: 3 }), NOW);
        expect(JSON.parse(cookie(CORE_COOKIE) ?? '')).toEqual({ 3: 1 });
    });

    it('keeps the consent id across changes of mind', () => {
        const first = save(GRANTED, config(), NOW);
        const second = save(DENIED, config({ policyVersion: 2 }), NOW + DAY);
        expect(second.id).toBe(first.id);
    });

    it('stores only the three switchable categories', () => {
        const stored = save({ ...GRANTED, necessary: false } as never, config(), NOW);
        expect(Object.keys(stored.c).sort()).toEqual(['marketing', 'preferences', 'statistics']);
    });

    it('still writes the cookie when localStorage throws', () => {
        vi.spyOn(Storage.prototype, 'setItem').mockImplementation(() => {
            throw new DOMException('QuotaExceededError');
        });
        expect(() => save(GRANTED, config(), NOW)).not.toThrow();
        expect(readRecord()?.c).toEqual(GRANTED);
    });
});

function island(data: unknown, raw = false): void {
    const el = document.createElement('div');
    el.className = 'nebula-cookie-consent';
    el.hidden = true;
    el.dataset.config = raw ? String(data) : JSON.stringify(data);
    document.body.append(el);
}

describe('readConfig', () => {
    it('reads the island', () => {
        island({ enabled: true, privacyUrl: '/p', policyVersion: 3, lifetimeDays: 30, websiteId: 2, coreCookieLifetime: 60 });
        expect(readConfig()).toEqual(config({ privacyUrl: '/p', policyVersion: 3, lifetimeDays: 30, websiteId: 2, coreCookieLifetime: 60 }));
    });

    it('returns null when switched off, missing or malformed', () => {
        expect(readConfig()).toBeNull();
        island({ enabled: false, policyVersion: 1 });
        expect(readConfig()).toBeNull();
        document.body.innerHTML = '';
        island('{nope', true);
        expect(readConfig()).toBeNull();
    });

    it('falls back on bad numbers', () => {
        island({ enabled: true, policyVersion: 0, lifetimeDays: 'x', websiteId: -1 });
        expect(readConfig()).toMatchObject({ policyVersion: 1, lifetimeDays: 180, websiteId: 1, coreCookieLifetime: 31_536_000 });
    });
});

describe('init and the event contract', () => {
    it('does nothing when the module is off', () => {
        island({ enabled: false });
        expect(init()).toBeNull();
        expect(window.nebulaConsent).toBeUndefined();
        expect(document.documentElement.dataset.nebulaConsent).toBeUndefined();
    });

    it('asks on a first visit', () => {
        const required = vi.fn();
        window.addEventListener('nebula-consent-required', required, { once: true });
        island({ enabled: true, policyVersion: 1 });
        const api = init();
        expect(required).toHaveBeenCalledOnce();
        expect(api?.needsPrompt()).toBe(true);
        expect(document.documentElement.dataset.nebulaConsent).toBe('required');
    });

    it('asks again after the policy version is bumped', () => {
        setCookie(COOKIE_NAME, record({ pv: 1, ts: Date.now() - DAY }));
        localStorage.setItem(MIRROR_KEY, JSON.stringify(signals(GRANTED)));
        island({ enabled: true, policyVersion: 2 });
        const required = vi.fn();
        window.addEventListener('nebula-consent-required', required, { once: true });
        init();
        expect(required).toHaveBeenCalledOnce();
        expect(window.nebulaConsent?.choices()).toEqual(DENIED);
        // the stale mirror goes, so a GTM tag reading it does not see the old grant
        expect(localStorage.getItem(MIRROR_KEY)).toBeNull();
    });

    it('restores a cleared mirror from a current cookie and does not ask', () => {
        setCookie(COOKIE_NAME, record({ ts: Date.now() - DAY }));
        island({ enabled: true, policyVersion: 1 });
        const required = vi.fn();
        window.addEventListener('nebula-consent-required', required, { once: true });
        init();
        expect(required).not.toHaveBeenCalled();
        expect(document.documentElement.dataset.nebulaConsent).toBe('given');
        expect(JSON.parse(localStorage.getItem(MIRROR_KEY) ?? '')).toEqual(
            signals({ preferences: true, statistics: true, marketing: false }),
        );
        window.removeEventListener('nebula-consent-required', required);
    });

    it('fires nebula-consent-change and the theme event nft-consent-granted on every save', () => {
        island({ enabled: true, policyVersion: 1 });
        const api = init();
        const change = vi.fn();
        const granted = vi.fn();
        window.addEventListener('nebula-consent-change', change);
        window.addEventListener('nft-consent-granted', granted);

        api?.acceptAll();
        expect(change.mock.calls[0][0].detail.choices).toEqual(GRANTED);
        expect(change.mock.calls[0][0].detail.signals.ad_storage).toBe('granted');
        api?.rejectAll();
        expect(change.mock.calls[1][0].detail.signals.ad_storage).toBe('denied');
        api?.save({ preferences: true, statistics: false, marketing: false });
        expect(change.mock.calls.map((call) => call[0].detail.source)).toEqual(['accept_all', 'reject_all', 'custom']);
        expect(granted).toHaveBeenCalledTimes(3);
        expect(document.documentElement.dataset.nebulaConsent).toBe('given');
        expect(api?.needsPrompt()).toBe(false);

        window.removeEventListener('nebula-consent-change', change);
        window.removeEventListener('nft-consent-granted', granted);
    });

    it('initialises once', () => {
        island({ enabled: true, policyVersion: 1 });
        expect(init()).toBe(init());
    });
});
