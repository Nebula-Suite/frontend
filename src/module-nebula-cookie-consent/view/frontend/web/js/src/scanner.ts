/**
 * Cookie scanner (#15): reports the names of cookies the store's cookie list does not declare,
 * so the merchant can classify them in the admin queue (Stores > Unknown Cookies).
 *
 * Names only. A cookie value never leaves the page, and the report carries nothing about the
 * visitor. Each name is sent once per browser tab session. A scan runs a while after load and
 * again after every consent change, because tags set their cookies once they are allowed to run.
 */
import { islandText } from './island';

/** The `scan` object of the tags island (Model\ScannerConfig::getFrontendData). */
export interface ScanConfig {
    endpoint: string;
    /** Declared names; a trailing `*` or a `<placeholder>` is a wildcard. */
    known: string[];
}

export const NAME_PATTERN = /^[A-Za-z0-9_.-]{1,120}$/;
export const MAX_NAMES_PER_REPORT = 20;
/** Shared with Nebula_CookieConsentPro's scanner, so a name is reported once while both run. */
export const SENT_KEY = 'nebula-consent-scanned';
export const DELAY_MS = 3000;
/** The same floor as cleanup.ts and Model\UnknownCookies::MIN_PREFIX. */
export const MIN_PREFIX = 3;

function isObject(value: unknown): value is Record<string, unknown> {
    return !!value && typeof value === 'object' && !Array.isArray(value);
}

/** The `scan` settings, or null when the island, the object or its endpoint is missing. */
export function readScan(root: ParentNode = document): ScanConfig | null {
    let raw: unknown;
    try {
        raw = JSON.parse(islandText('tags', root));
    } catch {
        return null;
    }
    const scan = isObject(raw) ? raw.scan : null;
    if (!isObject(scan) || typeof scan.endpoint !== 'string' || scan.endpoint === '') {
        return null;
    }
    const known = Array.isArray(scan.known)
        ? scan.known.filter((name): name is string => typeof name === 'string' && name !== '')
        : [];
    return { endpoint: scan.endpoint, known };
}

/** The valid, unique cookie names in a `document.cookie` string. */
export function cookieNames(cookies: string): string[] {
    const names = new Set<string>();
    for (const pair of cookies.split(';')) {
        const name = pair.split('=', 1)[0].trim();
        if (NAME_PATTERN.test(name)) {
            names.add(name);
        }
    }
    return [...names];
}

const PLACEHOLDER = /<[^>]*>/;

function escape(text: string): string {
    return text.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
}

/** The regex of a wildcard entry; null for an exact entry or a wildcard with a too short fixed start. */
function wildcard(entry: string): RegExp | null {
    if (!entry.endsWith('*') && !PLACEHOLDER.test(entry)) {
        return null;
    }
    const parts = entry.split(/(<[^>]*>|\*$)/);
    if (parts[0].length < MIN_PREFIX) {
        return null;
    }
    const source = parts
        .map((part) => (part === '*' ? '.*' : part.startsWith('<') ? '.+' : escape(part)))
        .join('');
    return new RegExp(`^${source}$`);
}

/** The same rule as Model\UnknownCookies::unknownOf: the names no known entry covers. */
export function unknownOf(names: string[], known: string[]): string[] {
    const exact = new Set(known.filter((entry) => !entry.endsWith('*') && !PLACEHOLDER.test(entry)));
    const patterns = known.map(wildcard).filter((re): re is RegExp => re !== null);
    return names.filter((name) => !exact.has(name) && !patterns.some((re) => re.test(name)));
}

/**
 * Takes the names this tab already reported out, and records the rest as reported. A throwing
 * or missing storage sends every name.
 */
export function unsent(names: string[], storage: Storage | null): string[] {
    let sent: string[] = [];
    try {
        const raw: unknown = JSON.parse(storage?.getItem(SENT_KEY) || '[]');
        sent = Array.isArray(raw) ? raw.filter((name): name is string => typeof name === 'string') : [];
    } catch {
        sent = [];
    }
    const fresh = names.filter((name) => !sent.includes(name));
    if (fresh.length) {
        try {
            storage?.setItem(SENT_KEY, JSON.stringify([...sent, ...fresh]));
        } catch {
            // A full or blocked storage only means a name may be reported twice.
        }
    }
    return fresh;
}

/**
 * Posts names in reports of at most MAX_NAMES_PER_REPORT, the server's own cap. JSON content
 * type, as the endpoint's same-origin check requires; a failed post is dropped.
 */
export function send(endpoint: string, names: string[]): void {
    for (let i = 0; i < names.length; i += MAX_NAMES_PER_REPORT) {
        void fetch(endpoint, {
            method: 'POST',
            body: JSON.stringify({ names: names.slice(i, i + MAX_NAMES_PER_REPORT) }),
            headers: { 'Content-Type': 'application/json' },
            credentials: 'same-origin',
            keepalive: true,
        }).catch(() => undefined);
    }
}

function sessionStore(): Storage | null {
    try {
        return window.sessionStorage;
    } catch {
        return null;
    }
}

/** One scan: reports the page's unknown cookie names this tab has not sent yet. */
export function scan(config: ScanConfig, cookies: string = document.cookie, storage: Storage | null = sessionStore()): string[] {
    const names = unsent(unknownOf(cookieNames(cookies), config.known), storage);
    if (names.length) {
        send(config.endpoint, names);
    }
    return names;
}

/** Scans DELAY_MS after load, and DELAY_MS after each consent change. */
export function startScanner(): void {
    const config = readScan();
    if (!config) {
        return;
    }
    let timer: number | undefined;
    const later = (): void => {
        window.clearTimeout(timer);
        timer = window.setTimeout(() => scan(config), DELAY_MS);
    };
    if (document.readyState === 'complete') {
        later();
    } else {
        window.addEventListener('load', later, { once: true });
    }
    window.addEventListener('nebula-consent-change', later);
}
