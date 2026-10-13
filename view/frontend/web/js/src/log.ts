/**
 * Consent log reporter (Siteation/nebula-frontend#953). After every saved choice, posts the
 * cookie record to the module's record endpoint, which writes one row of the consent log.
 *
 * The body is the record minus its timestamp: the server stamps its own time. It carries the
 * random consent id and nothing else that identifies the visitor (owner decision 5).
 * A failed post is dropped: the cookie still holds the choice, and logging never blocks the page.
 */
import { readRecord, type ConsentRecord } from './state';

export interface LogBody {
    id: string;
    v: number;
    pv: number;
    c: ConsentRecord['c'];
}

/** The endpoint from the config island, or null while the module is off or the island is absent. */
export function readLogUrl(root: ParentNode = document): string | null {
    const el = root.querySelector<HTMLElement>('.nebula-cookie-consent[data-config]');
    if (!el) {
        return null;
    }
    try {
        const raw: unknown = JSON.parse(el.dataset.config || '');
        if (raw && typeof raw === 'object') {
            const { enabled, logUrl } = raw as Record<string, unknown>;
            if (enabled === true && typeof logUrl === 'string' && logUrl !== '') {
                return logUrl;
            }
        }
    } catch {
        // A malformed island is the same as no island.
    }
    return null;
}

export function logBody(record: ConsentRecord): LogBody {
    return { id: record.id, v: record.v, pv: record.pv, c: { ...record.c } };
}

export function report(url: string, record: ConsentRecord): Promise<void> {
    return fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        keepalive: true,
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(logBody(record)),
    }).then(
        () => undefined,
        () => undefined,
    );
}

let stop: (() => void) | null = null;

/**
 * Reports each `nebula-consent-change`. Returns a function that stops listening, or null when
 * there is nowhere to report to. A second call keeps the first listener.
 */
export function initLog(): (() => void) | null {
    if (stop) {
        return stop;
    }
    const url = readLogUrl();
    if (!url) {
        return null;
    }
    const controller = new AbortController();
    window.addEventListener('nebula-consent-change', () => {
        const record = readRecord();
        if (record && record.id) {
            void report(url, record);
        }
    }, { signal: controller.signal });
    stop = () => {
        controller.abort();
        stop = null;
    };
    return stop;
}
