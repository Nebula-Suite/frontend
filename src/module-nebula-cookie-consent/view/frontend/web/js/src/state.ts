/**
 * Consent state: what the visitor chose, where it is kept, and whether to ask again.
 *
 * Three stores, one source of truth:
 *
 *   `nebula_consent` cookie      the record (schema and policy version, timestamp, consent id,
 *                                categories). First-party and readable by PHP, so server-rendered
 *                                tags and the consent log can use it. This is the truth.
 *   localStorage `consent-mode`  the seven Google signals, the same key and shape the Siteation
 *                                consent modules wrote, so GTM setups reading it keep working.
 *                                A mirror: rewritten from the cookie, removed without one.
 *   `user_allowed_save_cookie`   Magento's own cookie, merged per website id on every choice, so
 *                                the server keeps setting the cookies the shop needs to work.
 *
 * Every read falls back to denied. A missing, corrupt, old-schema, old-policy or expired record
 * means the visitor has not answered, and the banner asks.
 */

/** Bump when the record's shape changes; every stored record then reads as unanswered. */
export const SCHEMA_VERSION = 1;
export const COOKIE_NAME = 'nebula_consent';
export const MIRROR_KEY = 'consent-mode';
export const CORE_COOKIE = 'user_allowed_save_cookie';

const DAY_MS = 86_400_000;

/** The categories a visitor can switch. Necessary is always on and never stored. */
export interface Choices {
    preferences: boolean;
    statistics: boolean;
    marketing: boolean;
}

export interface ConsentRecord {
    /** schema version */
    v: number;
    /** policy version the visitor answered */
    pv: number;
    /** when they answered, ms since epoch */
    ts: number;
    /** random consent id, the only identifier the consent log stores */
    id: string;
    c: Choices;
}

/** The island the module's template renders (ViewModel\Consent::getConfig). */
export interface ConsentConfig {
    enabled: boolean;
    privacyUrl: string;
    policyVersion: number;
    lifetimeDays: number;
    websiteId: number;
    coreCookieLifetime: number;
    /** Declared cookie names per switchable category; a trailing `*` matches a prefix. */
    cookies?: Partial<Record<keyof Choices, string[]>>;
    /** Endpoint that says whether the visitor's country is asked; empty means everyone is. */
    geoUrl: string;
    /** Honour the Global Privacy Control signal. */
    gpc: boolean;
}

export type Signal = 'granted' | 'denied';

export interface Signals {
    ad_storage: Signal;
    ad_user_data: Signal;
    ad_personalization: Signal;
    analytics_storage: Signal;
    functionality_storage: Signal;
    personalization_storage: Signal;
    security_storage: Signal;
}

export const DENIED: Readonly<Choices> = Object.freeze({ preferences: false, statistics: false, marketing: false });
export const GRANTED: Readonly<Choices> = Object.freeze({ preferences: true, statistics: true, marketing: true });

/** The four categories mapped to Google's seven signals (ported map, decision 1). */
export function signals(choices: Choices): Signals {
    const s = (on: boolean): Signal => (on ? 'granted' : 'denied');
    return {
        ad_storage: s(choices.marketing),
        ad_user_data: s(choices.marketing),
        ad_personalization: s(choices.marketing),
        analytics_storage: s(choices.statistics),
        functionality_storage: s(choices.preferences),
        personalization_storage: s(choices.preferences),
        security_storage: 'granted',
    };
}

declare global {
    interface Navigator {
        globalPrivacyControl?: boolean;
    }
}

/** Choices with marketing off when the browser sends Global Privacy Control and the shop honours it. */
export function honourGpc(choices: Choices, config: ConsentConfig): Choices {
    return config.gpc && navigator.globalPrivacyControl === true ? { ...choices, marketing: false } : choices;
}

function readCookie(name: string): string | null {
    const prefix = name + '=';
    const raw = document.cookie.split('; ').find((c) => c.startsWith(prefix));
    if (!raw) {
        return null;
    }
    try {
        return decodeURIComponent(raw.slice(prefix.length));
    } catch {
        return null;
    }
}

function writeCookie(name: string, value: string, maxAgeSeconds: number): void {
    const secure = location.protocol === 'https:' ? '; Secure' : '';
    document.cookie = `${name}=${encodeURIComponent(value)}; max-age=${Math.max(0, Math.floor(maxAgeSeconds))}; path=/; SameSite=Lax${secure}`;
}

function isObject(value: unknown): value is Record<string, unknown> {
    return !!value && typeof value === 'object' && !Array.isArray(value);
}

/** Stored categories merged over the denied defaults: only a literal `true` grants. */
function mergeChoices(stored: unknown): Choices {
    const c = isObject(stored) ? stored : {};
    return {
        preferences: c.preferences === true,
        statistics: c.statistics === true,
        marketing: c.marketing === true,
    };
}

/** The stored record, or null when it is missing or not a record of any schema. Never throws. */
export function readRecord(): ConsentRecord | null {
    const raw = readCookie(COOKIE_NAME);
    if (raw === null) {
        return null;
    }
    let parsed: unknown;
    try {
        parsed = JSON.parse(raw);
    } catch {
        return null;
    }
    if (!isObject(parsed)) {
        return null;
    }
    const { v, pv, ts, id } = parsed;
    if (!Number.isInteger(v) || !Number.isInteger(pv) || typeof ts !== 'number' || !Number.isFinite(ts)) {
        return null;
    }
    return {
        v: v as number,
        pv: pv as number,
        ts,
        id: typeof id === 'string' ? id : '',
        c: mergeChoices(parsed.c),
    };
}

/**
 * True when the record answers the current question: this schema, the configured policy
 * version (any difference asks again, decision 8) and not past its lifetime.
 */
export function isCurrent(record: ConsentRecord | null, config: ConsentConfig, now = Date.now()): record is ConsentRecord {
    return (
        record !== null &&
        record.v === SCHEMA_VERSION &&
        record.pv === config.policyVersion &&
        record.ts <= now &&
        now - record.ts < config.lifetimeDays * DAY_MS
    );
}

export function needsPrompt(config: ConsentConfig, now = Date.now()): boolean {
    return !isCurrent(readRecord(), config, now);
}

/** The choices in force right now: the current record's, else everything denied. */
export function currentChoices(config: ConsentConfig, now = Date.now()): Choices {
    const record = readRecord();
    return isCurrent(record, config, now) ? { ...record.c } : { ...DENIED };
}

function newConsentId(): string {
    if (typeof crypto.randomUUID === 'function') {
        return crypto.randomUUID();
    }
    const bytes = crypto.getRandomValues(new Uint8Array(16));
    return Array.from(bytes, (b) => b.toString(16).padStart(2, '0')).join('');
}

/** The core cookie's website map, or an empty one when it is absent or not a map. */
function coreMap(): Record<string, unknown> {
    const raw = readCookie(CORE_COOKIE);
    if (raw === null) {
        return {};
    }
    try {
        const parsed: unknown = JSON.parse(raw);
        return isObject(parsed) ? parsed : {};
    } catch {
        return {};
    }
}

/** Rewrite the localStorage mirror from the choices, or drop it when there are none. */
export function syncMirror(choices: Choices | null): void {
    try {
        if (choices === null) {
            localStorage.removeItem(MIRROR_KEY);
        } else {
            localStorage.setItem(MIRROR_KEY, JSON.stringify(signals(choices)));
        }
    } catch {
        // Storage unavailable (private mode, quota): the cookie still holds the choice.
    }
}

/**
 * Store a choice in all three places. A returning visitor keeps their consent id, so the log
 * can follow one browser across changes of mind.
 */
export function save(choices: Choices, config: ConsentConfig, now = Date.now()): ConsentRecord {
    const previous = readRecord();
    const record: ConsentRecord = {
        v: SCHEMA_VERSION,
        pv: config.policyVersion,
        ts: now,
        id: previous?.id || newConsentId(),
        c: mergeChoices(choices),
    };
    writeCookie(COOKIE_NAME, JSON.stringify(record), config.lifetimeDays * 86_400);
    syncMirror(record.c);
    // Written on every answer, a refusal too, as Magento's own notice does: it says the visitor
    // answered, and keeps the server setting the cookies the shop needs to work.
    const merged = { ...coreMap(), [String(config.websiteId)]: 1 };
    writeCookie(CORE_COOKIE, JSON.stringify(merged), config.coreCookieLifetime);
    return record;
}
