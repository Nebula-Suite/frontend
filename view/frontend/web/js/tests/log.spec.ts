import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { COOKIE_NAME, save, type ConsentConfig } from '../src/state';

const config: ConsentConfig = {
    enabled: true,
    privacyUrl: '',
    policyVersion: 3,
    lifetimeDays: 365,
    websiteId: 1,
    coreCookieLifetime: 31_536_000,
};
const URL = 'https://shop.test/nebula_consent/log/record/';

function island(data: unknown): void {
    document.body.innerHTML = '';
    const el = document.createElement('div');
    el.className = 'nebula-cookie-consent';
    el.dataset.config = typeof data === 'string' ? data : JSON.stringify(data);
    document.body.append(el);
}

async function freshLog() {
    vi.resetModules();
    return import('../src/log');
}

describe('consent log reporter', () => {
    let fetchMock: ReturnType<typeof vi.fn>;
    let stop: (() => void) | null = null;

    beforeEach(() => {
        document.cookie = `${COOKIE_NAME}=; max-age=0; path=/`;
        fetchMock = vi.fn().mockResolvedValue(new Response(null, { status: 204 }));
        vi.stubGlobal('fetch', fetchMock);
    });

    afterEach(() => {
        stop?.();
        stop = null;
        vi.unstubAllGlobals();
        document.body.innerHTML = '';
    });

    it('reads the endpoint only from an enabled island', async () => {
        const { readLogUrl } = await freshLog();
        island({ enabled: true, logUrl: URL });
        expect(readLogUrl()).toBe(URL);
        island({ enabled: false, logUrl: URL });
        expect(readLogUrl()).toBeNull();
        island({ enabled: true });
        expect(readLogUrl()).toBeNull();
        island('{not json');
        expect(readLogUrl()).toBeNull();
        document.body.innerHTML = '';
        expect(readLogUrl()).toBeNull();
    });

    it('posts the record without its timestamp after a save, once per save', async () => {
        island({ enabled: true, logUrl: URL });
        const { initLog } = await freshLog();
        stop = initLog();
        expect(stop).toBeTypeOf('function');
        expect(initLog()).toBe(stop);

        const record = save({ preferences: false, statistics: true, marketing: false }, config);
        window.dispatchEvent(new CustomEvent('nebula-consent-change'));

        expect(fetchMock).toHaveBeenCalledTimes(1);
        const [url, init] = fetchMock.mock.calls[0] as [string, RequestInit];
        expect(url).toBe(URL);
        expect(init.method).toBe('POST');
        expect(init.credentials).toBe('same-origin');
        expect((init.headers as Record<string, string>)['Content-Type']).toBe('application/json');
        expect(JSON.parse(init.body as string)).toEqual({
            id: record.id,
            v: record.v,
            pv: 3,
            c: { preferences: false, statistics: true, marketing: false },
        });
    });

    it('does nothing while the module is off', async () => {
        island({ enabled: false, logUrl: URL });
        const { initLog } = await freshLog();
        expect(initLog()).toBeNull();
        save({ preferences: true, statistics: true, marketing: true }, config);
        window.dispatchEvent(new CustomEvent('nebula-consent-change'));
        expect(fetchMock).not.toHaveBeenCalled();
    });

    it('swallows a failed post', async () => {
        const { report } = await freshLog();
        fetchMock.mockRejectedValueOnce(new TypeError('offline'));
        const record = save({ preferences: true, statistics: false, marketing: false }, config);
        await expect(report(URL, record)).resolves.toBeUndefined();
    });
});
