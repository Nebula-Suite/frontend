import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import {
    DELAY_MS,
    MAX_NAMES_PER_REPORT,
    SENT_KEY,
    cookieNames,
    readScan,
    scan,
    send,
    startScanner,
    unknownOf,
    unsent,
} from '../src/scanner';

const ENDPOINT = '/nebula_consent/scanner/report';

function island(tags: unknown): void {
    const el = document.createElement('div');
    el.className = 'nebula-cookie-consent';
    el.dataset.tags = typeof tags === 'string' ? tags : JSON.stringify(tags);
    document.body.append(el);
}

function mockFetch(): ReturnType<typeof vi.fn> {
    const fn = vi.fn(() => Promise.resolve(new Response(null, { status: 202 })));
    vi.stubGlobal('fetch', fn);
    return fn;
}

function sentNames(fn: ReturnType<typeof vi.fn>): string[][] {
    return fn.mock.calls.map(([, init]) => (JSON.parse((init as RequestInit).body as string) as { names: string[] }).names);
}

beforeEach(() => {
    document.body.innerHTML = '';
    sessionStorage.clear();
});

afterEach(() => {
    vi.restoreAllMocks();
    vi.unstubAllGlobals();
    vi.useRealTimers();
});

describe('readScan', () => {
    it('reads the endpoint and the string known names', () => {
        island({ scan: { endpoint: ENDPOINT, known: ['a', 3, '', '_ga_*'] } });
        expect(readScan()).toEqual({ endpoint: ENDPOINT, known: ['a', '_ga_*'] });
    });

    it('is null without an island, a scan object or an endpoint', () => {
        expect(readScan()).toBeNull();
        island({ regions: [] });
        expect(readScan()).toBeNull();
        document.body.innerHTML = '';
        island({ scan: { endpoint: '' } });
        expect(readScan()).toBeNull();
        document.body.innerHTML = '';
        island('{not json');
        expect(readScan()).toBeNull();
    });
});

describe('cookieNames', () => {
    it('keeps valid unique names and never a value', () => {
        expect(cookieNames('a=1; b=secret; a=2; bad name=x; =y; c')).toEqual(['a', 'b', 'c']);
    });
});

describe('unknownOf', () => {
    it('drops exact, trailing star and placeholder matches', () => {
        const known = ['PHPSESSID', '_ga_*', '_hjSession_<site id>', '_ga_<container id>'];
        expect(unknownOf(['PHPSESSID', '_ga_ABC', '_hjSession_123', '_hjSession_', 'x'], known))
            .toEqual(['_hjSession_', 'x']);
    });

    it('ignores wildcards with a fixed start under three characters, as cleanup.ts does', () => {
        expect(unknownOf(['abc', 'zz9'], ['*', 'z*', '<id>'])).toEqual(['abc', 'zz9']);
    });

    it('treats a placeholder in the middle as any id', () => {
        expect(unknownOf(['_pk_id.7.abcd', '_pk_ses'], ['_pk_id.<site>.<hash>'])).toEqual(['_pk_ses']);
    });
});

describe('unsent', () => {
    it('sends each name once per tab and remembers it', () => {
        expect(unsent(['a', 'b'], sessionStorage)).toEqual(['a', 'b']);
        expect(unsent(['a', 'c'], sessionStorage)).toEqual(['c']);
        expect(JSON.parse(sessionStorage.getItem(SENT_KEY) || '[]')).toEqual(['a', 'b', 'c']);
    });

    it('sends everything when storage is missing or corrupt', () => {
        expect(unsent(['a'], null)).toEqual(['a']);
        sessionStorage.setItem(SENT_KEY, '{');
        expect(unsent(['a'], sessionStorage)).toEqual(['a']);
    });
});

describe('send', () => {
    it('posts JSON in chunks of the server cap', () => {
        const fn = mockFetch();
        const names = Array.from({ length: MAX_NAMES_PER_REPORT + 3 }, (_, i) => `n${i}`);
        send(ENDPOINT, names);
        expect(fn).toHaveBeenCalledTimes(2);
        const [url, init] = fn.mock.calls[0] as [string, RequestInit];
        expect(url).toBe(ENDPOINT);
        expect(init.method).toBe('POST');
        expect(init.headers).toEqual({ 'Content-Type': 'application/json' });
        expect(sentNames(fn).map((chunk) => chunk.length)).toEqual([MAX_NAMES_PER_REPORT, 3]);
    });
});

describe('scan', () => {
    it('reports only unknown, unsent names', () => {
        const fn = mockFetch();
        const config = { endpoint: ENDPOINT, known: ['known'] };
        expect(scan(config, 'known=1; new=2', sessionStorage)).toEqual(['new']);
        expect(scan(config, 'known=1; new=2', sessionStorage)).toEqual([]);
        expect(sentNames(fn)).toEqual([['new']]);
    });
});

describe('startScanner', () => {
    it('scans after the delay and again after a consent change', () => {
        vi.useFakeTimers();
        const fn = mockFetch();
        island({ scan: { endpoint: ENDPOINT, known: [] } });
        document.cookie = 'first=1';
        startScanner();
        vi.advanceTimersByTime(DELAY_MS);
        expect(sentNames(fn)).toEqual([['first']]);

        document.cookie = 'second=1';
        window.dispatchEvent(new CustomEvent('nebula-consent-change'));
        vi.advanceTimersByTime(DELAY_MS);
        expect(sentNames(fn)).toEqual([['first'], ['second']]);
    });

    it('does nothing without scan settings', () => {
        vi.useFakeTimers();
        const fn = mockFetch();
        startScanner();
        vi.advanceTimersByTime(DELAY_MS);
        expect(fn).not.toHaveBeenCalled();
    });
});
