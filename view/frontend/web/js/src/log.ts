/**
 * Consent log reporter (Siteation/nebula-frontend#953). After every saved choice, posts the
 * cookie record to the module's record endpoint, which writes one row of the consent log.
 *
 * The body is the record minus its timestamp: the server stamps its own time. It carries the
 * random consent id and nothing else that identifies the visitor (owner decision 5).
 * A failed post is dropped: the cookie still holds the choice, and logging never blocks the page.
 *
 * Audit keys: the island's `logKeys` lists the optional keys a server side audit field accepts
 * (Payload::getAuditKeys). The script sends only those, from the values it knows: `src` is the
 * save's source. Without a registered field the body is the four core keys, as the server expects.
 */
import { islandRoot, islandText } from './island';
import { readRecord, type ConsentRecord } from './state';

export interface LogBody {
    id: string;
    v: number;
    pv: number;
    c: ConsentRecord['c'];
    [auditKey: string]: unknown;
}

export interface LogConfig {
    url: string;
    keys: string[];
}

/** Values the script can fill an audit key with, by key. */
export type AuditValues = Record<string, string | number | boolean>;

/** The endpoint and audit keys from the config island, or null while the module is off or the island is absent. */
export function readLogConfig(root: ParentNode = document): LogConfig | null {
    const el = islandRoot('config', root);
    if (!el) {
        return null;
    }
    try {
        const raw: unknown = JSON.parse(islandText('config', root));
        if (raw && typeof raw === 'object') {
            const { enabled, logUrl, logKeys } = raw as Record<string, unknown>;
            if (enabled === true && typeof logUrl === 'string' && logUrl !== '') {
                const keys = Array.isArray(logKeys)
                    ? logKeys.filter((key): key is string => typeof key === 'string')
                    : [];
                return { url: logUrl, keys };
            }
        }
    } catch {
        // A malformed island is the same as no island.
    }
    return null;
}

/** The endpoint from the config island, or null while the module is off or the island is absent. */
export function readLogUrl(root: ParentNode = document): string | null {
    return readLogConfig(root)?.url ?? null;
}

/**
 * The record minus its timestamp, plus each declared audit key the script has a value for.
 *
 * @param record The saved cookie record
 * @param keys Audit keys the server accepts
 * @param values Values the script knows, by key
 * @returns The body to post
 */
export function logBody(record: ConsentRecord, keys: string[] = [], values: AuditValues = {}): LogBody {
    const body: LogBody = { id: record.id, v: record.v, pv: record.pv, c: { ...record.c } };
    for (const key of keys) {
        if (Object.hasOwn(values, key) && !Object.hasOwn(body, key)) {
            body[key] = values[key];
        }
    }
    return body;
}

export function report(url: string, record: ConsentRecord, keys: string[] = [], values: AuditValues = {}): Promise<void> {
    return fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        keepalive: true,
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(logBody(record, keys, values)),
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
    const log = readLogConfig();
    if (!log) {
        return null;
    }
    const controller = new AbortController();
    window.addEventListener('nebula-consent-change', (event) => {
        const record = readRecord();
        if (record && record.id) {
            const source: unknown = (event as CustomEvent<{ source?: unknown } | null>).detail?.source;
            void report(log.url, record, log.keys, typeof source === 'string' ? { src: source } : {});
        }
    }, { signal: controller.signal });
    stop = () => {
        controller.abort();
        stop = null;
    };
    return stop;
}
